<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\PlanEntitlement;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\TenantEntitlementOverride;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Resolves what a branch (property) may use, in the order the spec requires:
 * the subscription state first, then the base plan, then active add-ons, then
 * time-limited commercial overrides. Role permissions are checked separately.
 *
 * Every branch owns its plan and add-ons. The tenant-level resolver merges its
 * branches and exists only for hotel-wide pages such as the platform console.
 */
class EntitlementService
{
    private const VERSION_KEY = 'entitlements:version';

    public function allows(?int $tenantId, string $key): bool
    {
        if ($tenantId === null) {
            return true;
        }

        $resolved = $this->resolve($tenantId);

        if ($resolved === null) {
            return ! config('entitlements.enforce_without_subscription');
        }

        return ($resolved[$key] ?? false) === true;
    }

    /**
     * Whether a single branch is entitled to a key. Add-ons bought by a
     * sibling branch never leak into this branch.
     */
    public function allowsForBranch(?Branch $branch, string $key): bool
    {
        if (! $branch instanceof Branch) {
            return true;
        }

        $resolved = $this->resolveForBranch($branch);

        if ($resolved === null) {
            return ! config('entitlements.enforce_without_subscription');
        }

        return ($resolved[$key] ?? false) === true;
    }

    /**
     * The numeric limit for a key, or null when the tenant has no limit
     * recorded or entitlements are not enforced for it.
     */
    public function limit(?int $tenantId, string $key): ?int
    {
        if ($tenantId === null) {
            return null;
        }

        $value = ($this->resolve($tenantId) ?? [])[$key] ?? null;

        return is_int($value) ? $value : null;
    }

    public function limitForBranch(?Branch $branch, string $key): ?int
    {
        if (! $branch instanceof Branch) {
            return null;
        }

        $value = ($this->resolveForBranch($branch) ?? [])[$key] ?? null;

        return is_int($value) ? $value : null;
    }

    /**
     * Whether adding $adding more of a counted resource would exceed the
     * tenant's numeric limit. A tenant with no recorded limit is never blocked.
     */
    public function limitExceeded(?int $tenantId, string $key, int $current, int $adding = 1): bool
    {
        $limit = $this->limit($tenantId, $key);

        return $limit !== null && $current + $adding > $limit;
    }

    public function branchLimitExceeded(?Branch $branch, string $key, int $current, int $adding = 1): bool
    {
        $limit = $this->limitForBranch($branch, $key);

        return $limit !== null && $current + $adding > $limit;
    }

    /**
     * Every resolved entitlement across the hotel's branches. Branch-level
     * booleans are true when any branch holds them; numeric limits take the
     * largest value. Null when no branch on the hotel has a subscription.
     *
     * @return array<string, bool|int>|null
     */
    public function resolve(int $tenantId): ?array
    {
        $storedVersion = Cache::get(self::VERSION_KEY);
        $version = is_int($storedVersion) ? $storedVersion : 1;
        $ttl = config()->integer('entitlements.cache_ttl');

        /** @var array{subscribed: bool, entitlements: array<string, bool|int>} $payload */
        $payload = Cache::remember(
            "entitlements:{$version}:tenant:{$tenantId}",
            $ttl,
            fn (): array => $this->computeTenant($tenantId),
        );

        return $payload['subscribed'] ? $payload['entitlements'] : null;
    }

    /**
     * Every resolved entitlement for one branch, or null when the branch has
     * no subscription.
     *
     * @return array<string, bool|int>|null
     */
    public function resolveForBranch(Branch $branch): ?array
    {
        $storedVersion = Cache::get(self::VERSION_KEY);
        $version = is_int($storedVersion) ? $storedVersion : 1;
        $ttl = config()->integer('entitlements.cache_ttl');

        /** @var array{subscribed: bool, entitlements: array<string, bool|int>} $payload */
        $payload = Cache::remember(
            "entitlements:{$version}:branch:{$branch->id}",
            $ttl,
            fn (): array => $this->computeBranch($branch),
        );

        return $payload['subscribed'] ? $payload['entitlements'] : null;
    }

    /**
     * Invalidate every cached resolution. Call after any plan, subscription
     * or override change.
     */
    public function flush(): void
    {
        Cache::add(self::VERSION_KEY, 1);
        Cache::increment(self::VERSION_KEY);
    }

