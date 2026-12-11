<?php

namespace App\Services\Feature;

use App\Models\Tenant;

/**
 * Human-readable explanation for "Why can't tenant X use Y?". Turns the
 * eight-step resolution into the source, the limit and the next actionable
 * step (upgrade, override, restriction, safety policy).
 */
class EntitlementExplainer
{
    /**
     * @param  array{allowed: bool, source: string, feature_type: string, limit: int|null, reason: string|null}  $resolution
     * @return array{allowed: bool, feature_key: string, source: string, reason: string|null, limit: int|null, message: string, next_step?: string}
     */
    public function explain(Tenant $tenant, string $featureKey, array $resolution): array
    {
        if ($resolution['allowed']) {
            return [
                'allowed' => true,
                'feature_key' => $featureKey,
                'source' => $resolution['source'],
                'reason' => null,
                'limit' => $resolution['limit'],
                'message' => 'Tenant is entitled to use this feature.',
            ];
        }

        $reason = (string) ($resolution['reason'] ?? 'not_entitled');

        $next = match ($reason) {
            'no_subscription', 'tenant_unknown', 'tenant_suspended', 'tenant_restricted' => 'subscribe_or_upgrade',
            'override_denied' => 'approval_or_revoke_override',
            'feature_unknown', 'feature_inactive' => 'admin_review',
            default => 'plan_change',
        };

        return [
            'allowed' => false,
            'feature_key' => $featureKey,
            'source' => $resolution['source'],
            'reason' => $reason,
            'limit' => $resolution['limit'],
            'next_step' => $next,
            'message' => $this->messageFor($reason, $featureKey),
        ];
    }

    private function messageFor(string $reason, string $featureKey): string
    {
        return match ($reason) {
            'no_subscription' => "No subscription is active for this feature [$featureKey].",
            'tenant_suspended' => 'The tenant is suspended; no new usage may start.',
            'tenant_restricted' => 'The tenant is restricted; the feature is blocked.',
            'override_denied' => 'The entitlement override was denied or expired.',
            'feature_unknown' => "The feature [$featureKey] is not in the catalog.",
            'feature_inactive' => "The feature [$featureKey] is inactive in the catalog.",
            default => "The tenant is not entitled to use [$featureKey].",
        };
    }
}
