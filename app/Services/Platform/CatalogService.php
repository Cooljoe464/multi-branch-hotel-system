<?php

namespace App\Services\Platform;

use App\Models\Addon;
use App\Models\AddonFeature;
use App\Models\AddonPrice;
use App\Models\ApprovalRequest;
use App\Models\Feature;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\PlanVersion;
use App\Models\PlanVersionFeature;
use App\Models\Subscription;
use App\Models\User;
use App\Services\EntitlementService;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Catalog and pricing changes for the platform console. Every mutation is
 * written to the immutable platform audit trail with a reason. Publishing a
 * plan version and setting a price both require an approved second approver,
 * and prices are inserted as new effective-dated rows so published
 * agreements and posted invoices are never rewritten.
 */
class CatalogService
{
    public function __construct(
        private readonly ApprovalService $approvals,
        private readonly PlatformAuditLogger $audit,
    ) {}

    /**
     * @param  array{key: string, name: string, currency: string, sort_order?: int, is_active?: bool, features?: array<int, array{entitlement_key: string, value_type: string, value: string}>}  $data
     */
    public function createPlan(
        array $data,
        User $actor,
        string $reason,
    ): Plan {
        $this->assertPlanFeaturesAllowed($data['features'] ?? []);

        return DB::transaction(function () use ($data, $actor, $reason): Plan {
            $plan = Plan::create([
                'key' => $data['key'],
                'name' => $data['name'],
                'currency' => $data['currency'],
                'sort_order' => $data['sort_order'] ?? ((int) Plan::query()->max('sort_order') + 10),
                'is_active' => $data['is_active'] ?? true,
                'monthly_price_minor' => 0,
                'annual_price_minor' => 0,
                'per_room_price_minor' => 0,
                'per_branch_price_minor' => 0,
                'onboarding_fee_minor' => 0,
            ]);

            $version = PlanVersion::create([
                'plan_id' => $plan->id,
                'version' => 1,
                'key' => $plan->key,
                'name' => $plan->name,
                'sort_order' => $plan->sort_order,
                'monthly_price_minor' => 0,
                'currency' => $plan->currency,
                'status' => PlanVersion::STATUS_DRAFT,
            ]);

            foreach (array_values($data['features'] ?? []) as $index => $feature) {
                PlanVersionFeature::create([
                    'plan_version_id' => $version->id,
                    'entitlement_key' => $feature['entitlement_key'],
                    'value_type' => $feature['value_type'],
                    'value' => $feature['value'],
                    'sort_order' => $index * 10,
                ]);
            }

            $this->audit->record(
                $actor,
                'catalog',
                'plan.create',
                'plan',
                $plan->id,
                null,
                $reason,
                null,
                [
                    'key' => $plan->key,
                    'name' => $plan->name,
                    'currency' => $plan->currency,
                    'features_count' => count($data['features'] ?? []),
                ],
            );

            return $plan->fresh(['versions.features']);
        });
    }

    /**
     * @param  array{name: string, description?: string|null, highlights?: array<int, string>|null, sort_order?: int, is_active?: bool, is_enterprise?: bool, features?: array<int, array{entitlement_key: string, value_type: string, value: string}>|null}  $data
     */
    public function updatePlan(
        Plan $plan,
        array $data,
        User $actor,
        string $reason,
    ): Plan {
        return DB::transaction(function () use ($plan, $data, $actor, $reason): Plan {
            $before = $plan->only(['name', 'description', 'highlights', 'sort_order', 'is_active', 'is_enterprise']);

            $plan->update([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'highlights' => $data['highlights'] ?? null,
                'sort_order' => $data['sort_order'] ?? $plan->sort_order,
                'is_active' => $data['is_active'] ?? $plan->is_active,
                'is_enterprise' => $data['is_enterprise'] ?? $plan->is_enterprise,
            ]);

            if (isset($data['features']) && is_array($data['features'])) {
                $this->assertPlanFeaturesAllowed($data['features']);

                $draft = $plan->versions()
                    ->where('status', PlanVersion::STATUS_DRAFT)
                    ->orderByDesc('version')
                    ->first();

                if (! $draft instanceof PlanVersion) {
                    $nextVersion = ((int) $plan->versions()->max('version')) + 1;
                    $draft = PlanVersion::create([
                        'plan_id' => $plan->id,
                        'version' => $nextVersion,
                        'key' => $plan->key,
                        'name' => $plan->name,
                        'sort_order' => $plan->sort_order,
                        'monthly_price_minor' => $plan->monthly_price_minor ?? 0,
                        'currency' => $plan->currency,
                        'status' => PlanVersion::STATUS_DRAFT,
                    ]);
                }

                $draft->features()->delete();

                foreach (array_values($data['features']) as $index => $feature) {
                    PlanVersionFeature::create([
                        'plan_version_id' => $draft->id,
                        'entitlement_key' => $feature['entitlement_key'],
                        'value_type' => $feature['value_type'],
                        'value' => $feature['value'],
                        'sort_order' => $index * 10,
                    ]);
                }
            }

            $this->audit->record(
                $actor,
                'catalog',
                'plan.update',
                'plan',
                $plan->id,
                null,
                $reason,
                $before,
                $plan->only(['name', 'description', 'highlights', 'sort_order', 'is_active', 'is_enterprise']),
            );

            return $plan->fresh(['versions.features']);
        });
    }

