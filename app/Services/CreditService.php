<?php

namespace App\Services;

use App\Models\Credit;
use App\Models\Tenant;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Commercial credits held against a tenant: issued by the platform (refunds,
 * goodwill, overage rebates) and consumable against entitlement grants or
 * overage settlements before an invoice is charged.
 */
class CreditService
{
    public function __construct(private readonly BillingService $billing) {}

    public function issue(Tenant $tenant, string $entitlementKey, int $amountMinor, string $source, ?CarbonInterface $expiresAt = null, ?int $createdBy = null): Credit
    {
        return Credit::create([
            'tenant_id' => $tenant->id,
            'entitlement_key' => $entitlementKey,
            'amount_minor' => $amountMinor,
            'currency' => 'NGN',
            'source' => $source,
            'expires_at' => $expiresAt,
            'status' => Credit::STATUS_AVAILABLE,
            'created_by' => $createdBy,
        ]);
    }

    public function available(Tenant $tenant, ?string $entitlementKey = null): int
    {
        $query = Credit::query()
            ->where('tenant_id', $tenant->id)
            ->where('status', Credit::STATUS_AVAILABLE)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>=', now()->toDateString()));

        if ($entitlementKey !== null) {
            $query->where(fn ($q) => $q->whereNull('entitlement_key')->orWhere('entitlement_key', $entitlementKey));
        }

        return (int) (clone $query)->sum('amount_minor');
    }

    /**
     * Consume up to $amountMinor of credit against a tenant (and optionally an
     * entitlement key), oldest credit first. Returns the amount consumed.
     */
    public function consume(Tenant $tenant, ?string $entitlementKey, int $amountMinor): int
    {
        if ($amountMinor <= 0) {
            return 0;
        }

        $consumed = 0;

        DB::transaction(function () use ($tenant, $entitlementKey, &$amountMinor, &$consumed): void {
            $credits = Credit::query()
                ->where('tenant_id', $tenant->id)
                ->where('status', Credit::STATUS_AVAILABLE)
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>=', now()->toDateString()))
                ->when(
                    $entitlementKey !== null,
                    fn ($q) => $q->where(fn ($c) => $c->whereNull('entitlement_key')->orWhere('entitlement_key', $entitlementKey)),
                )
                ->orderBy('id')
                ->get();

            foreach ($credits as $credit) {
                if ($amountMinor <= 0) {
                    break;
                }

                $take = min($amountMinor, $credit->amount_minor);

                if ($take <= 0) {
                    continue;
                }

                $credit->update(['amount_minor' => $credit->amount_minor - $take]);
                $consumed += $take;
                $amountMinor -= $take;

                if ($credit->fresh()->amount_minor === 0) {
                    $credit->update(['status' => Credit::STATUS_CONSUMED]);
                }
            }
        });

        return $consumed;
    }
}
