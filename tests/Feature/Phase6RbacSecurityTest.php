<?php

use App\Enums\RoleScope;
use App\Http\Controllers\PlatformSupportController;
use App\Models\Branch;
use App\Models\PlatformAuditEvent;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserRoleAssignment;
use App\Services\Platform\SupportAccessService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->tenantA = Tenant::factory()->create();
    $this->tenantB = Tenant::factory()->create();
    $this->branchA1 = Branch::factory()->create(['tenant_id' => $this->tenantA->id, 'is_active' => true]);
    $this->branchA2 = Branch::factory()->create(['tenant_id' => $this->tenantA->id, 'is_active' => true]);
    $this->branchB1 = Branch::factory()->create(['tenant_id' => $this->tenantB->id, 'is_active' => true]);
});

test('non-owner platform and tenant support roles never carry global admin and cannot access platform routes from tenant', function () {
    $customerSupport = User::factory()->create(['is_global_admin' => false]);
    $customerSupport->assignRole('Customer Support Agent');

    $billingAdmin = User::factory()->create(['is_global_admin' => false]);
    $billingAdmin->assignRole('Billing Admin');

    $tenantSupport = User::factory()->create(['branch_id' => $this->branchA1->id, 'is_global_admin' => false]);
    $tenantSupport->assignRole('Tenant Support Agent');
    $tenantSupport->branches()->sync([$this->branchA1->id => ['is_default' => true]]);

    expect($customerSupport->is_global_admin)->toBeFalse()
        ->and($billingAdmin->is_global_admin)->toBeFalse()
        ->and($tenantSupport->is_global_admin)->toBeFalse()
        ->and($customerSupport->hasAccessToBranch($this->branchA1))->toBeFalse()
        ->and($tenantSupport->hasAccessToBranch($this->branchB1))->toBeFalse();

    $this->actingAs($tenantSupport)
        ->get('/platform/tenants')
        ->assertForbidden();
});

test('revoked or expired support session is cleared by middleware and cannot impersonate', function () {
    $supportLead = User::factory()->create([
        'is_global_admin' => false,
        'two_factor_confirmed_at' => now(),
        'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
    ]);
    $supportLead->assignRole('Support Lead');

    $session = app(SupportAccessService::class)->open(
        $supportLead,
        $this->tenantA->id,
        SupportAccessService::SCOPE_IMPERSONATE,
        'Troubleshooting check-in',
        now()->addHour(),
        'TICKET-900',
    );

    expect($session)->not->toBeNull();
    app(SupportAccessService::class)->revoke($session);

    $this->actingAs($supportLead)
        ->post(route('platform.support.access.enter', $session))
        ->assertForbidden();

    // Even if a stale session id is in the user's session, middleware forgets it
    $this->actingAs($supportLead)
        ->withSession([PlatformSupportController::SESSION_KEY => $session->id])
        ->get(route('platform.dashboard'))
        ->assertOk()
        ->assertSessionMissing(PlatformSupportController::SESSION_KEY);
});

test('http requests resolve different permissions when switching active branch for the same user', function () {
    $gmRole = Role::findByName('Branch GM');
    $frontDeskRole = Role::findByName('Front Desk');

    $user = User::factory()->create([
        'branch_id' => $this->branchA1->id,
        'is_global_admin' => false,
    ]);
    $user->branches()->sync([
        $this->branchA1->id => ['is_default' => true],
        $this->branchA2->id => ['is_default' => false],
    ]);

    UserRoleAssignment::create([
        'user_id' => $user->id,
        'role_id' => $gmRole->id,
        'scope_type' => RoleScope::Branch->value,
        'tenant_id' => $this->tenantA->id,
        'branch_id' => $this->branchA1->id,
    ]);
    UserRoleAssignment::create([
        'user_id' => $user->id,
        'role_id' => $frontDeskRole->id,
        'scope_type' => RoleScope::Branch->value,
        'tenant_id' => $this->tenantA->id,
        'branch_id' => $this->branchA2->id,
    ]);

    // Branch A1 -> Branch GM has roles.view/settings.view
    $this->actingAs($user)
        ->get('/dashboard?branch_id='.$this->branchA1->id);
    expect($user->hasRole('Branch GM'))->toBeTrue()
        ->and($user->hasRole('Front Desk'))->toBeFalse();

    // Branch A2 -> Front Desk does not have business_date.close
    $this->actingAs($user)
        ->get('/dashboard?branch_id='.$this->branchA2->id);
    expect($user->hasRole('Front Desk'))->toBeTrue()
        ->and($user->hasRole('Branch GM'))->toBeFalse();
});

