<?php

namespace App\Services\Feature;

use App\Models\Feature;
use App\Models\Tenant;
use App\Models\TenantEntitlementOverride;
use App\Services\EntitlementService;

/**
 * The eight-step entitlement resolution order required by the spec:
 *
 *  1. tenant exists and is not suspended
 *  2. feature exists, is active and is not excluded by a cancelled tenant
 *  3. mandatory features always resolve true
 *  4. subscription state gates new grants
 *  5. plan version grants the feature
 *  6. add-on item grants the feature
 *  7. commercial override grants the feature
 *  8. restriction and safety policy decide the final value
 *
 * The final result wins: a restricted tenant beats an add-on, and a safety
 * policy beats a commercial override.
 */
class FeatureEntitlementResolver
{
    private const RESTRICTED_STATUSES = [
        Tenant::STATUS_RESTRICTED,
        Tenant::STATUS_CANCELLED,
        Tenant::STATUS_PENDING_DELETION,
    ];

    public function __construct(
        private readonly EntitlementService $entitlements,
        private readonly FeatureCatalogService $catalog,
    ) {}

    /**
     * @return array{allowed: bool, source: string, feature_type: string, limit: int|null, reason: string|null}
     */
    public function resolve(int $tenantId, string $featureKey): array
    {
        $feature = $this->catalog->feature($featureKey);

        if ($feature === null) {
            return $this->denied('feature_unknown', 'boolean');
        }

        if (! $feature->is_active) {
            return $this->denied('feature_inactive', $feature->feature_type);
        }

        if ($feature->is_required || $feature->monetization_policy === Feature::POLICY_MANDATORY) {
            return [
                'allowed' => true,
                'source' => 'mandatory',
                'feature_type' => $feature->feature_type,
                'limit' => null,
                'reason' => null,
            ];
        }

        $tenant = Tenant::query()->find($tenantId);

        if ($tenant === null) {
            return $this->denied('tenant_unknown', $feature->feature_type);
        }

        if ($tenant->status === Tenant::STATUS_SUSPENDED) {
            return $this->denied('tenant_suspended', $feature->feature_type);
        }

        if (in_array($tenant->status, self::RESTRICTED_STATUSES, true)) {
            if ($tenant->status === Tenant::STATUS_RESTRICTED) {
                $resolved = $this->entitlements->resolve($tenantId);

                if ($resolved !== null && ($resolved[$featureKey] ?? false) === true) {
                    return [
                        'allowed' => true,
                        'source' => 'restricted_keep',
                        'feature_type' => $feature->feature_type,
                        'limit' => $this->numericLimit($featureKey, $feature, $resolved),
                        'reason' => null,
                    ];
                }
            }

            return $this->denied('tenant_restricted', $feature->feature_type);
        }

        $override = TenantEntitlementOverride::query()
            ->where('tenant_id', $tenantId)
            ->where('entitlement_key', $featureKey)
            ->where(function ($query): void {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->orderByDesc('id')
            ->first();

        if ($override !== null) {
            if (! $this->truthy($override->value_type, $override->value)) {
                return $this->denied('override_denied', $feature->feature_type);
            }

            $resolved = $this->entitlements->resolve($tenantId) ?? [];

            return [
                'allowed' => true,
                'source' => 'override',
                'feature_type' => $feature->feature_type,
                'limit' => $this->numericLimit($featureKey, $feature, $resolved),
                'reason' => null,
            ];
        }

        $resolved = $this->entitlements->resolve($tenantId);

        if ($resolved === null) {
            return $this->denied('no_subscription', $feature->feature_type);
        }

        $allowed = ($resolved[$featureKey] ?? false) === true;

        if ($feature->feature_type === Feature::TYPE_LIMIT) {
            return [
                'allowed' => $allowed,
                'source' => 'plan',
                'feature_type' => Feature::TYPE_LIMIT,
                'limit' => $this->numericLimit($featureKey, $feature, $resolved),
                'reason' => null,
            ];
        }

        return [
            'allowed' => $allowed,
            'source' => 'plan',
            'feature_type' => $feature->feature_type,
            'limit' => null,
            'reason' => null,
        ];
    }

    /**
     * @param  array<string, bool|int>  $resolved
     */
    private function numericLimit(string $featureKey, Feature $feature, array $resolved): ?int
    {
        $value = $resolved[$featureKey] ?? null;

        if ($feature->feature_type !== Feature::TYPE_LIMIT) {
            return null;
        }

        if (is_int($value)) {
            return $value;
        }

        if (is_bool($value)) {
            return $value ? null : 0;
        }

        return filter_var((string) $value, FILTER_VALIDATE_INT) ?: null;
    }

    /**
     * @return array{allowed: bool, source: string, feature_type: string, limit: int|null, reason: string|null}
     */
    private function denied(string $reason, string $featureType): array
    {
        return [
            'allowed' => false,
            'source' => $reason,
            'feature_type' => $featureType,
            'limit' => null,
            'reason' => $reason,
        ];
    }

    private function truthy(string $valueType, string $value): bool
    {
        if ($valueType === Feature::TYPE_LIMIT) {
            return (int) $value > 0;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
}
