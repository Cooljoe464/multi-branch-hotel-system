<?php

namespace App\Http\Controllers;

use App\Models\Addon;
use App\Models\ApprovalRequest;
use App\Models\BillingInvoice;
use App\Models\BillingPaymentClaim;
use App\Models\Branch;
use App\Models\OnboardingApplication;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\TenantEntitlementOverride;
use App\Notifications\OnboardingRejected;
use App\Services\AddonSubscriptionService;
use App\Services\BillingService;
use App\Services\OnboardingProvisioningService;
use App\Services\Platform\ApprovalService;
use App\Services\Platform\PlatformAuditLogger;
use App\Services\SubscriptionService;
use App\Support\TenantDatabaseContext;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Platform-owner screen for the commercial control plane: who is on which
 * plan, overrides, and manual payment reconciliation. Restricted to platform
 * owners (the is_global_admin flag), never a tenant's own admins.
 */
class PlatformSubscriptionController extends Controller
{
    public function __construct(private readonly PlatformAuditLogger $audit) {}

    public function index(Request $request): Response
    {
        $this->ensurePlatformOwner($request);

        return Inertia::render('platform/Subscriptions', [
            'tenants' => Tenant::query()
                ->with([
                    'branches' => fn ($query) => $query->orderByDesc('is_primary')->orderBy('id'),
                    'branches.subscription.plan:id,key,name',
                    'branches.subscription.planVersion:id,version',
                    'branches.subscription.planPrice:id,amount_minor,currency,interval',
                    'branches.subscription.scheduledPlan:id,key,name',
                    'branches.subscription.items' => fn ($query) => $query->orderBy('id'),
                ])
                ->orderBy('name')
                ->orderBy('id')
                ->get()
                ->map(function (Tenant $tenant): array {
                    $subscriptions = $tenant->branches
                        ->map(fn (Branch $branch): ?Subscription => $branch->subscription)
                        ->filter();

                    return [
                        'id' => $tenant->id,
                        'name' => $tenant->name,
                        'billing_email' => $tenant->billing_email,
                        'branches_count' => $tenant->branches->count(),
                        'branches' => $tenant->branches->map(fn (Branch $branch): array => [
                            'id' => $branch->id,
                            'name' => $branch->name,
                            'city' => $branch->city,
                            'is_active' => $branch->is_active,
                            'subscription' => $branch->subscription === null ? null : [
                                'id' => $branch->subscription->id,
                                'status' => $branch->subscription->status,
                                'plan_key' => $branch->subscription->plan->key,
                                'plan_name' => $branch->subscription->plan->name,
                                'billing_cycle' => $branch->subscription->billing_cycle,
                            ],
                        ])->values()->all(),
                        'subscription' => $this->aggregateSubscription($subscriptions),
                    ];
                }),
            'plans' => Plan::query()->where('is_active', true)->orderBy('sort_order')->get(['id', 'key', 'name']),
            'openInvoices' => BillingInvoice::query()
                ->where('status', BillingInvoice::STATUS_ISSUED)
                ->orderBy('due_at')
                ->orderBy('id')
                ->get(['id', 'tenant_id', 'number', 'currency', 'total_minor', 'due_at']),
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
            'isGlobalAdmin' => (bool) $request->user()?->is_global_admin,
            'paymentClaims' => BillingPaymentClaim::query()
                ->with(['invoice:id,number,currency,total_minor', 'branch:id,name'])
                ->where('status', BillingPaymentClaim::STATUS_PENDING)
                ->orderBy('id')
                ->get()
                ->map(fn (BillingPaymentClaim $claim): array => [
                    'id' => $claim->id,
                    'invoice_id' => $claim->billing_invoice_id,
                    'invoice_number' => $claim->invoice?->number,
                    'branch' => $claim->branch?->name,
                    'reference' => $claim->reference,
                    'amount_minor' => $claim->amount_minor,
                    'currency' => $claim->currency,
                    'invoice_total_minor' => $claim->invoice?->total_minor,
                    'paid_on' => $claim->paid_on?->toDateString(),
                    'note' => $claim->note,
                    'submitted_at' => $claim->created_at?->toIso8601String(),
                ])
                ->values()
                ->all(),
        ]);
    }

    public function onboardingApplications(Request $request): Response
    {
        $this->ensureBillingManager($request);

        $applications = OnboardingApplication::query()
            ->with(['approvalRequest.decisions'])
            ->where('status', OnboardingApplication::STATUS_SUBMITTED)
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->get();

        return Inertia::render('platform/OnboardingApplications', [
            'applications' => $applications
                ->map(fn (OnboardingApplication $application): array => $this->onboardingApplicationPayload($application))
                ->values()
                ->all(),
            'isGlobalAdmin' => (bool) $request->user()?->is_global_admin,
        ]);
    }

