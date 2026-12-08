<?php

namespace App\Jobs;

use App\Models\CallRecord;
use App\Models\ConciergeMessage;
use App\Models\Consent;
use App\Models\GuestIdentityDocument;
use App\Models\RetentionPolicy;
use App\Models\Tenant;
use App\Models\WifiSession;
use App\Support\TenantDatabaseContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;

/**
 * Nightly retention sweep. folio_lines is a legal hold and is skipped
 * by design; id_scans lose files + payloads past their policy;
 * marketing defers to the consent ledger (4.3). Every action is a
 * delete-if-exists or null-if-set, so re-runs are natural no-ops.
 *
 * Each tenant is swept inside its own database context with its own
 * effective rules (overrides over platform defaults), so one tenant's
 * rule never reaches another tenant's data. Rows owned by no tenant are
 * swept last under the platform defaults.
 */
class RetentionRunJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct()
    {
        $this->onQueue('reports');
    }

    /**
     * @return array{policies: int, scans_cleared: int, purged: array<string, int>}
     */
    public function handle(): array
    {
        $context = app(TenantDatabaseContext::class);
        $totals = [
            'policies' => 0,
            'purged' => [
                'id_scans' => 0,
                'wifi_sessions' => 0,
                'call_records' => 0,
                'concierge_messages' => 0,
                'marketing_consents' => 0,
                'activity_logs' => 0,
            ],
        ];

        /** @var Collection<int, int> $tenantIds */
        $tenantIds = $context->run(null, null, fn (): Collection => Tenant::query()->orderBy('id')->pluck('id'), isGlobalAdmin: true);

        foreach ($tenantIds as $tenantId) {
            $context->run(null, (int) $tenantId, function () use ($tenantId, &$totals): void {
                $this->sweep(RetentionPolicy::effectiveFor((int) $tenantId), (int) $tenantId, $totals);
            }, actorType: 'retention');
        }

        $context->run(null, null, function () use (&$totals): void {
            $this->sweep(RetentionPolicy::effectiveFor(null), null, $totals);
        }, actorType: 'retention', isGlobalAdmin: true);

        Log::info('Retention sweep completed.', [
            'policies' => $totals['policies'],
            'scans_cleared' => $totals['purged']['id_scans'],
            'purged' => $totals['purged'],
        ]);

        return [
            'policies' => $totals['policies'],
            'scans_cleared' => $totals['purged']['id_scans'],
            'purged' => $totals['purged'],
        ];
    }

    /**
     * @param  Collection<string, RetentionPolicy>  $policies
     * @param  array{policies: int, purged: array<string, int>}  $totals
     */
    private function sweep(Collection $policies, ?int $tenantId, array &$totals): void
    {
        foreach ($policies as $policy) {
            $cleared = match ($policy->data_class) {
                'id_scans' => $this->clearScans($policy->retain_days, $tenantId),
                'wifi_sessions' => $this->clearWifiSessions($policy->retain_days, $policy->action, $tenantId),
                'call_records' => $this->clearCallRecords($policy->retain_days, $tenantId),
                'concierge_messages' => $this->clearConciergeMessages($policy->retain_days, $tenantId),
                'marketing_consents' => $this->clearMarketingConsents($policy->retain_days, $tenantId),
                'activity_logs' => $this->clearActivityLogs($policy->retain_days, $tenantId),
                default => null,
            };

            if ($cleared === null) {
                continue;
            }

            $totals['purged'][$policy->data_class] += $cleared;
            $totals['policies']++;
        }
    }

    /**
     * Confine a sweep to one tenant's rows (or to unowned rows). Row-level
     * security already does this for the runtime role; the explicit filter
     * keeps a superuser or owner connection equally confined.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private function ownedBy(Builder $query, ?int $tenantId): Builder
    {
        return $tenantId === null
            ? $query->whereNull($query->qualifyColumn('tenant_id'))
            : $query->where($query->qualifyColumn('tenant_id'), $tenantId);
    }

    /**
     * Eloquent reports bulk writes untyped; the database driver returns the
     * affected row count.
     */
    private function affectedRows(mixed $result): int
    {
        return is_int($result) ? $result : 0;
    }

    private function clearWifiSessions(int $retainDays, string $action, ?int $tenantId): int
    {
        $cutoff = Carbon::today()->subDays($retainDays);
        $query = $this->ownedBy(WifiSession::where('created_at', '<', $cutoff), $tenantId);

        if ($action === RetentionPolicy::ACTION_ANONYMIZE) {
            return $this->affectedRows($query->update([
                'username' => null,
                'password' => null,
                'voucher' => 'ANONYMIZED',
            ]));
        }

        return $this->affectedRows($query->delete());
    }

    private function clearCallRecords(int $retainDays, ?int $tenantId): int
    {
        $cutoff = Carbon::today()->subDays($retainDays);

        return $this->affectedRows($this->ownedBy(CallRecord::where('created_at', '<', $cutoff), $tenantId)->delete());
    }

    private function clearConciergeMessages(int $retainDays, ?int $tenantId): int
    {
        $cutoff = Carbon::today()->subDays($retainDays);

        return $this->affectedRows($this->ownedBy(ConciergeMessage::where('created_at', '<', $cutoff), $tenantId)->delete());
    }

    private function clearMarketingConsents(int $retainDays, ?int $tenantId): int
    {
        $cutoff = Carbon::today()->subDays($retainDays);

        return $this->affectedRows($this->ownedBy(Consent::where('granted', false)->where('updated_at', '<', $cutoff), $tenantId)->delete());
    }

    private function clearActivityLogs(int $retainDays, ?int $tenantId): int
    {
        if (! class_exists(Activity::class) || ! Schema::hasTable('activity_log')) {
            return 0;
        }

        $cutoff = Carbon::today()->subDays($retainDays);

        return $this->affectedRows($this->ownedBy(Activity::where('created_at', '<', $cutoff), $tenantId)->delete());
    }

    private function clearScans(int $retainDays, ?int $tenantId): int
    {
        $cutoff = Carbon::today()->subDays($retainDays)->toDateString();
        $cleared = 0;

        $this->ownedBy(GuestIdentityDocument::where('created_at', '<', $cutoff), $tenantId)
            ->where(function ($query) {
                $query->whereNotNull('scan_path')->orWhereNotNull('ocr_result');
            })
            ->orderBy('id')
            ->chunkById(200, function ($docs) use (&$cleared) {
                foreach ($docs as $doc) {
                    DB::transaction(function () use ($doc, &$cleared) {
                        $locked = GuestIdentityDocument::where('id', $doc->id)->lockForUpdate()->first();

                        if (! $locked) {
                            return;
                        }

                        if (is_string($locked->scan_path) && $locked->scan_path !== '' && Storage::disk('r2')->exists($locked->scan_path)) {
                            Storage::disk('r2')->delete($locked->scan_path);
                            $cleared++;
                        }

                        $locked->update(['scan_path' => null, 'ocr_result' => null]);
                    });
                }
            });

        return $cleared;
    }
}