    /**
     * @return array{subscribed: bool, entitlements: array<string, bool|int>}
     */
    private function computeBranch(Branch $branch): array
    {
        $subscription = Subscription::query()
            ->with(['plan.entitlements', 'planVersion.features', 'items'])
            ->where('branch_id', $branch->id)
            ->first();

        if ($subscription === null) {
            // Legacy rows still carry the subscription on the tenant.
            $subscription = Subscription::query()
                ->with(['plan.entitlements', 'planVersion.features', 'items'])
                ->where('tenant_id', $branch->tenant_id)
                ->whereNull('branch_id')
                ->first();
        }

        if ($subscription === null) {
            return ['subscribed' => false, 'entitlements' => []];
        }

        $entitlements = $this->entitlementsFromSubscription($subscription);

        foreach ($this->overridesFor($branch->tenant_id, $branch->id) as $override) {
            $entitlements[$override->entitlement_key] = $this->cast($override->value_type, $override->value);
        }

        if (! $subscription->hasFullAccess()) {
            $entitlements = $this->restrict($entitlements);
        }

        return ['subscribed' => true, 'entitlements' => $entitlements];
    }

    /**
     * @return array{subscribed: bool, entitlements: array<string, bool|int>}
     */
    private function computeTenant(int $tenantId): array
    {
        $subscriptions = Subscription::query()
            ->with(['plan.entitlements', 'planVersion.features', 'items'])
            ->where('tenant_id', $tenantId)
            ->get();

        if ($subscriptions->isEmpty()) {
            return ['subscribed' => false, 'entitlements' => []];
        }

        $merged = [];
        $anyRestricted = false;

        foreach ($subscriptions as $subscription) {
            $branchEntitlements = $this->entitlementsFromSubscription($subscription);

            if (! $subscription->hasFullAccess()) {
                $branchEntitlements = $this->restrict($branchEntitlements);
                $anyRestricted = true;
            }

            $merged = $this->merge($merged, $branchEntitlements);
        }

        foreach ($this->overridesFor($tenantId, null) as $override) {
            $merged[$override->entitlement_key] = $this->cast($override->value_type, $override->value);
        }

        // A restricted subscription stays restricted even if a commercial
        // override would otherwise re-enable its premium modules.
        if ($anyRestricted) {
            $merged = $this->restrict($merged);
        }

        return ['subscribed' => true, 'entitlements' => $merged];
    }

    /**
     * @return array<string, bool|int>
     */
    private function entitlementsFromSubscription(Subscription $subscription): array
    {
        $entitlements = [];

        $versionFeatures = $subscription->planVersion?->features;

        if ($versionFeatures !== null && $versionFeatures->isNotEmpty()) {
            foreach ($versionFeatures as $feature) {
                $entitlements[$feature->entitlement_key] = $this->cast($feature->value_type, $feature->value);
            }
        } else {
            foreach ($subscription->plan->entitlements as $entitlement) {
                $entitlements[$entitlement->entitlement_key] = $this->cast($entitlement->value_type, $entitlement->value);
            }
        }

        $today = now()->toDateString();

        foreach ($subscription->items as $item) {
            if ($item->item_type !== 'addon' || $item->status !== 'active') {
                continue;
            }

            if ($item->effective_from !== null && $item->effective_from->toDateString() > $today) {
                continue;
            }

            if ($item->effective_until !== null && $item->effective_until->toDateString() < $today) {
                continue;
            }

            if ($item->entitlement_key !== null && $item->value !== null) {
                $entitlements[$item->entitlement_key] = $this->cast($item->value_type ?? 'boolean', $item->value);
            }
        }

        return $entitlements;
    }

    /**
     * @param  array<string, bool|int>  $left
     * @param  array<string, bool|int>  $right
     * @return array<string, bool|int>
     */
    private function merge(array $left, array $right): array
    {
        foreach ($right as $key => $value) {
            $existing = $left[$key] ?? null;

            $left[$key] = match (true) {
                is_int($value) => is_int($existing) ? max($existing, $value) : $value,
                $value === true => true,
                default => $existing ?? $value,
            };
        }

        return $left;
    }

    /**
     * Overrides scoped to the branch plus hotel-wide overrides.
     *
     * @return Collection<int, TenantEntitlementOverride>
     */
    private function overridesFor(int $tenantId, ?int $branchId): Collection
    {
        return TenantEntitlementOverride::query()
            ->where('tenant_id', $tenantId)
            ->where(function ($query) use ($branchId): void {
                $query->whereNull('branch_id');

                if ($branchId !== null) {
                    $query->orWhere('branch_id', $branchId);
                }
            })
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  array<string, bool|int>  $entitlements
     * @return array<string, bool|int>
     */
    private function restrict(array $entitlements): array
    {
        $kept = config('entitlements.restricted_keeps');
        $kept = is_array($kept) ? $kept : [];

        $restricted = [];

        foreach ($entitlements as $key => $value) {
            $restricted[$key] = in_array($key, $kept, true) ? $value : (is_int($value) ? 0 : false);
        }

        return $restricted;
    }

    private function cast(string $type, string $value): bool|int
    {
        return $type === PlanEntitlement::TYPE_INTEGER_LIMIT
            ? (int) $value
            : filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
}
