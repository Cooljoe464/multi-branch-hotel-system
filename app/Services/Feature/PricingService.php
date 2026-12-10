<?php

namespace App\Services\Feature;

use App\Models\AddonPrice;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\PlanVersion;
use Carbon\CarbonInterface;

/**
 * Effective-dated, immutable pricing. New prices are inserted as new rows;
 * existing prices are never rewritten, so published agreements keep their
 * frozen amounts.
 */
class PricingService
{
    public function latestPublishedVersion(Plan $plan): ?PlanVersion
    {
        return PlanVersion::query()
            ->where('plan_id', $plan->id)
            ->where('status', PlanVersion::STATUS_PUBLISHED)
            ->orderByDesc('version')
            ->first();
    }

    /**
     * The price in force for $version on $date, or null when no published
     * price covers that day.
     */
    public function forPlanVersion(PlanVersion $version, CarbonInterface $date, ?string $currency = 'NGN', string $interval = 'monthly'): ?PlanPrice
    {
        return PlanPrice::query()
            ->where('plan_version_id', $version->id)
            ->where('status', 'published')
            ->where('interval', $interval)
            ->whereDate('effective_from', '<=', $date)
            ->where(function ($query) use ($date): void {
                $query->whereNull('effective_until')->orWhereDate('effective_until', '>=', $date);
            })
            ->where('currency', $currency)
            ->orderByDesc('effective_from')
            ->first();
    }

    public function priceForAddon(int $addonId, CarbonInterface $date, ?string $currency = 'NGN', string $interval = 'monthly'): ?AddonPrice
    {
        return AddonPrice::query()
            ->where('addon_id', $addonId)
            ->where('status', 'published')
            ->where('interval', $interval)
            ->whereDate('effective_from', '<=', $date)
            ->where(function ($query) use ($date): void {
                $query->whereNull('effective_until')->orWhereDate('effective_until', '>=', $date);
            })
            ->where('currency', $currency)
            ->orderByDesc('effective_from')
            ->first();
    }
}