    /**
     * A hotel-level summary of its branches' subscriptions.
     *
     * @param  Collection<int, Subscription>  $subscriptions
     * @return array<string, mixed>|null
     */
    private function aggregateSubscription($subscriptions): ?array
    {
        if ($subscriptions->isEmpty()) {
            return null;
        }

        if ($subscriptions->count() === 1) {
            $subscription = $subscriptions->first();

            return [
                'id' => $subscription->id,
                'status' => $subscription->status,
                'plan_key' => $subscription->plan->key,
                'plan_name' => $subscription->plan->name,
                'plan_version' => $subscription->planVersion?->version,
                'plan_price' => $subscription->planPrice === null ? null : [
                    'id' => $subscription->planPrice->id,
                    'amount_minor' => $subscription->planPrice->amount_minor,
                    'currency' => $subscription->planPrice->currency,
                    'interval' => $subscription->planPrice->interval,
                ],
                'current_period_ends_at' => $subscription->current_period_ends_at?->toDateString(),
                'scheduled_plan_key' => $subscription->scheduledPlan?->key,
                'scheduled_plan_name' => $subscription->scheduledPlan?->name,
                'scheduled_change_at' => $subscription->scheduled_change_at?->toDateString(),
                'plan_count' => 1,
            ];
        }

        return [
            'id' => null,
            'status' => $subscriptions->contains(fn ($subscription) => $subscription->status === 'restricted')
                ? 'restricted'
                : 'active',
            'plan_key' => 'multiple',
            'plan_name' => $subscriptions->count().' branch plans',
            'plan_version' => null,
            'plan_price' => null,
            'current_period_ends_at' => null,
            'scheduled_plan_key' => null,
            'scheduled_plan_name' => null,
            'scheduled_change_at' => null,
            'plan_count' => $subscriptions->count(),
        ];
    }

    public function assignPlan(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->ensureBillingManager($request);

        $request->validate([
            'plan_id' => ['required', 'integer', Rule::exists('plans', 'id')->where('is_active', true)],
            'mode' => ['sometimes', 'string', Rule::in(['immediate', 'end_of_cycle'])],
            'reason' => ['required', 'string', 'max:255'],
            'approval_request_id' => [Rule::requiredIf(! $request->user()?->is_global_admin), 'nullable', 'integer', 'exists:approval_requests,id'],
        ]);

        if (($error = $this->approvalError($request)) !== null) {
            return back()->withErrors(['approval' => $error]);
        }

        $planId = $request->integer('plan_id');
        $mode = $request->string('mode', 'immediate')->value();
        $reason = $request->string('reason')->value();

        app(SubscriptionService::class)->assignPlan(
            $tenant,
            $planId,
            $request->user()?->id,
            $reason,
            $mode,
        );

        $this->audit->record(
            $request->user(),
            'subscriptions',
            $mode === 'end_of_cycle' ? 'plan.schedule' : 'plan.assign',
            'tenant',
            $tenant->id,
            $tenant->id,
            $reason,
            null,
            ['plan_id' => $planId, 'mode' => $mode],
            ['approval_request_id' => $request->filled('approval_request_id') ? $request->integer('approval_request_id') : null],
        );

        return back()->with('success', $mode === 'end_of_cycle' ? 'Plan change scheduled for end of billing cycle.' : 'Plan updated.');
    }

    public function cancelScheduledPlan(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->ensureBillingManager($request);

        $subscription = $tenant->currentSubscription();

        if ($subscription !== null && $subscription->scheduled_plan_id !== null) {
            app(SubscriptionService::class)->cancelScheduledPlanChange($subscription);

            $this->audit->record(
                $request->user(),
                'subscriptions',
                'plan.schedule.cancel',
                'tenant',
                $tenant->id,
                $tenant->id,
                'Cancelled scheduled end-of-cycle plan change',
            );
        }

        return back()->with('success', 'Scheduled plan change cancelled.');
    }

