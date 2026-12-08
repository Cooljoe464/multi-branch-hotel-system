<?php

use App\Enums\RoleScope;
use App\Models\Branch;
use App\Models\PlatformAuditEvent;
use App\Models\SupportAccessSession;
use App\Models\Tenant;
use App\Models\TenantPlatformAssignment;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

test('three-tier roles are seeded with the expected scope types', function () {
    expect(Role::findByName('Global Admin')->getAttribute('scope_type'))->toBe(RoleScope::Global->value)
        ->and(Role::findByName('Customer Support Agent')->getAttribute('scope_type'))->toBe(RoleScope::Global->value)
        ->and(Role::findByName('Onboarding / Success Manager')->getAttribute('scope_type'))->toBe(RoleScope::Global->value)
        ->and(Role::findByName('Property Owner')->getAttribute('scope_type'))->toBe(RoleScope::Tenant->value)
        ->and(Role::findByName('Regional Manager')->getAttribute('scope_type'))->toBe(RoleScope::Tenant->value)
        ->and(Role::findByName('Central Reservation Agent')->getAttribute('scope_type'))->toBe(RoleScope::Tenant->value)
        ->and(Role::findByName('Revenue Manager')->getAttribute('scope_type'))->toBe(RoleScope::Tenant->value)
        ->and(Role::findByName('Corporate Accountant')->getAttribute('scope_type'))->toBe(RoleScope::Tenant->value)
        ->and(Role::findByName('Tenant Support Agent')->getAttribute('scope_type'))->toBe(RoleScope::Tenant->value)
        ->and(Role::findByName('Branch GM')->getAttribute('scope_type'))->toBe(RoleScope::Branch->value)
        ->and(Role::findByName('Night Auditor')->getAttribute('scope_type'))->toBe(RoleScope::Branch->value)
        ->and(Role::findByName('Housekeeping Supervisor')->getAttribute('scope_type'))->toBe(RoleScope::Branch->value)
        ->and(Role::findByName('Maintenance Engineer')->getAttribute('scope_type'))->toBe(RoleScope::Branch->value)
        ->and(Role::findByName('POS Staff')->getAttribute('scope_type'))->toBe(RoleScope::Branch->value);
});

test('tenant support agent has tenant-scoped support permissions without global admin or platform access', function () {
    $tenant = Tenant::factory()->create();
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id, 'is_active' => true]);

    $tenantSupport = User::factory()->create([
        'branch_id' => $branch->id,
        'is_global_admin' => false,
    ]);
    $tenantSupport->assignRole('Tenant Support Agent');

    expect($tenantSupport->is_global_admin)->toBeFalse()
        ->and($tenantSupport->can('support.view'))->toBeTrue()
        ->and($tenantSupport->can('support.assist'))->toBeTrue()
        ->and($tenantSupport->can('platform.tenants.view'))->toBeFalse()
        ->and($tenantSupport->can('platform.support.manage'))->toBeFalse();
});

test('impersonation support access requires a reason code and records audit trails on enter and exit', function () {
    $tenant = Tenant::factory()->create();
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id, 'is_active' => true]);

    $supportLead = User::factory()->create([
        'is_global_admin' => false,
        'two_factor_confirmed_at' => now(),
        'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
    ]);
    $supportLead->assignRole('Support Lead');

    $tenantStaff = User::factory()->create(['branch_id' => $branch->id, 'is_global_admin' => false]);
    $tenantStaff->branches()->sync([$branch->id => ['is_default' => true]]);

    // Missing reason_code fails validation for impersonate scope
    $this->actingAs($supportLead)
        ->post("/platform/tenants/{$tenant->id}/support/access", [
            'scope' => 'impersonate',
            'reason' => 'Investigating folio sync issue',
        ])
        ->assertSessionHasErrors('reason_code');

    // Opening with reason_code succeeds
    $this->actingAs($supportLead)
        ->post("/platform/tenants/{$tenant->id}/support/access", [
            'scope' => 'impersonate',
            'reason_code' => 'TICKET-4821',
            'reason' => 'Investigating folio sync issue',
            'impersonated_user_id' => $tenantStaff->id,
        ])
        ->assertRedirect();

    $session = SupportAccessSession::query()->firstOrFail();

    expect($session->scope)->toBe('impersonate')
        ->and($session->reason_code)->toBe('TICKET-4821')
        ->and($session->impersonated_user_id)->toBe($tenantStaff->id);

    // Enter and exit impersonation session
    $this->actingAs($supportLead)
        ->post(route('platform.support.access.enter', $session))
        ->assertRedirect(route('dashboard'));

    $this->actingAs($supportLead)
        ->post(route('platform.support.access.exit'))
        ->assertRedirect(route('platform.dashboard'));

    expect(PlatformAuditEvent::query()->where('action', 'impersonation.entered')->exists())->toBeTrue()
        ->and(PlatformAuditEvent::query()->where('action', 'impersonation.exited')->exists())->toBeTrue()
        ->and(Activity::query()->where('tenant_id', $tenant->id)->where('event', 'impersonation.entered')->exists())->toBeTrue()
        ->and(Activity::query()->where('tenant_id', $tenant->id)->where('event', 'impersonation.exited')->exists())->toBeTrue();
});

test('onboarding manager can be scoped to assigned tenants', function () {
    $tenant = Tenant::factory()->create();
    $onboardingUser = User::factory()->create(['is_global_admin' => false]);
    $onboardingUser->assignRole('Onboarding / Success Manager');

    $assignment = TenantPlatformAssignment::create([
        'user_id' => $onboardingUser->id,
        'tenant_id' => $tenant->id,
        'assignment_type' => TenantPlatformAssignment::TYPE_ONBOARDING,
    ]);

    expect($assignment->tenant_id)->toBe($tenant->id)
        ->and($onboardingUser->can('platform.onboarding.manage'))->toBeTrue();
});
