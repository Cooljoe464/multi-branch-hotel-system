<?php

use App\Enums\RoleScope;
use App\Models\Branch;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->branch = Branch::factory()->create();
    $this->otherBranch = Branch::factory()->create();
    $this->manager = staffMember([$this->branch], 'Branch GM');
});

/**
 * @param  array<int, Branch>  $branches
 */
function staffMember(array $branches, string ...$roles): User
{
    $user = User::factory()->create(['branch_id' => $branches[0]->id]);
    $user->assignRole($roles);
    $user->branches()->syncWithoutDetaching(collect($branches)->pluck('id')->all());

    return $user;
}

/**
 * @return array<string, mixed>
 */
function newStaffPayload(Branch $branch, array $overrides = []): array
{
    return [
        'name' => 'New Staff',
        'email' => 'new.staff@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
        'is_global_admin' => false,
        'roles' => ['Front Desk'],
        'branch_ids' => [$branch->id],
        'default_branch_id' => $branch->id,
        ...$overrides,
    ];
}

test('a branch gm can add front desk staff to their own branch', function () {
    $this->actingAs($this->manager)
        ->post(route('admin.users.store'), newStaffPayload($this->branch))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.users.index'));

    $created = User::where('email', 'new.staff@example.com')->firstOrFail();

    expect($created->is_global_admin)->toBeFalse()
        ->and($created->getRoleNames()->all())->toBe(['Front Desk'])
        ->and($created->branches->pluck('id')->all())->toBe([$this->branch->id]);
});

test('a branch gm cannot grant platform admin access', function () {
    $this->actingAs($this->manager)
        ->post(route('admin.users.store'), newStaffPayload($this->branch, ['is_global_admin' => true]))
        ->assertSessionHasErrors('is_global_admin');

    $this->assertDatabaseMissing('users', ['email' => 'new.staff@example.com']);
});

test('a branch gm cannot hand out roles at or above their own', function (string $role) {
    $this->actingAs($this->manager)
        ->post(route('admin.users.store'), newStaffPayload($this->branch, ['roles' => [$role]]))
        ->assertSessionHasErrors('roles.0');

    $this->assertDatabaseMissing('users', ['email' => 'new.staff@example.com']);
})->with(['Global Admin', 'Property Owner', 'Branch GM', 'Auditor']);

test('a branch gm cannot attach staff to another property', function () {
    $this->actingAs($this->manager)
        ->post(route('admin.users.store'), newStaffPayload($this->otherBranch))
        ->assertSessionHasErrors('branch_ids.0');

    $this->assertDatabaseMissing('users', ['email' => 'new.staff@example.com']);
});

test('the default property must be one of the selected properties', function () {
    $this->actingAs($this->manager)
        ->post(route('admin.users.store'), newStaffPayload($this->branch, ['default_branch_id' => $this->otherBranch->id]))
        ->assertSessionHasErrors('default_branch_id');
});

test('a property owner can appoint a branch gm', function () {
    $owner = staffMember([$this->branch, $this->otherBranch], 'Property Owner');

    $this->actingAs($owner)
        ->post(route('admin.users.store'), newStaffPayload($this->otherBranch, ['roles' => ['Branch GM']]))
        ->assertSessionHasNoErrors();

    expect(User::where('email', 'new.staff@example.com')->firstOrFail()->hasRole('Branch GM'))->toBeTrue();
});

