<?php

namespace App\Http\Controllers;

use App\Models\Addon;
use App\Models\AddonFeature;
use App\Models\AddonPrice;
use App\Models\ApprovalRequest;
use App\Models\Feature;
use App\Models\Module;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\PlanVersion;
use App\Models\PlanVersionFeature;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Platform\ApprovalService;
use App\Services\Platform\CatalogService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Platform catalog surface: the sellable modules, features, plans and
 * add-ons with their effective-dated prices. Catalog changes are
 * permission-gated, require a reason, MFA step-up and an approved second
 * approver for publishing or repricing, and are written to the immutable
 * audit trail.
 */
class PlatformCatalogController extends Controller
{
    public function __construct(
        private readonly CatalogService $catalog,
        private readonly ApprovalService $approvalService,
    ) {}

    public function index(Request $request): Response
    {
        $this->ensureCatalogViewer($request);

        $versionCounts = Subscription::query()
            ->whereNotNull('plan_version_id')
            ->whereNotIn('status', [Subscription::STATUS_CANCELLED])
            ->selectRaw('plan_version_id, COUNT(*) as aggregate')
            ->groupBy('plan_version_id')
            ->pluck('aggregate', 'plan_version_id');

        $priceCounts = Subscription::query()
            ->whereNotNull('plan_price_id')
            ->whereNotIn('status', [Subscription::STATUS_CANCELLED])
            ->selectRaw('plan_price_id, COUNT(*) as aggregate')
            ->groupBy('plan_price_id')
            ->pluck('aggregate', 'plan_price_id');

        return Inertia::render('platform/Catalog', [
            'modules' => Module::query()
                ->with(['features' => fn ($query) => $query->orderBy('key')])
                ->orderBy('sort_order')
                ->orderBy('key')
                ->get()
                ->map(fn (Module $module): array => [
                    'id' => $module->id,
                    'key' => $module->key,
                    'name' => $module->name,
                    'billing_kind' => $module->billing_kind,
                    'is_active' => $module->is_active,
                    'features' => $module->features
                        ->map(fn (Feature $feature): array => [
                            'id' => $feature->id,
                            'key' => $feature->key,
                            'name' => $feature->name,
                            'description' => $feature->description,
                            'feature_type' => $feature->feature_type,
                            'monetization_policy' => $feature->monetization_policy,
                            'is_required' => $feature->is_required,
                            'is_priceable' => $feature->is_priceable,
                            'is_active' => $feature->is_active,
                            'unit' => $feature->unit,
                        ])
                        ->values()
                        ->all(),
                ])
                ->values()
                ->all(),
            'plans' => Plan::query()
                ->with(['versions.prices', 'versions.features'])
                ->orderBy('sort_order')
                ->orderBy('key')
                ->get()
                ->map(fn (Plan $plan): array => [
                    'id' => $plan->id,
                    'key' => $plan->key,
                    'name' => $plan->name,
                    'description' => $plan->description,
                    'highlights' => $plan->highlights ?? [],
                    'currency' => $plan->currency,
                    'sort_order' => $plan->sort_order,
                    'is_active' => $plan->is_active,
                    'is_enterprise' => $plan->is_enterprise,
                    'versions' => $plan->versions
                        ->sortByDesc('version')
                        ->map(fn (PlanVersion $version): array => [
                            'id' => $version->id,
                            'version' => $version->version,
                            'status' => $version->status,
                            'published_at' => $version->published_at?->toIso8601String(),
                            'subscribers_count' => (int) ($versionCounts[$version->id] ?? 0),
                            'features' => $version->features
                                ->map(fn (PlanVersionFeature $feature): array => [
                                    'entitlement_key' => $feature->entitlement_key,
                                    'value_type' => $feature->value_type,
                                    'value' => $feature->value,
                                ])
                                ->values()
                                ->all(),
                            'prices' => $version->prices
                                ->sortByDesc('effective_from')
                                ->map(fn (PlanPrice $price): array => [
                                    'id' => $price->id,
                                    'amount_minor' => $price->amount_minor,
                                    'currency' => $price->currency,
                                    'interval' => $price->interval,
                                    'effective_from' => $price->effective_from,
                                    'effective_until' => $price->effective_until,
                                    'status' => $price->status,
                                    'subscribers_count' => (int) ($priceCounts[$price->id] ?? 0),
                                ])
                                ->values()
                                ->all(),
                        ])
                        ->values()
                        ->all(),
                ])
                ->values()
                ->all(),
            'addons' => Addon::query()
                ->with(['module:id,key,name', 'features', 'prices'])
                ->orderBy('key')
                ->get()
                ->map(fn (Addon $addon): array => [
                    'id' => $addon->id,
                    'key' => $addon->key,
                    'name' => $addon->name,
                    'module' => $addon->module?->key,
                    'is_active' => $addon->is_active,
                    'features' => $addon->features
                        ->map(fn (AddonFeature $feature): array => [
                            'entitlement_key' => $feature->entitlement_key,
                            'value' => $feature->value,
                        ])
                        ->values()
                        ->all(),
                    'prices' => $addon->prices
                        ->sortByDesc('effective_from')
                        ->map(fn (AddonPrice $price): array => [
                            'id' => $price->id,
                            'amount_minor' => $price->amount_minor,
                            'currency' => $price->currency,
                            'interval' => $price->interval,
                            'effective_from' => $price->effective_from,
                            'effective_until' => $price->effective_until,
                            'status' => $price->status,
                        ])
                        ->values()
                        ->all(),
                ])
                ->values()
                ->all(),
            'approvals' => ApprovalRequest::query()
                ->where('status', ApprovalRequest::STATUS_APPROVED)
                ->orderByDesc('id')
                ->limit(50)
                ->get(['id', 'action', 'created_at'])
                ->map(fn (ApprovalRequest $approval): array => [
                    'id' => $approval->id,
                    'action' => $approval->action,
                    'created_at' => $approval->created_at?->toIso8601String(),
                ])
                ->values()
                ->all(),
            'pendingApprovals' => ApprovalRequest::query()
                ->with('requestedBy:id,email,name')
                ->where('status', ApprovalRequest::STATUS_PENDING)
                ->orderByDesc('id')
                ->limit(50)
                ->get(['id', 'action', 'payload', 'requested_by', 'created_at'])
                ->map(fn (ApprovalRequest $approval): array => [
                    'id' => $approval->id,
                    'action' => $approval->action,
                    'payload' => $approval->payload,
                    'requested_by' => $approval->requested_by,
                    'requester_email' => $approval->requestedBy?->email,
                    'created_at' => $approval->created_at?->toIso8601String(),
                ])
                ->values()
                ->all(),
            'isGlobalAdmin' => (bool) $request->user()?->is_global_admin,
            'annualDiscountPercent' => round(config()->integer('billing.annual_discount_basis_points', 1500) / 100),
        ]);
    }