    public function draftPlanVersion(
        Plan $plan,
        User $actor,
        string $reason,
        ?int $copyFromVersionId = null,
    ): PlanVersion {
        return DB::transaction(function () use ($plan, $actor, $reason, $copyFromVersionId): PlanVersion {
            $nextVersion = ((int) $plan->versions()->max('version')) + 1;

            $version = PlanVersion::create([
                'plan_id' => $plan->id,
                'version' => $nextVersion,
                'key' => $plan->key,
                'name' => $plan->name,
                'sort_order' => $plan->sort_order,
                'monthly_price_minor' => 0,
                'currency' => $plan->currency,
                'status' => PlanVersion::STATUS_DRAFT,
            ]);

            $sourceVersion = $copyFromVersionId !== null
                ? $plan->versions()->with('features')->find($copyFromVersionId)
                : $plan->versions()->with('features')->where('id', '!=', $version->id)->orderByDesc('version')->first();

            if ($sourceVersion !== null) {
                foreach ($sourceVersion->features as $feature) {
                    PlanVersionFeature::create([
                        'plan_version_id' => $version->id,
                        'entitlement_key' => $feature->entitlement_key,
                        'value_type' => $feature->value_type,
                        'value' => $feature->value,
                        'sort_order' => $feature->sort_order,
                    ]);
                }
            }

            $this->audit->record(
                $actor,
                'catalog',
                'plan_version.draft',
                'plan_version',
                $version->id,
                null,
                $reason,
                null,
                ['plan_id' => $plan->id, 'version' => $version->version],
            );

            return $version->fresh(['features']);
        });
    }

    /**
     * @param  array<int, array{entitlement_key: string, value_type: string, value: string}>  $features
     */
    public function syncPlanVersionFeatures(
        PlanVersion $version,
        array $features,
        User $actor,
        string $reason,
    ): PlanVersion {
        if ($version->status !== PlanVersion::STATUS_DRAFT) {
            throw new DomainException('Only draft plan versions can have their features modified.');
        }

        $this->assertPlanFeaturesAllowed($features);

        return DB::transaction(function () use ($version, $features, $actor, $reason): PlanVersion {
            $before = $version->features()
                ->orderBy('sort_order')
                ->get(['entitlement_key', 'value_type', 'value'])
                ->toArray();

            $version->features()->delete();

            foreach (array_values($features) as $index => $feature) {
                PlanVersionFeature::create([
                    'plan_version_id' => $version->id,
                    'entitlement_key' => $feature['entitlement_key'],
                    'value_type' => $feature['value_type'],
                    'value' => $feature['value'],
                    'sort_order' => $index * 10,
                ]);
            }

            $this->audit->record(
                $actor,
                'catalog',
                'plan_version.features.sync',
                'plan_version',
                $version->id,
                null,
                $reason,
                ['features' => $before],
                ['features' => $features],
            );

            return $version->fresh(['features']);
        });
    }

    /**
     * @param  array{key: string, name: string, module_id?: int|null, is_active?: bool}  $data
     * @param  array<int, array{entitlement_key: string, value: string}>  $features
     */
    public function createAddon(
        array $data,
        array $features,
        User $actor,
        string $reason,
    ): Addon {
        return DB::transaction(function () use ($data, $features, $actor, $reason): Addon {
            $addon = Addon::create([
                'key' => $data['key'],
                'name' => $data['name'],
                'module_id' => $data['module_id'] ?? null,
                'is_active' => $data['is_active'] ?? true,
            ]);

            foreach ($features as $feature) {
                AddonFeature::create([
                    'addon_id' => $addon->id,
                    'entitlement_key' => $feature['entitlement_key'],
                    'value' => $feature['value'],
                ]);
            }

            $this->audit->record(
                $actor,
                'catalog',
                'addon.create',
                'addon',
                $addon->id,
                null,
                $reason,
                null,
                [
                    'key' => $addon->key,
                    'name' => $addon->name,
                    'features_count' => count($features),
                ],
            );

            return $addon->fresh(['features']);
        });
    }

