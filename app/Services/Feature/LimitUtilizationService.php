<?php

namespace App\Services\Feature;

use App\Models\ApiKey;
use App\Models\ApiKeyDailyUsage;
use App\Models\Branch;
use App\Models\DoorLockGateway;
use App\Models\Feature;
use App\Models\Room;

/**
 * Reports how much of a limit a tenant is using, so the console can show
 * utilization before an upgrade or an override. Applies only to limit-type
 * features; metered features use usage aggregation instead.
 */
class LimitUtilizationService
{
    public function __construct(
        private readonly FeatureCatalogService $catalog,
        private readonly FeatureEntitlementResolver $resolver,
    ) {}

    /**
     * @return array<string, mixed>|null
     */
    public function utilization(int $tenantId, string $featureKey): ?array
    {
        $feature = $this->catalog->feature($featureKey);

        if ($feature === null || $feature->feature_type !== Feature::TYPE_LIMIT) {
            return null;
        }

        $resolution = $this->resolver->resolve($tenantId, $featureKey);

        if (! $resolution['allowed']) {
            return [
                'feature_key' => $featureKey,
                'allowed' => false,
                'limit' => null,
                'used' => null,
                'utilization' => null,
            ];
        }

        $limit = $resolution['limit'];

        if ($limit === null) {
            return ['feature_key' => $featureKey, 'allowed' => true, 'limit' => null, 'used' => null, 'utilization' => null];
        }

        $used = $this->used($tenantId, $featureKey);

        return [
            'feature_key' => $featureKey,
            'allowed' => true,
            'limit' => $limit,
            'used' => $used,
            'utilization' => $limit > 0 ? (float) min(100, ($used / $limit) * 100) : 0.0,
        ];
    }

    private function used(int $tenantId, string $featureKey): int
    {
        return match ($featureKey) {
            'limits.rooms.max' => (int) Room::query()
                ->whereHas('branch', fn ($query) => $query->where('tenant_id', $tenantId))
                ->count(),
            'limits.properties.max' => $this->countBranches($tenantId),
            'limits.wifi.nas.max' => (int) DoorLockGateway::query()->where('tenant_id', $tenantId)->count(),
            'limits.api.keys.max' => (int) ApiKey::query()->where('tenant_id', $tenantId)->count(),
            'limits.api.daily_calls' => (int) ApiKeyDailyUsage::query()
                ->where('tenant_id', $tenantId)
                ->where('usage_date', '>=', now()->startOfMonth()->toDateString())
                ->sum('request_count'),
            default => 0,
        };
    }

    private function countBranches(int $tenantId): int
    {
        return (int) Branch::query()->where('tenant_id', $tenantId)->count();
    }
}