    public function storePlan(Request $request): RedirectResponse
    {
        $this->ensureCatalogManager($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'key' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9][a-z0-9_-]*$/', Rule::unique('plans', 'key')],
            'currency' => ['required', 'string', 'size:3'],
            'is_active' => ['sometimes', 'boolean'],
            'features' => ['sometimes', 'array'],
            'features.*.entitlement_key' => ['required', 'string', 'max:120'],
            'features.*.value_type' => ['required', 'string', Rule::in(['boolean', 'integer', 'string'])],
            'features.*.value' => ['required', 'string', 'max:120'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        try {
            $this->catalog->createPlan(
                [
                    'name' => (string) $validated['name'],
                    'key' => (string) $validated['key'],
                    'currency' => strtoupper((string) $validated['currency']),
                    'is_active' => (bool) ($validated['is_active'] ?? true),
                    'features' => $validated['features'] ?? [],
                ],
                $this->actor($request),
                (string) $validated['reason'],
            );
        } catch (DomainException $exception) {
            return back()->withErrors(['catalog' => $exception->getMessage()]);
        }

        return back()->with('success', 'Plan created with initial v1 draft.');
    }

    public function updatePlan(Request $request, Plan $plan): RedirectResponse
    {
        $this->ensureCatalogManager($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'highlights' => ['nullable', 'array'],
            'highlights.*' => ['string', 'max:200'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:10000'],
            'is_active' => ['sometimes', 'boolean'],
            'is_enterprise' => ['sometimes', 'boolean'],
            'features' => ['sometimes', 'array'],
            'features.*.entitlement_key' => ['required', 'string', 'max:120'],
            'features.*.value_type' => ['required', 'string', Rule::in(['boolean', 'integer', 'string'])],
            'features.*.value' => ['required', 'string', 'max:120'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        try {
            $highlights = isset($validated['highlights'])
                ? array_values(array_filter(array_map('trim', $validated['highlights']), fn (string $line): bool => $line !== ''))
                : null;

            $this->catalog->updatePlan(
                $plan,
                [
                    'name' => (string) $validated['name'],
                    'description' => $validated['description'] ?? null,
                    'highlights' => $highlights,
                    'sort_order' => isset($validated['sort_order']) ? (int) $validated['sort_order'] : $plan->sort_order,
                    'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : $plan->is_active,
                    'is_enterprise' => array_key_exists('is_enterprise', $validated) ? (bool) $validated['is_enterprise'] : $plan->is_enterprise,
                    'features' => $validated['features'] ?? null,
                ],
                $this->actor($request),
                (string) $validated['reason'],
            );
        } catch (DomainException $exception) {
            return back()->withErrors(['catalog' => $exception->getMessage()]);
        }

        return back()->with('success', 'Plan details updated.');
    }

    public function storePlanVersion(Request $request, Plan $plan): RedirectResponse
    {
        $this->ensureCatalogManager($request);

        $validated = $request->validate([
            'copy_from_version_id' => ['nullable', 'integer', 'exists:plan_versions,id'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        try {
            $this->catalog->draftPlanVersion(
                $plan,
                $this->actor($request),
                (string) $validated['reason'],
                isset($validated['copy_from_version_id']) ? (int) $validated['copy_from_version_id'] : null,
            );
        } catch (DomainException $exception) {
            return back()->withErrors(['catalog' => $exception->getMessage()]);
        }

        return back()->with('success', 'Draft plan version created.');
    }

    public function syncVersionFeatures(Request $request, PlanVersion $planVersion): RedirectResponse
    {
        $this->ensureCatalogManager($request);

        $validated = $request->validate([
            'features' => ['present', 'array'],
            'features.*.entitlement_key' => ['required', 'string', 'max:120'],
            'features.*.value_type' => ['required', 'string', Rule::in(['boolean', 'integer', 'string'])],
            'features.*.value' => ['required', 'string', 'max:120'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        try {
            $this->catalog->syncPlanVersionFeatures(
                $planVersion,
                $validated['features'],
                $this->actor($request),
                (string) $validated['reason'],
            );
        } catch (DomainException $exception) {
            return back()->withErrors(['catalog' => $exception->getMessage()]);
        }

        return back()->with('success', 'Plan version features updated.');
    }

    public function storeAddon(Request $request): RedirectResponse
    {
        $this->ensureCatalogManager($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'key' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9][a-z0-9_-]*$/', Rule::unique('addons', 'key')],
            'module_id' => ['nullable', 'integer', 'exists:modules,id'],
            'features' => ['sometimes', 'array'],
            'features.*.entitlement_key' => ['required', 'string', 'max:120'],
            'features.*.value' => ['required', 'string', 'max:120'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        try {
            $this->catalog->createAddon(
                [
                    'name' => (string) $validated['name'],
                    'key' => (string) $validated['key'],
                    'module_id' => isset($validated['module_id']) ? (int) $validated['module_id'] : null,
                ],
                $validated['features'] ?? [],
                $this->actor($request),
                (string) $validated['reason'],
            );
        } catch (DomainException $exception) {
            return back()->withErrors(['catalog' => $exception->getMessage()]);
        }

        return back()->with('success', 'Add-on created.');
    }

    public function requestApproval(Request $request): RedirectResponse
    {
        $this->ensureCatalogManager($request);

        $validated = $request->validate([
            'action' => ['required', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $this->approvalService->create(
            (string) $validated['action'],
            ['note' => $validated['note'] ?? null],
            $this->actor($request),
            null,
            Carbon::now()->addDays(7),
        );

        return back()->with('success', 'Approval request submitted for second approver.');
    }

    public function approveApproval(Request $request, ApprovalRequest $approval): RedirectResponse
    {
        $this->ensureCatalogManager($request);

        $validated = $request->validate([
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $this->approvalService->approve(
                $approval,
                $this->actor($request),
                $validated['note'] ?? null,
            );
        } catch (DomainException $exception) {
            return back()->withErrors(['catalog' => $exception->getMessage()]);
        }

        return back()->with('success', 'Approval request approved.');
    }

    public function rejectApproval(Request $request, ApprovalRequest $approval): RedirectResponse
    {
        $this->ensureCatalogManager($request);

        $validated = $request->validate([
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $this->approvalService->reject(
                $approval,
                $this->actor($request),
                $validated['note'] ?? null,
            );
        } catch (DomainException $exception) {
            return back()->withErrors(['catalog' => $exception->getMessage()]);
        }

        return back()->with('success', 'Approval request rejected.');
    }

    public function publishVersion(Request $request, PlanVersion $planVersion): RedirectResponse
    {
        $this->ensureCatalogManager($request);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
            'approval_request_id' => [Rule::requiredIf(! $request->user()?->is_global_admin), 'nullable', 'integer', 'exists:approval_requests,id'],
        ]);

        try {
            $this->catalog->publishVersion(
                $planVersion,
                $this->actor($request),
                (string) $validated['reason'],
                isset($validated['approval_request_id']) ? (int) $validated['approval_request_id'] : null,
            );
        } catch (DomainException $exception) {
            return back()->withErrors(['catalog' => $exception->getMessage()]);
        }

        return back()->with('success', 'Plan version published.');
    }

    public function rolloutVersion(Request $request, PlanVersion $planVersion): RedirectResponse
    {
        $this->ensureCatalogManager($request);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        try {
            $count = $this->catalog->rolloutVersionToSubscribers(
                $planVersion,
                $this->actor($request),
                (string) $validated['reason'],
            );
        } catch (DomainException $exception) {
            return back()->withErrors(['catalog' => $exception->getMessage()]);
        }

        return back()->with('success', "Rolled out version entitlements to {$count} active subscriber(s).");
    }

    public function retirePlan(Request $request, Plan $plan): RedirectResponse
    {
        $this->ensureCatalogManager($request);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $this->catalog->retirePlan($plan, $this->actor($request), (string) $validated['reason']);

        return back()->with('success', 'Plan retired for new signups; existing subscribers remain grandfathered.');
    }

    public function migratePlanPrice(Request $request, PlanPrice $planPrice): RedirectResponse
    {
        $this->ensureCatalogManager($request);

        $validated = $request->validate([
            'target_price_id' => ['required', 'integer', 'exists:plan_prices,id', 'different:planPrice'],
            'reason' => ['required', 'string', 'max:255'],
            'approval_request_id' => [Rule::requiredIf(! $request->user()?->is_global_admin), 'nullable', 'integer', 'exists:approval_requests,id'],
        ]);

        $targetPrice = PlanPrice::query()->findOrFail((int) $validated['target_price_id']);

        try {
            $count = $this->catalog->migrateSubscribersToPrice(
                $planPrice,
                $targetPrice,
                $this->actor($request),
                (string) $validated['reason'],
                isset($validated['approval_request_id']) ? (int) $validated['approval_request_id'] : null,
            );
        } catch (DomainException $exception) {
            return back()->withErrors(['catalog' => $exception->getMessage()]);
        }

        return back()->with('success', "Migrated {$count} subscriber(s) to the target price.");
    }

    public function storePlanPrice(Request $request, PlanVersion $planVersion): RedirectResponse
    {
        $this->ensureCatalogManager($request);

        $validated = $request->validate([
            'amount_minor' => ['required', 'integer', 'min:0'],
            'currency' => ['required', 'string', 'size:3'],
            'interval' => ['required', Rule::in(['monthly', 'annual'])],
            'effective_from' => ['required', 'date'],
            'effective_until' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'unit' => ['nullable', 'string', 'max:20'],
            'included_quantity' => ['nullable', 'integer', 'min:0'],
            'reason' => ['required', 'string', 'max:255'],
            'approval_request_id' => [Rule::requiredIf(! $request->user()?->is_global_admin), 'nullable', 'integer', 'exists:approval_requests,id'],
        ]);

        try {
            $this->catalog->setPlanPrice(
                $planVersion,
                [
                    'amount_minor' => (int) $validated['amount_minor'],
                    'currency' => (string) $validated['currency'],
                    'interval' => (string) $validated['interval'],
                    'effective_from' => (string) $validated['effective_from'],
                    'effective_until' => $validated['effective_until'] ?? null,
                    'unit' => $validated['unit'] ?? null,
                    'included_quantity' => (int) ($validated['included_quantity'] ?? 0),
                ],
                $this->actor($request),
                (string) $validated['reason'],
                isset($validated['approval_request_id']) ? (int) $validated['approval_request_id'] : null,
            );
        } catch (DomainException $exception) {
            return back()->withErrors(['catalog' => $exception->getMessage()]);
        }

        return back()->with('success', 'Plan price set.');
    }

    public function storeAddonPrice(Request $request, Addon $addon): RedirectResponse
    {
        $this->ensureCatalogManager($request);

        $validated = $request->validate([
            'amount_minor' => ['required', 'integer', 'min:0'],
            'currency' => ['required', 'string', 'size:3'],
            'interval' => ['required', Rule::in(['monthly', 'annual'])],
            'effective_from' => ['required', 'date'],
            'effective_until' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'unit' => ['nullable', 'string', 'max:20'],
            'included_quantity' => ['nullable', 'integer', 'min:0'],
            'reason' => ['required', 'string', 'max:255'],
            'approval_request_id' => [Rule::requiredIf(! $request->user()?->is_global_admin), 'nullable', 'integer', 'exists:approval_requests,id'],
        ]);

        try {
            $this->catalog->setAddonPrice(
                $addon,
                [
                    'amount_minor' => (int) $validated['amount_minor'],
                    'currency' => (string) $validated['currency'],
                    'interval' => (string) $validated['interval'],
                    'effective_from' => (string) $validated['effective_from'],
                    'effective_until' => $validated['effective_until'] ?? null,
                    'unit' => $validated['unit'] ?? null,
                    'included_quantity' => (int) ($validated['included_quantity'] ?? 0),
                ],
                $this->actor($request),
                (string) $validated['reason'],
                isset($validated['approval_request_id']) ? (int) $validated['approval_request_id'] : null,
            );
        } catch (DomainException $exception) {
            return back()->withErrors(['catalog' => $exception->getMessage()]);
        }

        return back()->with('success', 'Add-on price set.');
    }

    public function updateFeaturePriceability(Request $request, Feature $feature): RedirectResponse
    {
        $this->ensureCatalogManager($request);

        $validated = $request->validate([
            'is_priceable' => ['required', 'boolean'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        try {
            $this->catalog->setFeaturePriceability(
                $feature,
                (bool) $validated['is_priceable'],
                $this->actor($request),
                (string) $validated['reason'],
            );
        } catch (DomainException $exception) {
            return back()->withErrors(['catalog' => $exception->getMessage()]);
        }

        return back()->with('success', 'Feature pricing updated.');
    }

    private function actor(Request $request): User
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        return $user;
    }

    private function ensureCatalogViewer(Request $request): void
    {
        abort_unless($request->user()?->can('platform.catalog.view') === true, 403);
    }

    private function ensureCatalogManager(Request $request): void
    {
        abort_unless($request->user()?->can('platform.catalog.manage') === true, 403);
    }
}
