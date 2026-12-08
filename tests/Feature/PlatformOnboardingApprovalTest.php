<?php

use App\Models\ApprovalDecision;
use App\Models\Branch;
use App\Models\OnboardingApplication;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\EntitlementService;
use App\Services\Platform\ApprovalService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(RefreshDatabase::class);

function onboardingApprovalFixture(TestCase $test, ?string $tenantStatus = 'pending'): array
{
    $test->seed(RoleSeeder::class);

    $branch = Branch::factory()->create();
    $tenant = $branch->tenant;
    $tenant->update(['status' => $tenantStatus]);

    $plan = Plan::factory()->create(['key' => 'starter', 'is_active' => true]);

    $prospect = User::factory()->create();
    $prospect->branches()->attach($branch->id, ['is_default' => true]);

    $approval = app(ApprovalService::class)->create(
        action: 'tenant.onboarding.submission',
        payload: [
            'details' => ['name' => 'Sunset Suites'],
            'documents' => [],
        ],
        requester: $prospect,
        tenantId: $tenant->id,
        expiresAt: now()->addDays(14),
    );

    return [$tenant, $branch, $prospect, $approval, $plan];
}

function onboardingBillingManager(TestCase $test): User
{
    $test->seed(RoleSeeder::class);

    $manager = User::factory()->withTwoFactor()->create();
    $manager->assignRole('Billing Admin');

    return $manager;
}

test('a billing manager can approve a pending onboarding submission and provision the trial', function () {
    Notification::fake();
    [$tenant, $branch, $prospect, $approval, $plan] = onboardingApprovalFixture($this);

    $manager = onboardingBillingManager($this);

    $this->actingAs($manager)
        ->post(route('platform.onboarding.approvals.approve', ['approval' => $approval->id]), [
            'mode' => 'trial',
            'trial_days' => 30,
        ])
        ->assertRedirect();

    expect($approval->fresh()->status)->toBe('approved')
        ->and($tenant->fresh()->status)->toBe('trialing');

    $subscription = Subscription::query()->where('tenant_id', $tenant->id)->first();

    expect($subscription)->not->toBeNull()
        ->and($subscription->status)->toBe('trialing')
        ->and($subscription->trial_ends_at)->not->toBeNull();
});

test('approving an onboarding submission for payment places the tenant in awaiting payment', function () {
    [$tenant, $branch, $prospect, $approval, $plan] = onboardingApprovalFixture($this);

    $manager = onboardingBillingManager($this);

    $this->actingAs($manager)
        ->post(route('platform.onboarding.approvals.approve', ['approval' => $approval->id]), [
            'mode' => 'payment',
        ])
        ->assertRedirect();

    expect($tenant->fresh()->status)->toBe('awaiting_payment');
});

test('onboarding approval requires an allowed trial day count', function () {
    [$tenant, $branch, $prospect, $approval, $plan] = onboardingApprovalFixture($this);

    $manager = onboardingBillingManager($this);

    $this->actingAs($manager)
        ->post(route('platform.onboarding.approvals.approve', ['approval' => $approval->id]), [
            'mode' => 'trial',
            'trial_days' => 5,
        ])
        ->assertSessionHasErrors('trial_days');
});

test('a billing manager can reject an onboarding submission with a required reason', function () {
    Notification::fake();
    [$tenant, $branch, $prospect, $approval, $plan] = onboardingApprovalFixture($this);

    $manager = onboardingBillingManager($this);

    $this->actingAs($manager)
        ->post(route('platform.onboarding.approvals.reject', ['approval' => $approval->id]), [
            'reason' => 'Documentation incomplete.',
        ])
        ->assertRedirect();

    expect($approval->fresh()->status)->toBe('rejected');

    $decision = ApprovalDecision::query()->where('approval_request_id', $approval->id)->first();

    expect($decision)->not->toBeNull()
        ->and($decision->status)->toBe('rejected')
        ->and($decision->note)->toBe('Documentation incomplete.');
});

test('onboarding rejection requires a decision reason', function () {
    [$tenant, $branch, $prospect, $approval, $plan] = onboardingApprovalFixture($this);

    $manager = onboardingBillingManager($this);

    $this->actingAs($manager)
        ->post(route('platform.onboarding.approvals.reject', ['approval' => $approval->id]), [])
        ->assertSessionHasErrors('reason');
});

test('a billing manager can list pending self serve onboarding applications', function () {
    $branch = Branch::factory()->create();
    $tenant = $branch->tenant;
    $tenant->update(['status' => 'pending']);

    $prospect = User::factory()->create();
    $prospect->branches()->attach($branch->id, ['is_default' => true]);

    $approval = app(ApprovalService::class)->create(
        action: 'tenant.onboarding.submission',
        payload: [
            'details' => ['name' => 'Sunset Suites'],
            'documents' => [],
        ],
        requester: $prospect,
        tenantId: null,
        expiresAt: now()->addDays(14),
    );

    $application = OnboardingApplication::create([
        'email' => 'prospect@example.com',
        'token_hash' => hash('sha256', (string) Str::uuid()),
        'token_expires_at' => now()->addDays(14),
        'status' => OnboardingApplication::STATUS_SUBMITTED,
        'submitted_at' => now(),
        'approval_request_id' => $approval->id,
    ]);

    $manager = onboardingBillingManager($this);

    $this->actingAs($manager)
        ->get(route('platform.onboarding.applications.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('platform/OnboardingApplications')
            ->where('applications', fn ($applications) => collect($applications)->pluck('email')->contains('prospect@example.com')));
});

test('a tenant awaiting payment is hard blocked from entitlements', function () {
    [$tenant, $branch, $prospect, $approval, $plan] = onboardingApprovalFixture($this, 'awaiting_payment');

    Subscription::factory()->create([
        'tenant_id' => $tenant->id,
        'plan_id' => $plan->id,
        'status' => 'trialing',
    ]);

    expect(app(EntitlementService::class)->allows($tenant->id, 'availability.manage_overbook'))->toBeFalse();
});
