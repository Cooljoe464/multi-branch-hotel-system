<?php

use App\Enums\RoleScope;
use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserRoleAssignment;
use App\Services\UserAdministrationService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->tenant = Tenant::factory()->create();
    $this->branchA = Branch::factory()->create(['tenant_id' => $this->tenant->id, 'is_active' => true]);
    $this->branchB = Branch::factory()->create(['tenant_id' => $this->tenant->id, 'is_active' => true]);
});

test('non-platform-owner cannot see or assign global roles even with roles.assign permission', function () {
    $ownerRole = Role::findByName('Property Owner');
    $ownerRole->givePermissionTo('roles.assign');

    $tenantOwner = User::factory()->create([
        'branch_id' => $this->branchA->id,
        'is_global_admin' => false,
    ]);
    $tenantOwner->assignRole($ownerRole);
    $tenantOwner->branches()->sync([$this->branchA->id => ['is_default' => true]]);

    $assignable = app(UserAdministrationService::class)->assignableRoleNames($tenantOwner);

    expect($assignable)->not->toContain('Global Admin')
        ->and($assignable)->not->toContain('Platform Head')
        ->and($assignable)->not->toContain('Support Lead')
        ->and($assignable)->not->toContain('Billing Admin');
});

test('non-platform-owner cannot create a custom role with platform permissions or global scope', function () {
    $ownerRole = Role::findByName('Property Owner');
    $ownerRole->givePermissionTo('roles.assign');

    $tenantOwner = User::factory()->create([
        'branch_id' => $this->branchA->id,
        'is_global_admin' => false,
    ]);
    $tenantOwner->assignRole($ownerRole);
    $tenantOwner->branches()->sync([$this->branchA->id => ['is_default' => true]]);

    $this->actingAs($tenantOwner)
        ->post(route('admin.roles.store'), [
            'name' => 'Rogue Platform Role',
            'scope_type' => RoleScope::Global->value,
            'permissions' => ['platform.tenants.view'],
        ])
        ->assertSessionHasErrors(['scope_type', 'permissions.0']);

    $this->assertDatabaseMissing('roles', ['name' => 'Rogue Platform Role']);
});

test('a single user can hold different roles across different branches', function () {
    $gmRole = Role::findByName('Branch GM');
    $frontDeskRole = Role::findByName('Front Desk');

    $user = User::factory()->create([
        'branch_id' => $this->branchA->id,
        'is_global_admin' => false,
    ]);
    $user->branches()->sync([
        $this->branchA->id => ['is_default' => true],
        $this->branchB->id => ['is_default' => false],
    ]);

    UserRoleAssignment::create([
        'user_id' => $user->id,
        'role_id' => $gmRole->id,
        'scope_type' => RoleScope::Branch->value,
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branchA->id,
    ]);

    UserRoleAssignment::create([
        'user_id' => $user->id,
        'role_id' => $frontDeskRole->id,
        'scope_type' => RoleScope::Branch->value,
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branchB->id,
    ]);

    // Active in Branch A -> Branch GM
    $user->applyScopedRoles($this->tenant->id, $this->branchA->id);
    expect($user->hasRole('Branch GM'))->toBeTrue()
        ->and($user->hasRole('Front Desk'))->toBeFalse()
        ->and($user->can('business_date.close'))->toBeTrue();

    // Switch to Branch B -> Front Desk only
    $user->applyScopedRoles($this->tenant->id, $this->branchB->id);
    expect($user->hasRole('Front Desk'))->toBeTrue()
        ->and($user->hasRole('Branch GM'))->toBeFalse()
        ->and($user->can('business_date.close'))->toBeFalse();
});

test('tenant-scoped role applies across all branches of the same tenant only', function () {
    $otherTenant = Tenant::factory()->create();
    $otherBranch = Branch::factory()->create(['tenant_id' => $otherTenant->id, 'is_active' => true]);

    $ownerRole = Role::findByName('Property Owner');
    $user = User::factory()->create(['branch_id' => $this->branchA->id, 'is_global_admin' => false]);

    UserRoleAssignment::create([
        'user_id' => $user->id,
        'role_id' => $ownerRole->id,
        'scope_type' => RoleScope::Tenant->value,
        'tenant_id' => $this->tenant->id,
        'branch_id' => null,
    ]);

    $user->applyScopedRoles($this->tenant->id, $this->branchB->id);
    expect($user->hasRole('Property Owner'))->toBeTrue();

    $user->applyScopedRoles($otherTenant->id, $otherBranch->id);
    expect($user->hasRole('Property Owner'))->toBeFalse();
});

test('a tenant owner can clone a system template into an editable tenant custom role', function () {
    $ownerRole = Role::findByName('Property Owner');
    $ownerRole->givePermissionTo('roles.assign');

    $tenantOwner = User::factory()->create([
        'branch_id' => $this->branchA->id,
        'is_global_admin' => false,
    ]);
    $tenantOwner->assignRole($ownerRole);
    $tenantOwner->branches()->sync([$this->branchA->id => ['is_default' => true]]);

    $frontDesk = Role::findByName('Front Desk');

    $this->actingAs($tenantOwner)
        ->post(route('admin.roles.clone', $frontDesk), [
            'name' => 'VIP Front Desk',
        ])
        ->assertRedirect(route('admin.roles.index'));

    $cloned = Role::findByName('VIP Front Desk');

    expect($cloned->getAttribute('tenant_id'))->toBe($this->tenant->id)
        ->and($cloned->getAttribute('scope_type'))->toBe(RoleScope::Branch->value)
        ->and((bool) $cloned->getAttribute('is_system'))->toBeFalse()
        ->and($cloned->permissions->pluck('name')->all())->toBe($frontDesk->permissions->pluck('name')->all());
});

test('a tenant owner cannot clone a global platform role', function () {
    $ownerRole = Role::findByName('Property Owner');
    $ownerRole->givePermissionTo('roles.assign');

    $tenantOwner = User::factory()->create([
        'branch_id' => $this->branchA->id,
        'is_global_admin' => false,
    ]);
    $tenantOwner->assignRole($ownerRole);
    $tenantOwner->branches()->sync([$this->branchA->id => ['is_default' => true]]);

    $supportLead = Role::findByName('Support Lead');

    $this->actingAs($tenantOwner)
        ->post(route('admin.roles.clone', $supportLead), [
            'name' => 'Cloned Support Lead',
        ])
        ->assertForbidden();

    $this->assertDatabaseMissing('roles', ['name' => 'Cloned Support Lead']);
});
