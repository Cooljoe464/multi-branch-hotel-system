<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Credit;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\PlanVersion;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Services\Feature\PricingService as FeaturePricingService;
use Illuminate\Support\Facades\DB;

/**
 * Commercial lifecycle for tenants: starts trial subscriptions for
 * freshly provisioned properties and lets the platform control layer
 * reconcile plans without touching the provisioning path.
 */
class SubscriptionService
{
    public function __construct(
        private readonly BillingService $billing,
        private readonly FeaturePricingService $pricing,
    ) {}

    /**
     * Start a trial subscription on the given active plan key. A branch now
     * owns its plan; callers without a branch fall back to the hotel's
     * primary branch, then to a legacy tenant-level subscription.
     */
    public function startTrial(Tenant $tenant, string $planKey, int $trialDays = 30, ?Branch $branch = null): ?Subscription
    {
        $plan = Plan::query()->where('key', $planKey)->where('is_active', true)->first();

        if ($plan === null) {
            return null;
        }

        $branch ??= $this->branchForNewSubscription($tenant);
        [$version, $price] = $this->resolveActiveVersionAndPrice($plan);

        $subscription = $this->resolveSubscription($tenant, $branch);

        if ($subscription !== null) {
            $subscription->update([
                'plan_id' => $plan->id,
                'plan_version_id' => $version?->id,
                'plan_price_id' => $price?->id,
            ]);

            return $subscription;
        }

        return Subscription::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch?->id,
            'plan_id' => $plan->id,
            'plan_version_id' => $version?->id,
            'plan_price_id' => $price?->id,
            'status' => Subscription::STATUS_TRIALING,
            'trial_ends_at' => now()->addDays($trialDays),
        ]);
    }

    /**
     * Start the trial that belongs to a newly created branch.
     */
    public function startTrialForBranch(Branch $branch, string $planKey, int $trialDays = 30): ?Subscription
    {
        return $this->startTrial($branch->tenant, $planKey, $trialDays, $branch);
    }

    /**
     * Provision a freshly approved property: start the core plan trial for
     * the chosen number of days and move the tenant into the trialing state.
     */
    public function provisionTrial(Tenant $tenant, string $planKey, int $trialDays, ?Branch $branch = null): ?Subscription
    {
        $subscription = $this->startTrial($tenant, $planKey, $trialDays, $branch);

        if ($subscription !== null) {
            $tenant->update(['status' => Tenant::STATUS_TRIALING]);
        }

        return $subscription;
    }

    /**
     * Assign an active plan to a tenant: opens a trial for new tenants,
     * immediately switches with proration when $mode === 'immediate', or
     * schedules an end-of-cycle switch when $mode === 'end_of_cycle'.
     */
    public function assignPlan(
        Tenant $tenant,
        int $planId,
        ?int $actorId = null,
        string $reason = 'Platform plan assignment',
        string $mode = 'immediate',
        ?Branch $branch = null,
    ): Subscription {
        $branch ??= $tenant->primaryBranch();

        return $this->assignPlanToBranchTarget($tenant, $branch, $planId, $actorId, $reason, $mode);
    }

    /**
     * Assign a plan to one branch of the hotel. This is the primary entry
     * point used by the platform console.
     */
    public function assignPlanToBranch(
        Branch $branch,
        int $planId,
        ?int $actorId = null,
        string $reason = 'Platform plan assignment',
        string $mode = 'immediate',
    ): Subscription {
        return $this->assignPlanToBranchTarget($branch->tenant, $branch, $planId, $actorId, $reason, $mode);
    }

    private function assignPlanToBranchTarget(
        Tenant $tenant,
        ?Branch $branch,
        int $planId,
        ?int $actorId,
        string $reason,
        string $mode,
    ): Subscription {
        $plan = Plan::query()->where('id', $planId)->where('is_active', true)->firstOrFail();
        $subscription = $this->resolveSubscription($tenant, $branch);

        if ($subscription === null) {
            [$version, $price] = $this->resolveActiveVersionAndPrice($plan);

            $subscription = Subscription::create([
                'tenant_id' => $tenant->id,
                'branch_id' => $branch?->id,
                'plan_id' => $plan->id,
                'plan_version_id' => $version?->id,
                'plan_price_id' => $price?->id,
                'status' => Subscription::STATUS_TRIALING,
                'trial_ends_at' => now()->addDays((int) config('billing.trial_days')),
            ]);

            $subscription->items()->create([
                'item_type' => 'plan',
                'entitlement_key' => $plan->key,
                'value_type' => 'boolean',
                'value' => 'true',
                'quantity' => 1,
                'price_minor' => 0,
                'currency' => $price?->currency ?? $plan->currency,
                'status' => 'active',
                'effective_from' => now()->toDateString(),
                'effective_until' => optional($subscription->trial_ends_at)->toDateString(),
                'reason' => $reason,
                'created_by' => $actorId,
            ]);

            return $subscription;
        }

        $cycle = $subscription->billing_cycle ?: 'monthly';
        [$version, $price] = $this->resolveActiveVersionAndPrice($plan, $cycle);

        if ($mode === 'end_of_cycle') {
            return $this->schedulePlanChange($subscription, $plan, $version, $price);
        }

        return DB::transaction(function () use ($subscription, $plan, $version, $price, $actorId, $reason): Subscription {
            $quote = $this->recordPlanItem($subscription, $plan, $price, $actorId, $reason);

            if ($quote['credit_excess_minor'] > 0) {
                Credit::create([
                    'tenant_id' => $subscription->tenant_id,
                    'entitlement_key' => $plan->key,
                    'amount_minor' => $quote['credit_excess_minor'],
                    'currency' => $quote['currency'],
                    'source' => 'plan_proration_credit',
                    'status' => 'available',
                    'created_by' => $actorId,
                ]);
            }

            $subscription->update([
                'plan_id' => $plan->id,
                'plan_version_id' => $version?->id,
                'plan_price_id' => $price?->id,
                'scheduled_plan_id' => null,
                'scheduled_plan_version_id' => null,
                'scheduled_plan_price_id' => null,
                'scheduled_change_at' => null,
            ]);

            return $subscription->fresh();
        });
    }

    /**
     * Schedule a plan change (typically a downgrade) for the end of the
     * current billing period so the tenant keeps paid entitlements until renewal.
     */
    public function schedulePlanChange(
        Subscription $subscription,
        Plan $targetPlan,
        ?PlanVersion $targetVersion = null,
        ?PlanPrice $targetPrice = null,
    ): Subscription {
        if ($targetVersion === null && $targetPrice === null) {
            [$targetVersion, $targetPrice] = $this->resolveActiveVersionAndPrice(
                $targetPlan,
                $subscription->billing_cycle ?: 'monthly',
            );
        }

        $effectiveAt = $subscription->current_period_ends_at ?? now()->endOfMonth();

        $subscription->update([
            'scheduled_plan_id' => $targetPlan->id,
            'scheduled_plan_version_id' => $targetVersion?->id,
            'scheduled_plan_price_id' => $targetPrice?->id,
            'scheduled_change_at' => $effectiveAt,
        ]);

        return $subscription->fresh();
    }

    public function cancelScheduledPlanChange(Subscription $subscription): Subscription
    {
        $subscription->update([
            'scheduled_plan_id' => null,
            'scheduled_plan_version_id' => null,
            'scheduled_plan_price_id' => null,
            'scheduled_change_at' => null,
        ]);

        return $subscription->fresh();
    }

    /**
     * Apply all scheduled plan changes whose effective date has arrived.
     */
    public function applyScheduledChanges(): int
    {
        $applied = 0;

        Subscription::query()
            ->with('scheduledPlan')
            ->whereNotNull('scheduled_plan_id')
            ->whereNotNull('scheduled_change_at')
            ->where('scheduled_change_at', '<=', now())
            ->whereNotIn('status', [Subscription::STATUS_CANCELLED])
            ->orderBy('id')
            ->chunkById(100, function ($subscriptions) use (&$applied): void {
                foreach ($subscriptions as $subscription) {
                    $targetPlan = $subscription->scheduledPlan;

                    if ($targetPlan === null) {
                        continue;
                    }

                    DB::transaction(function () use ($subscription, $targetPlan, &$applied): void {
                        $locked = Subscription::query()->whereKey($subscription->id)->lockForUpdate()->first();

                        if ($locked === null || $locked->scheduled_plan_id === null) {
                            return;
                        }

                        $locked->update([
                            'plan_id' => $locked->scheduled_plan_id,
                            'plan_version_id' => $locked->scheduled_plan_version_id,
                            'plan_price_id' => $locked->scheduled_plan_price_id,
                            'scheduled_plan_id' => null,
                            'scheduled_plan_version_id' => null,
                            'scheduled_plan_price_id' => null,
                            'scheduled_change_at' => null,
                        ]);

                        $locked->items()->create([
                            'item_type' => 'plan',
                            'entitlement_key' => $targetPlan->key,
                            'value_type' => 'boolean',
                            'value' => 'true',
                            'quantity' => 1,
                            'price_minor' => (int) ($locked->planPrice?->amount_minor ?? $targetPlan->monthly_price_minor),
                            'currency' => (string) ($locked->planPrice?->currency ?? $targetPlan->currency),
                            'status' => 'active',
                            'effective_from' => now()->toDateString(),
                            'effective_until' => optional($locked->current_period_ends_at)->toDateString() ?? now()->endOfMonth()->toDateString(),
                            'reason' => 'Scheduled end-of-cycle plan change',
                        ]);

                        $applied++;
                    });
                }
            });

        return $applied;
    }

    /**
     * The branch a subscription should be created on when the caller did not
     * pass one: the hotel's primary property. Null keeps the legacy
     * tenant-level subscription for installations that have no branch yet.
     */
    private function branchForNewSubscription(Tenant $tenant): ?Branch
    {
        return $tenant->primaryBranch();
    }

    /**
     * Resolve the subscription that belongs to the branch, then the hotel's
     * legacy tenant-level subscription.
     */
    private function resolveSubscription(Tenant $tenant, ?Branch $branch): ?Subscription
    {
        if ($branch instanceof Branch) {
            // A branch owns its subscription: reuse the branch's row or none.
            return Subscription::query()->where('branch_id', $branch->id)->first();
        }

        // No branch resolved: fall back to the hotel's legacy row, then to
        // the primary branch's subscription.
        $legacy = Subscription::query()
            ->where('tenant_id', $tenant->id)
            ->whereNull('branch_id')
            ->first();

        if ($legacy !== null) {
            return $legacy;
        }

        $primary = $tenant->primaryBranch();

        if ($primary === null) {
            return null;
        }

        return Subscription::query()->where('branch_id', $primary->id)->first();
    }

    /**
     * @return array{0: PlanVersion|null, 1: PlanPrice|null}
     */
    private function resolveActiveVersionAndPrice(Plan $plan, string $cycle = 'monthly'): array
    {
        $version = $this->pricing->latestPublishedVersion($plan);

        if ($version === null) {
            return [null, null];
        }

        $interval = $cycle === 'annual' ? 'annual' : 'monthly';
        $price = $this->pricing->forPlanVersion($version, now(), $plan->currency, $interval)
            ?? $this->pricing->forPlanVersion($version, now(), $plan->currency, 'monthly');

        return [$version, $price];
    }

    /**
     * Record the plan entitlement window that opened with the latest plan
     * assignment, prorated against the remaining days of the current billing
     * period.
     *
     * @return array{plan_key: string, currency: string, amount_minor: int, old_credit_minor: int, new_charge_minor: int, credit_excess_minor: int, tax_minor: int, total_minor: int, days: int, period_start: string, period_end: string}
     */
    private function recordPlanItem(Subscription $subscription, Plan $plan, ?PlanPrice $targetPrice, ?int $actorId, string $reason): array
    {
        $periodStart = now()->startOfMonth();
        $periodEnd = min($subscription->current_period_ends_at ?? now()->endOfMonth(), now()->endOfMonth());
        $quote = $this->billing->quotePlanChange($subscription, $plan, $periodStart, $periodEnd, null, $targetPrice);

        $subscription->items()->create([
            'item_type' => 'plan',
            'entitlement_key' => $plan->key,
            'value_type' => 'boolean',
            'value' => 'true',
            'quantity' => 1,
            'price_minor' => (int) $quote['amount_minor'],
            'currency' => (string) $quote['currency'],
            'status' => 'active',
            'effective_from' => now()->toDateString(),
            'effective_until' => $periodEnd->toDateString(),
            'reason' => $reason,
            'created_by' => $actorId,
        ]);

        return $quote;
    }
}