    /**
     * Assign a plan to one branch of a hotel. Mirrors the tenant-level route
     * so the hotel detail screen can manage each property separately.
     */
    public function assignBranchPlan(Request $request, Branch $branch): RedirectResponse
    {
        $this->ensureBillingManager($request);

        $request->validate([
            'plan_id' => ['required', 'integer', Rule::exists('plans', 'id')->where('is_active', true)],
            'mode' => ['sometimes', 'string', Rule::in(['immediate', 'end_of_cycle'])],
            'reason' => ['required', 'string', 'max:255'],
            'approval_request_id' => [Rule::requiredIf(! $request->user()?->is_global_admin), 'nullable', 'integer', 'exists:approval_requests,id'],
        ]);

        if (($error = $this->approvalError($request)) !== null) {
            return back()->withErrors(['approval' => $error]);
        }

        $planId = $request->integer('plan_id');
        $mode = $request->string('mode', 'immediate')->value();
        $reason = $request->string('reason')->value();

        app(SubscriptionService::class)->assignPlanToBranch($branch, $planId, $request->user()?->id, $reason, $mode);

        $this->audit->record(
            $request->user(),
            'subscriptions',
            $mode === 'end_of_cycle' ? 'branch.plan.schedule' : 'branch.plan.assign',
            'branch',
            $branch->id,
            $branch->tenant_id,
            $reason,
            null,
            ['plan_id' => $planId, 'mode' => $mode],
            ['approval_request_id' => $request->filled('approval_request_id') ? $request->integer('approval_request_id') : null],
        );

        return back()->with('success', $mode === 'end_of_cycle' ? 'Branch plan change scheduled.' : 'Branch plan updated.');
    }

    public function cancelBranchScheduledPlan(Request $request, Branch $branch): RedirectResponse
    {
        $this->ensureBillingManager($request);

        $subscription = $branch->subscription;

        if ($subscription !== null && $subscription->scheduled_plan_id !== null) {
            app(SubscriptionService::class)->cancelScheduledPlanChange($subscription);

            $this->audit->record(
                $request->user(),
                'subscriptions',
                'branch.plan.schedule.cancel',
                'branch',
                $branch->id,
                $branch->tenant_id,
                'Cancelled scheduled end-of-cycle plan change',
            );
        }

        return back()->with('success', 'Scheduled branch plan change cancelled.');
    }

    public function attachAddon(Request $request, Branch $branch): RedirectResponse
    {
        $this->ensureBillingManager($request);

        $request->validate([
            'addon_id' => ['required', 'integer', Rule::exists('addons', 'id')->where('is_active', true)],
            'reason' => ['required', 'string', 'max:255'],
            'approval_request_id' => [Rule::requiredIf(! $request->user()?->is_global_admin), 'nullable', 'integer', 'exists:approval_requests,id'],
        ]);

        if (($error = $this->approvalError($request)) !== null) {
            return back()->withErrors(['approval' => $error]);
        }

        $addon = Addon::query()->findOrFail($request->integer('addon_id'));

        try {
            app(AddonSubscriptionService::class)->attach($branch, $addon, $request->user()?->id, $request->string('reason')->value());
        } catch (DomainException $exception) {
            return back()->withErrors(['addon' => $exception->getMessage()]);
        }

        $this->audit->record(
            $request->user(),
            'subscriptions',
            'addon.attach',
            'branch',
            $branch->id,
            $branch->tenant_id,
            $request->string('reason')->value(),
            null,
            ['addon_id' => $addon->id],
            ['approval_request_id' => $request->filled('approval_request_id') ? $request->integer('approval_request_id') : null],
        );

        return back()->with('success', $addon->name.' add-on enabled for this branch.');
    }

    public function detachAddon(Request $request, Branch $branch, Addon $addon): RedirectResponse
    {
        $this->ensureBillingManager($request);

        app(AddonSubscriptionService::class)->detach($branch, $addon);

        $this->audit->record(
            $request->user(),
            'subscriptions',
            'addon.detach',
            'branch',
            $branch->id,
            $branch->tenant_id,
            'Add-on removed for branch',
            null,
            ['addon_id' => $addon->id],
        );

        return back()->with('success', $addon->name.' add-on removed from this branch.');
    }

    public function storeOverride(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->ensureEntitlementManager($request);

        $request->validate([
            'entitlement_key' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9_.]+$/'],
            'value_type' => ['required', Rule::in(['boolean', 'integer_limit'])],
            'value' => ['required', 'string', 'max:20'],
            'reason' => ['required', 'string', 'max:255'],
            'expires_at' => ['required', 'date', 'after:now'],
            'approval_request_id' => ['required', 'integer', 'exists:approval_requests,id'],
        ]);

        if (($error = $this->approvalError($request)) !== null) {
            return back()->withErrors(['approval' => $error]);
        }