test('custom roles are isolated per tenant and system templates cannot be edited or deleted by tenant owners', function () {
    $ownerRole = Role::findByName('Property Owner');
    $ownerRole->givePermissionTo(['roles.view', 'roles.assign']);

    $ownerA = User::factory()->create(['branch_id' => $this->branchA1->id, 'is_global_admin' => false]);
    $ownerA->assignRole($ownerRole);
    $ownerA->branches()->sync([$this->branchA1->id => ['is_default' => true]]);

    $ownerB = User::factory()->create(['branch_id' => $this->branchB1->id, 'is_global_admin' => false]);
    $ownerB->assignRole($ownerRole);
    $ownerB->branches()->sync([$this->branchB1->id => ['is_default' => true]]);

    $this->actingAs($ownerA)
        ->post(route('admin.roles.store'), [
            'name' => 'Tenant A Concierge Lead',
            'scope_type' => RoleScope::Branch->value,
            'permissions' => ['concierge.view', 'concierge.reply'],
        ])
        ->assertRedirect(route('admin.roles.index'));

    // Tenant B cannot see Tenant A's custom role in roles.index
    $this->actingAs($ownerB)
        ->get(route('admin.roles.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('roles', fn ($roles) => ! collect($roles)->pluck('name')->contains('Tenant A Concierge Lead')));

    // Tenant A cannot edit or delete a system template
    $frontDesk = Role::findByName('Front Desk');
    $this->actingAs($ownerA)
        ->put(route('admin.roles.update', $frontDesk), [
            'permissions' => ['rooms.view'],
        ])
        ->assertSessionHasErrors('name');

    $this->actingAs($ownerA)
        ->delete(route('admin.roles.destroy', $frontDesk))
        ->assertSessionHasErrors('name');
});

test('tenant owner sees audited support access events in platform access log', function () {
    $supportLead = User::factory()->create([
        'is_global_admin' => false,
        'two_factor_confirmed_at' => now(),
        'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
    ]);
    $supportLead->assignRole('Support Lead');

    $ownerA = User::factory()->create(['branch_id' => $this->branchA1->id, 'is_global_admin' => false]);
    $ownerA->assignRole('Property Owner');
    $ownerA->givePermissionTo('audit.view');
    $ownerA->branches()->sync([$this->branchA1->id => ['is_default' => true]]);

    $session = app(SupportAccessService::class)->open(
        $supportLead,
        $this->tenantA->id,
        SupportAccessService::SCOPE_IMPERSONATE,
        'Fix room status sync',
        now()->addHours(2),
        'TICKET-101',
    );

    $this->actingAs($supportLead)
        ->post(route('platform.support.access.enter', $session))
        ->assertRedirect(route('dashboard'));

    $this->actingAs($supportLead)
        ->post(route('platform.support.access.exit'))
        ->assertRedirect(route('platform.dashboard'));

    expect(PlatformAuditEvent::query()->where('tenant_id', $this->tenantA->id)->where('action', 'access.opened')->exists())->toBeTrue()
        ->and(Activity::query()->where('tenant_id', $this->tenantA->id)->where('log_name', SupportAccessService::TENANT_LOG_NAME)->count())->toBeGreaterThanOrEqual(3);

    $this->actingAs($ownerA)
        ->get(route('audit.platform-access.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('events', fn ($events) => collect($events)->isNotEmpty()));
});