test('a property owner can assign a branch gm to one or more properties', function () {
    $secondBranch = Branch::factory()
        ->for($this->branch->tenant)
        ->create();
    $owner = staffMember([$this->branch, $secondBranch], 'Property Owner');

    $this->actingAs($owner)
        ->post(route('admin.users.store'), newStaffPayload($this->branch, [
            'roles' => ['Branch GM'],
            'branch_ids' => [$this->branch->id, $secondBranch->id],
            'default_branch_id' => $secondBranch->id,
        ]))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.users.index'));

    $created = User::where('email', 'new.staff@example.com')->firstOrFail();

    expect($created->hasRole('Branch GM'))->toBeTrue()
        ->and($created->branches->pluck('id')->sort()->values()->all())
        ->toBe(collect([$this->branch->id, $secondBranch->id])->sort()->values()->all());

    $branchAssignments = $created->roleAssignments()
        ->where('scope_type', RoleScope::Branch->value)
        ->pluck('branch_id')
        ->sort()
        ->values()
        ->all();

    expect($branchAssignments)->toBe(collect([$this->branch->id, $secondBranch->id])->sort()->values()->all());
});

test('a platform owner can grant platform admin access', function () {
    $platformOwner = User::factory()->create(['branch_id' => null, 'is_global_admin' => true]);

    $this->actingAs($platformOwner)
        ->post(route('admin.users.store'), newStaffPayload($this->otherBranch, [
            'is_global_admin' => true,
            'roles' => ['Global Admin'],
        ]))
        ->assertSessionHasNoErrors();

    expect(User::where('email', 'new.staff@example.com')->firstOrFail()->is_global_admin)->toBeTrue();
});

test('a branch gm cannot edit accounts outside their authority', function (Closure $makeTarget) {
    $target = $makeTarget($this);

    $this->actingAs($this->manager)
        ->put(route('admin.users.update', $target), newStaffPayload($this->branch, ['email' => $target->email]))
        ->assertForbidden();
})->with([
    'platform owner' => [fn ($test) => tap(staffMember([$test->branch], 'Global Admin'))->update(['is_global_admin' => true])],
    'staff of another property' => [fn ($test) => staffMember([$test->otherBranch], 'Front Desk')],
    'staff shared with another property' => [fn ($test) => staffMember([$test->branch, $test->otherBranch], 'Front Desk')],
    'a fellow branch gm' => [fn ($test) => staffMember([$test->branch], 'Branch GM')],
    'their own account' => [fn ($test) => $test->manager],
]);

test('a branch gm can edit their own staff', function () {
    $target = staffMember([$this->branch], 'Housekeeper');

    $this->actingAs($this->manager)
        ->put(route('admin.users.update', $target), newStaffPayload($this->branch, [
            'email' => $target->email,
            'roles' => ['Laundry Attendant'],
        ]))
        ->assertSessionHasNoErrors();

    expect($target->fresh()->getRoleNames()->all())->toBe(['Laundry Attendant']);
});

test('deleting is limited to staff of the administrator\'s own properties', function () {
    $admin = staffMember([$this->branch], 'Global Admin');
    $outsider = staffMember([$this->otherBranch], 'Front Desk');
    $insider = staffMember([$this->branch], 'Front Desk');

    $this->actingAs($admin)->delete(route('admin.users.destroy', $outsider))->assertForbidden();
    $this->actingAs($admin)->delete(route('admin.users.destroy', $insider))->assertRedirect(route('admin.users.index'));

    $this->assertNotSoftDeleted($outsider);
    $this->assertSoftDeleted($insider);
});

test('the user list only offers staff, roles and properties the manager controls', function () {
    $ownStaff = staffMember([$this->branch], 'Cashier');
    staffMember([$this->otherBranch], 'Cashier');
    staffMember([$this->branch], 'Property Owner');

    $this->actingAs($this->manager)
        ->get(route('admin.users.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('users', fn ($users) => collect($users)->pluck('id')->all() === [$ownStaff->id])
            ->where('roles', fn ($roles) => collect($roles)->sort()->values()->all() === [
                'Cashier',
                'Front Desk',
                'Housekeeper',
                'Housekeeping Supervisor',
                'Kitchen Staff',
                'Laundry Attendant',
                'Maintenance Engineer',
                'Night Auditor',
                'POS Staff',
            ])
            ->where('branches', fn ($branches) => collect($branches)->pluck('id')->all() === [$this->branch->id])
            ->where('canGrantPlatformAdmin', false));
});