        $override = TenantEntitlementOverride::create([
            'tenant_id' => $tenant->id,
            'entitlement_key' => $request->string('entitlement_key')->value(),
            'value_type' => $request->string('value_type')->value(),
            'value' => $request->string('value')->value(),
            'reason' => $request->string('reason')->value(),
            'expires_at' => $request->date('expires_at'),
            'created_by' => $request->user()?->id,
        ]);

        $this->audit->record(
            $request->user(),
            'entitlements',
            'override.grant',
            'tenant_entitlement_override',
            $override->id,
            $tenant->id,
            $request->string('reason')->value(),
            null,
            [
                'entitlement_key' => $override->entitlement_key,
                'value' => $override->value,
            ],
            ['approval_request_id' => $request->integer('approval_request_id')],
        );

        return back()->with('success', 'Override added.');
    }

    public function approveOnboarding(Request $request, ApprovalRequest $approval): RedirectResponse
    {
        $this->ensureBillingManager($request);

        $approval->refresh();

        if ($approval->status !== ApprovalRequest::STATUS_PENDING) {
            return back()->withErrors(['approval' => 'This onboarding request has already been decided.']);
        }

        if ($approval->action !== 'tenant.onboarding.submission') {
            return back()->withErrors(['approval' => 'This approval is not an onboarding submission.']);
        }

        $user = $request->user();

        if ($user === null) {
            abort(401);
        }

        if ($approval->requested_by === $user->id) {
            return back()->withErrors(['approval' => 'Requester cannot approve their own onboarding submission.']);
        }

        $validated = $request->validate([
            'mode' => ['required', 'string', Rule::in(['trial', 'payment'])],
            'trial_days' => ['required_if:mode,trial', 'integer', Rule::in([7, 14, 30, 90, 180])],
        ]);

        $mode = (string) $validated['mode'];
        $trialDays = (int) ($validated['trial_days'] ?? 0);

        // Self-serve applications carry no tenant yet: provisioning happens here,
        // on approval, and creates the tenant, branch and owner account.
        if ($approval->onboarding_application_id !== null) {
            $application = OnboardingApplication::query()->findOrFail($approval->onboarding_application_id);

            if ($application->status !== OnboardingApplication::STATUS_SUBMITTED) {
                return back()->withErrors(['approval' => 'This onboarding application has already been decided.']);
            }

            $tenant = app(OnboardingProvisioningService::class)->provision($application, $user, $mode, $trialDays);

            Inertia::flash('toast', ['type' => 'success', 'message' => $mode === 'trial' ? 'Onboarding approved. Trial started.' : 'Onboarding approved. Awaiting payment.']);

            return back();
        }

        $tenant = $approval->tenant;
        $branch = $tenant->branches()->where('is_active', true)->first();

        if ($branch !== null) {
            $member = $approval->requestedBy()->first();

            if ($member !== null && ! $member->branches()->where('branches.id', $branch->id)->exists()) {
                $member->branches()->attach($branch->id, ['is_default' => true]);
            }
        }

        app(ApprovalService::class)->approve(
            $approval,
            $user,
            $mode === 'trial' ? 'Onboarding approved for trial provisioning.' : 'Onboarding approved for payment collection.',
        );

        if ($mode === 'trial') {
            app(SubscriptionService::class)->provisionTrial($tenant, 'starter', $trialDays);

            $this->audit->record(
                actor: $user,
                area: 'onboarding',
                action: 'approved',
                subjectType: 'approval_request',
                subjectId: (int) $approval->id,
                tenantId: $tenant->id,
                reason: 'Onboarding approved; trial provisioned.',
                metadata: ['approval_request_id' => $approval->id, 'trial_days' => $trialDays],
            );

            Inertia::flash('toast', ['type' => 'success', 'message' => 'Onboarding approved. Trial started.']);
        } else {
            $tenant->update(['status' => Tenant::STATUS_AWAITING_PAYMENT]);

            $this->audit->record(
                actor: $user,
                area: 'onboarding',
                action: 'approved',
                subjectType: 'approval_request',
                subjectId: (int) $approval->id,
                tenantId: $tenant->id,
                reason: 'Onboarding approved; awaiting payment.',
                metadata: ['approval_request_id' => $approval->id, 'mode' => 'payment'],
            );

            Inertia::flash('toast', ['type' => 'success', 'message' => 'Onboarding approved. Awaiting payment.']);
        }

        return back();
    }

    public function rejectOnboarding(Request $request, ApprovalRequest $approval): RedirectResponse
    {
        $this->ensureBillingManager($request);

        $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $approval->refresh();

        if ($approval->status !== ApprovalRequest::STATUS_PENDING) {
            return back()->withErrors(['approval' => 'This onboarding request has already been decided.']);
        }

        if ($approval->action !== 'tenant.onboarding.submission') {
            return back()->withErrors(['approval' => 'This decision is not an onboarding submission.']);
        }

        $user = $request->user();

        if ($user === null) {
            abort(401);
        }

        if ($approval->requested_by === $user->id) {
            return back()->withErrors(['approval' => 'Requester cannot reject their own onboarding submission.']);
        }

        $reason = $request->string('reason')->value();

        if ($approval->onboarding_application_id !== null) {
            $application = OnboardingApplication::query()->findOrFail($approval->onboarding_application_id);

            if ($application->status !== OnboardingApplication::STATUS_SUBMITTED) {
                return back()->withErrors(['approval' => 'This onboarding application has already been decided.']);
            }

            app(OnboardingProvisioningService::class)->reject($application, $user, (string) $reason);

            Inertia::flash('toast', ['type' => 'error', 'message' => 'Onboarding rejected. '.$reason]);

            return back();
        }

        app(ApprovalService::class)->reject($approval, $user, (string) $reason);

        $this->audit->record(
            actor: $user,
            area: 'onboarding',
            action: 'rejected',
            subjectType: 'approval_request',
            subjectId: (int) $approval->id,
            tenantId: $approval->tenant_id,
            reason: (string) $reason,
            metadata: ['approval_request_id' => $approval->id, 'decision_note' => $reason],
        );

        Notification::route('mail', (string) ($approval->requestedBy()->first()->email ?? ''))->notify(new OnboardingRejected($approval, (string) $reason, (string) ($approval->requestedBy()->first()->email ?? '')));

        Inertia::flash('toast', ['type' => 'error', 'message' => 'Onboarding rejected. '.(string) $reason]);

        return back();
    }

    public function recordPayment(Request $request, BillingInvoice $invoice, BillingService $billing): RedirectResponse
    {
        $this->ensureBillingManager($request);

        $request->validate([
            'payment_reference' => ['required', 'string', 'max:100'],
            'amount_minor' => ['required', 'integer', 'min:1'],
            'currency' => ['required', 'string', 'size:3'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        try {
            $billing->reconcilePayment(
                $invoice,
                $request->string('payment_reference')->value(),
                $request->integer('amount_minor'),
                $request->string('currency')->value(),
            );
        } catch (DomainException $exception) {
            return back()->withErrors(['payment' => $exception->getMessage()]);
        }

        $this->audit->record(
            $request->user(),
            'billing',
            'invoice.payment',
            'billing_invoice',
            $invoice->id,
            $invoice->tenant_id,
            $request->string('reason')->value(),
            null,
            [
                'payment_reference' => $request->string('payment_reference')->value(),
                'amount_minor' => $request->integer('amount_minor'),
                'currency' => $request->string('currency')->value(),
            ],
        );

        return back()->with('success', 'Payment recorded.');
    }

    public function confirmClaim(Request $request, string $claim, BillingService $billing): RedirectResponse
    {
        $this->ensureBillingManager($request);

        $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        // Transfer claims are tenant-isolated in the database, so an
        // authorized platform billing manager resolves and settles them
        // inside a global-admin context rather than a tenant's.
        /** @var array{status: string, message?: string, id?: int, tenant_id?: int, amount_minor?: int} $outcome */
        $outcome = app(TenantDatabaseContext::class)->run(
            $request->user()?->id,
            null,
            function () use ($claim, $billing, $request): array {
                $record = BillingPaymentClaim::query()->find((int) $claim);

                if ($record === null) {
                    return ['status' => 'missing'];
                }

                if (! $record->isPending()) {
                    return ['status' => 'reviewed'];
                }

                try {
                    $billing->reconcilePayment(
                        $record->invoice,
                        $record->reference,
                        $record->amount_minor,
                        $record->currency,
                    );
                } catch (DomainException $exception) {
                    return ['status' => 'error', 'message' => $exception->getMessage()];
                }

                $record->update([
                    'status' => BillingPaymentClaim::STATUS_CONFIRMED,
                    'reviewed_by' => $request->user()?->id,
                    'reviewed_at' => now(),
                ]);

                return [
                    'status' => 'ok',
                    'id' => $record->id,
                    'tenant_id' => $record->tenant_id,
                    'amount_minor' => $record->amount_minor,
                ];
            },
            isGlobalAdmin: true,
        );

        if ($outcome['status'] === 'missing') {
            abort(404);
        }

        if ($outcome['status'] === 'reviewed') {
            return back()->withErrors(['claim' => 'This transfer claim has already been reviewed.']);
        }

        if ($outcome['status'] === 'error') {
            return back()->withErrors(['claim' => $outcome['message'] ?? 'This claim could not be confirmed.']);
        }

        $this->audit->record(
            $request->user(),
            'billing',
            'claim.confirm',
            'billing_payment_claim',
            $outcome['id'],
            $outcome['tenant_id'],
            $request->string('reason')->value(),
            null,
            ['status' => BillingPaymentClaim::STATUS_CONFIRMED, 'amount_minor' => $outcome['amount_minor']],
        );

        return back()->with('success', 'Transfer confirmed; invoice marked paid.');
    }

    public function rejectClaim(Request $request, string $claim): RedirectResponse
    {
        $this->ensureBillingManager($request);

        $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        // See confirmClaim: claims resolve inside a global-admin context.
        /** @var array{status: string, id?: int, tenant_id?: int} $outcome */
        $outcome = app(TenantDatabaseContext::class)->run(
            $request->user()?->id,
            null,
            function () use ($claim, $request): array {
                $record = BillingPaymentClaim::query()->find((int) $claim);

                if ($record === null) {
                    return ['status' => 'missing'];
                }

                if (! $record->isPending()) {
                    return ['status' => 'reviewed'];
                }

                $record->update([
                    'status' => BillingPaymentClaim::STATUS_REJECTED,
                    'rejection_reason' => $request->string('reason')->value(),
                    'reviewed_by' => $request->user()?->id,
                    'reviewed_at' => now(),
                ]);

                return [
                    'status' => 'ok',
                    'id' => $record->id,
                    'tenant_id' => $record->tenant_id,
                ];
            },
            isGlobalAdmin: true,
        );

        if ($outcome['status'] === 'missing') {
            abort(404);
        }

        if ($outcome['status'] === 'reviewed') {
            return back()->withErrors(['claim' => 'This transfer claim has already been reviewed.']);
        }

        $this->audit->record(
            $request->user(),
            'billing',
            'claim.reject',
            'billing_payment_claim',
            $outcome['id'],
            $outcome['tenant_id'],
            $request->string('reason')->value(),
            null,
            ['status' => BillingPaymentClaim::STATUS_REJECTED],
        );

        return back()->with('success', 'Transfer claim rejected.');
    }

    private function approvalError(Request $request): ?string
    {
        if ($request->user()?->is_global_admin === true && ! $request->filled('approval_request_id')) {
            return null;
        }

        $approval = ApprovalRequest::query()->find($request->integer('approval_request_id'));

        if ($approval === null || $approval->status !== ApprovalRequest::STATUS_APPROVED) {
            return 'This change requires an approved second approver.';
        }

        return null;
    }

    private function ensurePlatformOwner(Request $request): void
    {
        abort_unless($request->user()?->is_global_admin === true, 403);
    }

    private function ensureBillingManager(Request $request): void
    {
        abort_unless($request->user()?->can('platform.billing.manage') === true, 403);
    }

    private function ensureEntitlementManager(Request $request): void
    {
        abort_unless($request->user()?->can('platform.entitlements.manage') === true, 403);
    }

    /**
     * @return array<string, mixed>
     */
    private function onboardingApplicationPayload(OnboardingApplication $application): array
    {
        $approval = $application->approvalRequest;
        $decision = $approval === null ? null : $approval->decisions()->orderByDesc('id')->first();

        return [
            'id' => $application->id,
            'email' => $application->email,
            'status' => $application->status,
            'submitted_at' => $application->submitted_at?->toIso8601String(),
            'decided_at' => $application->decided_at?->toIso8601String(),
            'decision_note' => $application->decision_note,
            'ip_address' => $application->ip_address,
            'user_agent' => $application->user_agent,
            'hotel_name' => $application->hotel_name,
            'branch_name' => $application->branch_name,
            'details' => $application->details,
            'documents' => $application->documents,
            'approval' => $approval === null ? null : [
                'id' => $approval->id,
                'status' => $approval->status,
                'action' => $approval->action,
                'decision' => $decision === null ? null : [
                    'status' => $decision->status,
                    'note' => $decision->note,
                    'decided_at' => $decision->created_at?->toIso8601String(),
                ],
            ],
        ];
    }
}