    public function publishVersion(
        PlanVersion $version,
        User $actor,
        string $reason,
        ?int $approvalRequestId = null,
    ): PlanVersion {
        $this->assertApprovedOrGlobalAdmin($approvalRequestId, $actor, 'Publishing a plan version');

        if ($version->status !== PlanVersion::STATUS_DRAFT) {
            throw new DomainException('Only draft plan versions can be published.');
        }

        $before = ['status' => $version->status];

        $version->update([
            'status' => PlanVersion::STATUS_PUBLISHED,
            'published_at' => Carbon::now(),
        ]);

        $this->audit->record(
            $actor,
            'catalog',
            'plan_version.publish',
            'plan_version',
            $version->id,
            null,
            $reason,
            $before,
            ['status' => $version->status, 'version' => $version->version],
            ['approval_request_id' => $approvalRequestId],
        );

        return $version->fresh();
    }

    /**
     * @param  array{amount_minor: int, currency: string, interval: string, effective_from: string, effective_until?: string|null, unit?: string|null, included_quantity?: int}  $data
     */
    public function setPlanPrice(
        PlanVersion $version,
        array $data,
        User $actor,
        string $reason,
        ?int $approvalRequestId = null,
    ): PlanPrice {
        $this->assertApprovedOrGlobalAdmin($approvalRequestId, $actor, 'Setting a plan price');

        if ($version->status !== PlanVersion::STATUS_PUBLISHED) {
            throw new DomainException('Prices can only be set on a published plan version.');
        }

        $price = PlanPrice::create([
            'plan_version_id' => $version->id,
            'amount_minor' => $data['amount_minor'],
            'currency' => $data['currency'],
            'interval' => $data['interval'],
            'unit' => $data['unit'] ?? null,
            'included_quantity' => $data['included_quantity'] ?? 0,
            'effective_from' => $data['effective_from'],
            'effective_until' => $data['effective_until'] ?? null,
            'status' => 'published',
            'approval_reference' => $approvalRequestId === null ? null : (string) $approvalRequestId,
            'created_by' => $actor->id,
        ]);

        $this->audit->record(
            $actor,
            'catalog',
            'plan_price.set',
            'plan_price',
            $price->id,
            null,
            $reason,
            null,
            [
                'plan_version_id' => $version->id,
                'amount_minor' => $price->amount_minor,
                'currency' => $price->currency,
                'interval' => $price->interval,
                'effective_from' => $data['effective_from'],
                'effective_until' => $data['effective_until'] ?? null,
            ],
            ['approval_request_id' => $approvalRequestId],
        );

        return $price;
    }

    /**
     * @param  array{amount_minor: int, currency: string, interval: string, effective_from: string, effective_until?: string|null, unit?: string|null, included_quantity?: int}  $data
     */
    public function setAddonPrice(
        Addon $addon,
        array $data,
        User $actor,
        string $reason,
        ?int $approvalRequestId = null,
    ): AddonPrice {
        $this->assertApprovedOrGlobalAdmin($approvalRequestId, $actor, 'Setting an add-on price');

        $price = AddonPrice::create([
            'addon_id' => $addon->id,
            'amount_minor' => $data['amount_minor'],
            'currency' => $data['currency'],
            'interval' => $data['interval'],
            'unit' => $data['unit'] ?? null,
            'included_quantity' => $data['included_quantity'] ?? 0,
            'effective_from' => $data['effective_from'],
            'effective_until' => $data['effective_until'] ?? null,
            'status' => 'published',
            'approval_reference' => $approvalRequestId === null ? null : (string) $approvalRequestId,
            'created_by' => $actor->id,
        ]);

        $this->audit->record(
            $actor,
            'catalog',
            'addon_price.set',
            'addon_price',
            $price->id,
            null,
            $reason,
            null,
            [
                'addon_id' => $addon->id,
                'amount_minor' => $price->amount_minor,
                'currency' => $price->currency,
                'interval' => $price->interval,
                'effective_from' => $data['effective_from'],
                'effective_until' => $data['effective_until'] ?? null,
            ],
            ['approval_request_id' => $approvalRequestId],
        );

        return $price;
    }

