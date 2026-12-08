<?php

namespace App\Console\Commands;

use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\PlanVersion;
use App\Models\PlanVersionFeature;
use App\Models\Subscription;
use App\Services\Feature\PricingService;
use App\Support\TenantDatabaseContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BackfillPlanVersionsCommand extends Command
{
    protected $signature = 'catalog:backfill-versions';

    protected $description = 'Backfill published v1 PlanVersion and PlanPrice rows for plans and pin unversioned subscriptions.';

    public function handle(PricingService $pricing, TenantDatabaseContext $context): int
    {
        return $context->run(null, null, function () use ($pricing): int {
            $versionsCreated = 0;
            $pricesCreated = 0;
            $subscriptionsPinned = 0;

            DB::transaction(function () use ($pricing, &$versionsCreated, &$pricesCreated, &$subscriptionsPinned): void {
                Plan::query()->with(['entitlements', 'versions.prices'])->orderBy('id')->each(function (Plan $plan) use (&$versionsCreated, &$pricesCreated): void {
                    $version = $plan->versions
                        ->where('status', PlanVersion::STATUS_PUBLISHED)
                        ->sortByDesc('version')
                        ->first();

                    if ($version === null) {
                        $nextVersion = ((int) $plan->versions->max('version')) + 1;
                        $version = PlanVersion::create([
                            'plan_id' => $plan->id,
                            'version' => $nextVersion,
                            'key' => $plan->key,
                            'name' => $plan->name,
                            'sort_order' => $plan->sort_order,
                            'monthly_price_minor' => $plan->monthly_price_minor,
                            'currency' => $plan->currency,
                            'status' => PlanVersion::STATUS_PUBLISHED,
                            'published_at' => now(),
                        ]);

                        foreach ($plan->entitlements->values() as $index => $entitlement) {
                            PlanVersionFeature::create([
                                'plan_version_id' => $version->id,
                                'entitlement_key' => $entitlement->entitlement_key,
                                'value_type' => $entitlement->value_type,
                                'value' => $entitlement->value,
                                'sort_order' => $index * 10,
                            ]);
                        }

                        $versionsCreated++;
                    }

                    $hasMonthlyPrice = $version->prices()
                        ->where('status', 'published')
                        ->where('interval', 'monthly')
                        ->exists();

                    if (! $hasMonthlyPrice && $plan->monthly_price_minor > 0) {
                        PlanPrice::create([
                            'plan_version_id' => $version->id,
                            'amount_minor' => $plan->monthly_price_minor,
                            'currency' => $plan->currency,
                            'interval' => 'monthly',
                            'effective_from' => now()->toDateString(),
                            'status' => 'published',
                        ]);
                        $pricesCreated++;
                    }

                    $hasAnnualPrice = $version->prices()
                        ->where('status', 'published')
                        ->where('interval', 'annual')
                        ->exists();

                    if (! $hasAnnualPrice && $plan->annual_price_minor !== null && $plan->annual_price_minor > 0) {
                        PlanPrice::create([
                            'plan_version_id' => $version->id,
                            'amount_minor' => $plan->annual_price_minor,
                            'currency' => $plan->currency,
                            'interval' => 'annual',
                            'effective_from' => now()->toDateString(),
                            'status' => 'published',
                        ]);
                        $pricesCreated++;
                    }
                });

                Subscription::query()
                    ->with('plan')
                    ->where(function ($query): void {
                        $query->whereNull('plan_version_id')->orWhereNull('plan_price_id');
                    })
                    ->orderBy('id')
                    ->each(function (Subscription $subscription) use ($pricing, &$subscriptionsPinned): void {
                        $version = $subscription->planVersion ?? PlanVersion::query()
                            ->where('plan_id', $subscription->plan_id)
                            ->where('status', PlanVersion::STATUS_PUBLISHED)
                            ->orderByDesc('version')
                            ->first();

                        if ($version === null) {
                            return;
                        }

                        $interval = $subscription->billing_cycle === 'annual' ? 'annual' : 'monthly';
                        $price = $subscription->planPrice ?? $pricing->forPlanVersion($version, now(), $subscription->plan->currency, $interval);

                        $subscription->update([
                            'plan_version_id' => $version->id,
                            'plan_price_id' => $price?->id,
                        ]);

                        $subscriptionsPinned++;
                    });
            });

            $this->info("Backfill complete: {$versionsCreated} versions, {$pricesCreated} prices, {$subscriptionsPinned} subscriptions pinned.");

            return self::SUCCESS;
        }, isGlobalAdmin: true);
    }
}
