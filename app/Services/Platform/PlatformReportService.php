<?php

namespace App\Services\Platform;

use App\Models\BillingInvoice;
use App\Models\Subscription;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use stdClass;

/**
 * Read-only commercial reporting for the platform console: recurring
 * revenue, plan mix, receivables ageing and metered usage. Aggregates only
 * — no guest identity or guest financial data is read here.
 */
class PlatformReportService
{
    public function __construct(private readonly PlatformMetricsService $metrics) {}

    /**
     * @return array{
     *     generated_at: string,
     *     tenants_by_status: array<string, int>,
     *     subscriptions_by_status: array<string, int>,
     *     plan_mix: array<int, array{plan: string, active: int}>,
     *     mrr: array<int, array{currency: string, amount_minor: int}>,
     *     receivables: array{count: int, overdue_count: int, total_minor: int, overdue_minor: int},
     *     usage_30_days: array<int, array{metric: string, total: int}>,
     *     pending_approvals: int,
     *     active_support_sessions: int
     * }
     */
    public function summary(?Carbon $now = null): array
    {
        $now ??= Carbon::now();

        return [
            'generated_at' => $now->toIso8601String(),
            'tenants_by_status' => $this->metrics->tenantCountsByStatus(),
            'subscriptions_by_status' => $this->subscriptionsByStatus(),
            'plan_mix' => $this->planMix(),
            'mrr' => $this->monthlyRecurringRevenue(),
            'receivables' => $this->receivables($now),
            'usage_30_days' => $this->usageLastThirtyDays($now),
            'pending_approvals' => $this->metrics->pendingApprovals(),
            'active_support_sessions' => $this->metrics->activeSupportSessions(),
        ];
    }

    /** @return array<string, int> */
    private function subscriptionsByStatus(): array
    {
        if (! Schema::hasTable('subscriptions')) {
            return [];
        }

        return Subscription::query()
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status')
            ->all();
    }

    /** @return array<int, array{plan: string, active: int}> */
    private function planMix(): array
    {
        if (! Schema::hasTable('subscriptions')) {
            return [];
        }

        return Subscription::query()
            ->with('plan:id,key,name')
            ->whereIn('status', Subscription::FULL_ACCESS_STATUSES)
            ->get()
            ->groupBy(fn (Subscription $subscription): string => $subscription->plan->name ?? 'Unassigned')
            ->map(fn ($group, string $plan): array => [
                'plan' => $plan,
                'active' => $group->count(),
            ])
            ->sortByDesc('active')
            ->values()
            ->all();
    }

    /** @return array<int, array{currency: string, amount_minor: int}> */
    private function monthlyRecurringRevenue(): array
    {
        if (! Schema::hasTable('subscriptions')) {
            return [];
        }

        return Subscription::query()
            ->with('plan:id,monthly_price_minor,currency')
            ->whereIn('status', Subscription::FULL_ACCESS_STATUSES)
            ->get()
            ->groupBy(fn (Subscription $subscription): string => (string) ($subscription->plan->currency ?? 'NGN'))
            ->map(fn ($group, string $currency): array => [
                'currency' => $currency,
                'amount_minor' => (int) $group->sum(fn (Subscription $subscription): int => (int) ($subscription->plan->monthly_price_minor ?? 0)),
            ])
            ->sortBy('currency')
            ->values()
            ->all();
    }

    /** @return array{count: int, overdue_count: int, total_minor: int, overdue_minor: int} */
    private function receivables(Carbon $now): array
    {
        if (! Schema::hasTable('billing_invoices')) {
            return ['count' => 0, 'overdue_count' => 0, 'total_minor' => 0, 'overdue_minor' => 0];
        }

        $issued = BillingInvoice::query()->where('status', BillingInvoice::STATUS_ISSUED);

        $count = (int) (clone $issued)->count();
        $total = (int) (clone $issued)->sum('total_minor');

        $overdue = (clone $issued)->where('due_at', '<', $now);
        $overdueCount = (int) (clone $overdue)->count();
        $overdueTotal = (int) (clone $overdue)->sum('total_minor');

        return [
            'count' => $count,
            'overdue_count' => $overdueCount,
            'total_minor' => $total,
            'overdue_minor' => $overdueTotal,
        ];
    }

    /** @return array<int, array{metric: string, total: int}> */
    private function usageLastThirtyDays(Carbon $now): array
    {
        if (! Schema::hasTable('tenant_usage_daily')) {
            return [];
        }

        return DB::table('tenant_usage_daily')
            ->whereDate('usage_date', '>=', $now->copy()->subDays(29)->toDateString())
            ->selectRaw('metric, sum("count") as total')
            ->groupBy('metric')
            ->orderBy('metric')
            ->get()
            ->map(fn (stdClass $row): array => [
                'metric' => (string) $row->metric,
                'total' => (int) $row->total,
            ])
            ->all();
    }
}