    /**
     * Toggle whether a feature can be sold as a paid module. Mandatory
     * features stay outside pricing: they can never be made priceable.
     */
    public function setFeaturePriceability(
        Feature $feature,
        bool $isPriceable,
        User $actor,
        string $reason,
    ): Feature {
        if ($isPriceable && ($feature->monetization_policy === Feature::POLICY_MANDATORY || $feature->is_required)) {
            throw new DomainException('Mandatory features are exempt from pricing and cannot be made priceable.');
        }

        $before = ['is_priceable' => $feature->is_priceable];

        $feature->update(['is_priceable' => $isPriceable]);

        $this->audit->record(
            $actor,
            'catalog',
            'feature.priceability',
            'feature',
            $feature->id,
            null,
            $reason,
            $before,
            ['is_priceable' => $feature->is_priceable],
        );

        return $feature->fresh();
    }

    /**
     * Roll out a published plan version's entitlements/limits to all active
     * subscribers on that plan without altering their pinned plan_price_id.
     */
    public function rolloutVersionToSubscribers(
        PlanVersion $version,
        User $actor,
        string $reason,
    ): int {
        if ($version->status !== PlanVersion::STATUS_PUBLISHED) {
            throw new DomainException('Only published plan versions can be rolled out to subscribers.');
        }

        $updated = Subscription::query()
            ->where('plan_id', $version->plan_id)
            ->whereIn('status', Subscription::FULL_ACCESS_STATUSES)
            ->update(['plan_version_id' => $version->id]);

        app(EntitlementService::class)->flush();

        $this->audit->record(
            $actor,
            'catalog',
            'plan_version.rollout',
            'plan_version',
            $version->id,
            null,
            $reason,
            null,
            ['plan_id' => $version->plan_id, 'version' => $version->version, 'subscribers_updated' => $updated],
        );

        return $updated;
    }

    /**
     * Retire a plan so new signups cannot choose it, while leaving existing
     * grandfathered subscribers untouched.
     */
    public function retirePlan(Plan $plan, User $actor, string $reason): Plan
    {
        $before = ['is_active' => $plan->is_active];
        $plan->update(['is_active' => false]);

        $this->audit->record(
            $actor,
            'catalog',
            'plan.retire',
            'plan',
            $plan->id,
            null,
            $reason,
            $before,
            ['is_active' => false],
        );

        return $plan->fresh();
    }

    /**
     * Explicitly migrate grandfathered subscribers from an old PlanPrice to a
     * new PlanPrice (e.g. after advance notice and consent).
     */
    public function migrateSubscribersToPrice(
        PlanPrice $fromPrice,
        PlanPrice $toPrice,
        User $actor,
        string $reason,
        ?int $approvalRequestId = null,
    ): int {
        $this->assertApprovedOrGlobalAdmin($approvalRequestId, $actor, 'Migrating subscribers to a new price');

        if ($toPrice->status !== 'published') {
            throw new DomainException('Target price must be published.');
        }

        $updated = Subscription::query()
            ->where('plan_price_id', $fromPrice->id)
            ->whereNotIn('status', [Subscription::STATUS_CANCELLED])
            ->update([
                'plan_price_id' => $toPrice->id,
                'plan_version_id' => $toPrice->plan_version_id,
            ]);

        $this->audit->record(
            $actor,
            'catalog',
            'plan_price.migrate_subscribers',
            'plan_price',
            $toPrice->id,
            null,
            $reason,
            ['from_price_id' => $fromPrice->id],
            ['to_price_id' => $toPrice->id, 'subscribers_updated' => $updated],
            ['approval_request_id' => $approvalRequestId],
        );

        return $updated;
    }

    /**
     * Plans carry the core modules and numeric limits only. Add-on features
     * are sold through add-ons, so including one in a plan is rejected.
     *
     * @param  array<int, array{entitlement_key: string, value_type?: string, value?: string}>  $features
     */
    private function assertPlanFeaturesAllowed(array $features): void
    {
        $keys = array_values(array_filter(array_column($features, 'entitlement_key')));

        if ($keys === []) {
            return;
        }

        $blocked = Feature::query()
            ->whereIn('key', $keys)
            ->where('feature_type', '!=', Feature::TYPE_LIMIT)
            ->where('monetization_policy', '!=', Feature::POLICY_INCLUDED)
            ->pluck('key')
            ->all();

        if ($blocked !== []) {
            throw new DomainException('Add-ons cannot be included in a plan: '.implode(', ', $blocked).'.');
        }
    }

    private function assertApprovedOrGlobalAdmin(?int $approvalRequestId, User $actor, string $action): void
    {
        if ($actor->is_global_admin === true && $approvalRequestId === null) {
            return;
        }

        if ($approvalRequestId === null) {
            throw new DomainException($action.' requires an approved second approver.');
        }

        $approval = $this->approvals->findOrFail($approvalRequestId);

        if ($approval->status !== ApprovalRequest::STATUS_APPROVED) {
            throw new DomainException($action.' requires an approved second approver.');
        }
    }
}
