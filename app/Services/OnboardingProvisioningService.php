<?php

namespace App\Services;

use App\Models\ApprovalRequest;
use App\Models\Branch;
use App\Models\OnboardingApplication;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\OnboardingApproved;
use App\Notifications\OnboardingRejected;
use App\Services\Platform\ApprovalService;
use App\Services\Platform\PlatformAuditLogger;
use Carbon\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Provisions a tenant, branch and owner account from an approved
 * self-serve onboarding application. Runs only after the platform owner has
 * approved the associated approval request.
 */
class OnboardingProvisioningService
{
    public function __construct(
        private readonly ApprovalService $approvals,
        private readonly PlatformAuditLogger $audit,
    ) {}

    public function provision(OnboardingApplication $application, User $approver, string $mode = 'trial', int $trialDays = 30): Tenant
    {
        $approval = $application->approvalRequest()->first();

        if ($approval === null) {
            throw new RuntimeException('The onboarding application has no approval request.');
        }

        if ($approval->status !== ApprovalRequest::STATUS_PENDING) {
            throw new RuntimeException('The onboarding application has already been decided.');
        }

        $tenant = $this->createTenantAndOwner($application);

        $this->approvals->approve($approval, $approver, $mode === 'trial' ? 'Onboarding approved for trial provisioning.' : 'Onboarding approved for payment collection.');

        $application->update([
            'status' => OnboardingApplication::STATUS_APPROVED,
            'decided_at' => Carbon::now(),
            'decision_note' => $mode === 'trial' ? 'Approved for trial provisioning.' : 'Approved; awaiting payment.',
        ]);

        $this->audit->record(
            actor: $approver,
            area: 'onboarding',
            action: 'approved',
            subjectType: 'onboarding_application',
            subjectId: (int) $application->id,
            tenantId: $tenant->id,
            reason: $mode === 'trial' ? 'Onboarding approved; trial provisioned.' : 'Onboarding approved; awaiting payment.',
            metadata: ['onboarding_application_id' => $application->id, 'approval_request_id' => $approval->id, 'mode' => $mode, 'trial_days' => $trialDays],
        );

        if ($mode === 'trial') {
            $subscription = app(SubscriptionService::class)->provisionTrial($tenant, 'starter', $trialDays);

            if ($subscription !== null) {
                $tenant->update(['status' => Tenant::STATUS_TRIALING]);
            }
        } else {
            $tenant->update(['status' => Tenant::STATUS_AWAITING_PAYMENT]);
        }

        $this->sendActivation($tenant, $approval, $application, $mode);

        return $tenant->fresh();
    }

    public function reject(OnboardingApplication $application, User $approver, string $reason): void
    {
        $approval = $application->approvalRequest()->first();

        if ($approval === null) {
            throw new RuntimeException('The onboarding application has no approval request.');
        }

        $decision = $this->approvals->reject($approval, $approver, $reason);

        $application->update([
            'status' => OnboardingApplication::STATUS_REJECTED,
            'decided_at' => Carbon::now(),
            'decision_note' => $reason,
        ]);

        $this->audit->record(
            actor: $approver,
            area: 'onboarding',
            action: 'rejected',
            subjectType: 'onboarding_application',
            subjectId: (int) $application->id,
            tenantId: $application->tenant_id,
            reason: $reason,
            metadata: ['onboarding_application_id' => $application->id, 'approval_request_id' => $decision->id, 'decision_note' => $reason],
        );

        Notification::route('mail', $application->email)
            ->notify(new OnboardingRejected($decision, $reason, $application->email));
    }

    private function createTenantAndOwner(OnboardingApplication $application): Tenant
    {
        $details = $application->details ?? [];
        $hotelName = (string) ($application->hotel_name ?? $details['hotel_name'] ?? $details['legal_name'] ?? $details['name'] ?? 'New Hotel');
        $branchName = (string) ($application->branch_name ?? $details['branch_name'] ?? $details['name'] ?? $hotelName);
        $country = (string) ($details['country'] ?? 'NG');

        // A branch is named after the hotel it belongs to unless the name
        // already contains it, so "Eko Grand Hotel" + "Lekki" reads clearly.
        if ($branchName !== $hotelName && ! str_contains(Str::lower($branchName), Str::lower($hotelName))) {
            $branchName = $hotelName.' — '.$branchName;
        }

        $tenant = Tenant::create([
            'name' => $hotelName,
            'legal_name' => $details['legal_name'] ?? null,
            'slug' => Str::slug($hotelName, '-').'-'.$application->id,
            'billing_email' => $details['email'] ?? $application->email,
            'country' => $country,
        ]);

        $branch = Branch::create([
            'tenant_id' => $tenant->id,
            'name' => $branchName,
            'code' => 'BR-'.$this->uniqueBranchCode($hotelName),
            'slug' => Str::slug($branchName, '-').'-'.$tenant->id,
            'address' => $details['address'] ?? null,
            'city' => (string) ($details['city'] ?? '—'),
            'state' => $details['state'] ?? null,
            'country' => $country,
            'postal_code' => $details['postal_code'] ?? null,
            'phone' => $details['phone'] ?? null,
            'email' => $details['email'] ?? null,
            'timezone' => (string) ($details['timezone'] ?? 'UTC'),
            'locale' => (string) ($details['locale'] ?? 'en'),
            'currency_code' => (string) ($details['currency_code'] ?? 'USD'),
            'currency_symbol' => (string) ($details['currency_symbol'] ?? '$'),
            'tax_rate' => (string) ($details['tax_rate'] ?? '0'),
            'tax_label' => (string) ($details['tax_label'] ?? 'Tax'),
            'is_active' => true,
            'is_primary' => true,
        ]);

        $owner = User::create([
            'name' => (string) ($details['name'] ?? $details['legal_name'] ?? $hotelName),
            'email' => $application->email,
            'password' => Str::password(48),
            'branch_id' => $branch->id,
        ]);

        $owner->forceFill(['is_global_admin' => false])->save();
        $owner->branches()->attach($branch->id, ['is_default' => true]);
        $owner->assignRole('Property Owner');

        $owner->refresh();
        $owner->applyScopedRoles($tenant->id, $branch->id);

        return $tenant->setRelation('branches', $branch->setRelation('tenant', $tenant))->fresh();
    }

    private function sendActivation(Tenant $tenant, ApprovalRequest $approval, OnboardingApplication $application, string $mode): void
    {
        $owner = User::query()->where('email', $application->email)->firstOrFail();

        $token = app(Password::broker()->createToken($owner));

        Notification::route('mail', $owner->email)
            ->notify(new OnboardingApproved($approval, $application, $mode, 30, $token !== null ? url(route('password.reset', ['token' => $token])) : null));
    }

    private function uniqueBranchCode(string $propertyName): string
    {
        do {
            $code = 'BR-'.strtoupper(Str::upper(Str::random(3)));
        } while (Branch::query()->where('code', $code)->exists());

        return substr($code, 3);
    }
}
