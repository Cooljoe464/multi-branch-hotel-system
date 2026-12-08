<?php

use App\Models\Branch;
use App\Models\Plan;
use App\Models\PlanEntitlement;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->branch = Branch::factory()->create();
});

/**
 * A staff member of the test branch holding the given roles.
 */
function branchStaff(Branch $branch, string ...$roles): User
{
    $user = User::factory()->create(['branch_id' => $branch->id]);
    $user->assignRole($roles);
    $user->branches()->syncWithoutDetaching([$branch->id]);

    return $user;
}

/**
 * @return array{mode: string, is_platform_owner: bool, home: array{title: string, href: string}, dashboard: array{title: string, href: string}, sections: array<int, array{title: string, icon: string, items: array<int, array{key: string, title: string, href: string, icon: string}>}>}
 */
function navigationOf(TestResponse $response): array
{
    return $response->assertOk()->viewData('page')['props']['navigation'];
}

/**
 * @return array<string, array<int, string>>
 */
function navSectionKeys(array $navigation): array
{
    return collect($navigation['sections'])
        ->mapWithKeys(fn (array $section): array => [$section['title'] => array_column($section['items'], 'key')])
        ->all();
}

test('housekeeper sees only their housekeeping workspace', function () {
    $user = branchStaff($this->branch, 'Housekeeper');

    $navigation = navigationOf($this->actingAs($user)->get(route('profile.edit')));

    expect($navigation['mode'])->toBe('hotel')
        ->and($navigation['home']['href'])->toBe('/housekeeping')
        ->and($navigation['dashboard']['href'])->toBe('/dashboard')
        ->and(navSectionKeys($navigation))->toBe([
            'My Work' => ['housekeeping', 'rooms'],
            'Issues' => ['maintenance'],
        ]);
});

test('kitchen staff sees only the kitchen section', function () {
    $user = branchStaff($this->branch, 'Kitchen Staff');

    $navigation = navigationOf($this->actingAs($user)->get(route('profile.edit')));

    expect(navSectionKeys($navigation))->toBe([
        'Kitchen' => ['kds', 'menu_items', 'inventory'],
    ])->and($navigation['dashboard']['href'])->toBe('/dashboard');
});

test('front desk works from the front desk board without finance or admin items', function () {
    $user = branchStaff($this->branch, 'Front Desk');

    $navigation = navigationOf($this->actingAs($user)->get(route('profile.edit')));

    expect($navigation['home']['href'])->toBe('/front-desk')
        ->and($navigation['dashboard']['href'])->toBe('/dashboard')
        ->and(navSectionKeys($navigation))->toBe([
            'Front Office' => ['tape_chart', 'reservations', 'relocations'],
            'Rooms' => ['rooms', 'housekeeping', 'maintenance'],
            'Guests' => ['concierge_inbox'],
            'Billing' => ['folios', 'laundry'],
        ])
        ->and($navigation['sections'][2]['items'][0]['href'])->toBe("/branches/{$this->branch->id}/concierge");
});

test('cashier sees the point of sale but not the tape chart', function () {
    $user = branchStaff($this->branch, 'Cashier');

    $navigation = navigationOf($this->actingAs($user)->get(route('profile.edit')));

    expect($navigation['home']['href'])->toBe('/pos')
        ->and($navigation['dashboard']['href'])->toBe('/dashboard')
        ->and(navSectionKeys($navigation))->toBe([
            'Point of Sale' => ['pos'],
            'Billing' => ['folios'],
            'Reports' => ['reports'],
        ]);
});

test('branch gm workspace leaves out platform and integration settings', function () {
    $user = branchStaff($this->branch, 'Branch GM');

    $navigation = navigationOf($this->actingAs($user)->get(route('profile.edit')));
    $keys = collect(navSectionKeys($navigation))->flatten();

    expect($navigation['home']['href'])->toBe('/dashboard')
        ->and($navigation['dashboard']['href'])->toBe('/dashboard')
        ->and($keys)->toContain('tape_chart', 'hk_schedule', 'yield_rules', 'users')
        ->and($keys)->not->toContain('subscriptions', 'roles', 'payment_connections', 'new_branch', 'database');
});

test('a user holding two roles gets both workspaces merged without duplicates', function () {
    $user = branchStaff($this->branch, 'Laundry Attendant', 'Kitchen Staff');

    $navigation = navigationOf($this->actingAs($user)->get(route('profile.edit')));

    expect($navigation['home']['href'])->toBe('/kds')
        ->and($navigation['dashboard']['href'])->toBe('/dashboard')
        ->and(navSectionKeys($navigation))->toBe([
            'Kitchen' => ['kds', 'menu_items', 'inventory'],
            'Laundry' => ['laundry', 'rooms'],
        ]);
});

test('a custom role falls back to the permission-filtered module menu', function () {
    Role::create(['name' => 'Night Porter'])->givePermissionTo('rooms.view');
    $user = branchStaff($this->branch, 'Night Porter');

    $navigation = navigationOf($this->actingAs($user)->get(route('profile.edit')));

    expect($navigation['home']['href'])->toBe('/rooms')
        ->and($navigation['dashboard']['href'])->toBe('/dashboard')
        ->and(navSectionKeys($navigation))->toBe(['Operations' => ['rooms', 'room_types']]);
});

test('items the tenant plan does not include are hidden', function () {
    $tenant = Tenant::factory()->create();
    $branch = Branch::factory()->for($tenant)->create();
    $plan = Plan::factory()->create();
    PlanEntitlement::create([
        'plan_id' => $plan->id,
        'entitlement_key' => 'finance.folios',
        'value_type' => PlanEntitlement::TYPE_BOOLEAN,
        'value' => 'true',
    ]);
    Subscription::factory()->for($tenant)->for($plan)->create(['status' => Subscription::STATUS_ACTIVE]);
    $user = branchStaff($branch, 'Cashier');

    $navigation = navigationOf($this->actingAs($user)->get(route('profile.edit')));

    expect(navSectionKeys($navigation))->toBe([
        'Billing' => ['folios'],
        'Reports' => ['reports'],
    ])->and($navigation['home']['href'])->toBe('/folios')
        ->and($navigation['dashboard']['href'])->toBe('/dashboard');
});

test('branch-scoped items are hidden when the user has no branch', function () {
    $user = User::factory()->create(['branch_id' => null]);
    $user->assignRole('Branch GM');

    $navigation = navigationOf($this->actingAs($user)->get(route('profile.edit')));
    $keys = collect(navSectionKeys($navigation))->flatten();

    expect($keys)->toContain('tape_chart')
        ->and($keys)->not->toContain('hk_schedule', 'concierge_inbox', 'forecast');
});

test('a platform owner without a branch sees only the platform console', function () {
    $user = User::factory()->create(['branch_id' => null, 'is_global_admin' => true]);

    $navigation = navigationOf($this->actingAs($user)->get(route('profile.edit')));

    expect($navigation['mode'])->toBe('platform')
        ->and($navigation['home']['href'])->toBe('/platform/subscriptions')
        ->and($navigation['dashboard']['href'])->toBe('/platform')
        ->and(navSectionKeys($navigation))->toBe([
            'Platform' => ['platform_dashboard', 'subscriptions', 'platform_onboarding', 'platform_security', 'platform_tenants', 'platform_catalog', 'platform_reports', 'platform_integrations', 'warehouse'],
            'Access' => ['users', 'roles'],
            'System' => ['database'],
        ]);
});

test('global admin does not get branch can_switch while multi-branch property owner does', function () {
    $secondBranch = Branch::factory()->create();

    $globalAdmin = branchStaff($this->branch, 'Global Admin');
    $globalAdmin->update(['is_global_admin' => true]);
    $globalAdmin->branches()->syncWithoutDetaching([$secondBranch->id]);

    $adminBranchProp = $this->actingAs($globalAdmin)
        ->get(route('profile.edit'))
        ->assertOk()
        ->viewData('page')['props']['branch'];

    expect($adminBranchProp['can_switch'])->toBeFalse();

    $owner = branchStaff($this->branch, 'Property Owner');
    $owner->branches()->syncWithoutDetaching([$secondBranch->id]);

    $ownerBranchProp = $this->actingAs($owner)
        ->get(route('profile.edit'))
        ->assertOk()
        ->viewData('page')['props']['branch'];

    expect($ownerBranchProp['can_switch'])->toBeTrue();
});

test('a branch gm can switch when assigned more than one property', function () {
    $secondBranch = Branch::factory()
        ->for($this->branch->tenant)
        ->create();

    $singlePropertyGm = branchStaff($this->branch, 'Branch GM');

    $singleBranchProp = $this->actingAs($singlePropertyGm)
        ->get(route('profile.edit'))
        ->assertOk()
        ->viewData('page')['props']['branch'];

    expect($singleBranchProp['can_switch'])->toBeFalse()
        ->and($singleBranchProp['available'])->toHaveCount(1);

    $multiPropertyGm = branchStaff($this->branch, 'Branch GM');
    $multiPropertyGm->branches()->syncWithoutDetaching([$secondBranch->id]);

    $multiBranchProp = $this->actingAs($multiPropertyGm)
        ->get(route('profile.edit'))
        ->assertOk()
        ->viewData('page')['props']['branch'];

    expect($multiBranchProp['can_switch'])->toBeTrue()
        ->and($multiBranchProp['available'])->toHaveCount(2)
        ->and($multiBranchProp['current'])
        ->toHaveKeys(['city', 'country', 'currency_code'])
        ->and(collect($multiBranchProp['available'])->first())
        ->toHaveKeys(['id', 'name', 'code', 'city', 'country', 'currency_code']);

    // The dashboard publishes its own `branch` page prop, which shadows the
    // shared context; the shell reads `branchContext` so the switcher and
    // currency still resolve there.
    $dashboardProps = $this->actingAs($multiPropertyGm)
        ->get('/dashboard')
        ->assertOk()
        ->viewData('page')['props'];

    expect($dashboardProps['branchContext']['can_switch'])->toBeTrue()
        ->and($dashboardProps['branchContext']['current']['name'])
        ->toBe($this->branch->name);
});

test('property owner navigation excludes platform warehouse', function () {
    $owner = branchStaff($this->branch, 'Property Owner');

    $navigation = navigationOf($this->actingAs($owner)->get(route('profile.edit')));
    $keys = collect(navSectionKeys($navigation))->flatten();

    expect($keys)->toContain('portfolio', 'analytics', 'reports')
        ->and($keys)->not->toContain('warehouse');
});

test('a platform owner flag without the Global Admin role still gets a full hotel menu', function () {
    $user = User::factory()->create(['branch_id' => $this->branch->id, 'is_global_admin' => true]);

    $navigation = navigationOf($this->actingAs($user)->get(route('profile.edit')));
    $keys = collect(navSectionKeys($navigation))->flatten();

    expect($navigation['mode'])->toBe('hotel')
        ->and($keys)->toContain('tape_chart', 'roles', 'subscriptions', 'database');
});

test('a platform owner can enter the platform console and return to their property', function () {
    $user = branchStaff($this->branch, 'Global Admin');
    $user->update(['is_global_admin' => true]);

    $this->actingAs($user)
        ->post(route('platform.console.enter'))
        ->assertRedirect(route('platform.dashboard'));

    expect(navigationOf($this->get(route('profile.edit')))['mode'])->toBe('platform');

    $this->post(route('platform.console.exit'))->assertRedirect(route('dashboard'));

    $navigation = navigationOf($this->get(route('profile.edit')));

    expect($navigation['mode'])->toBe('hotel')
        ->and(navSectionKeys($navigation))->toHaveKeys(['Front Office', 'Integrations', 'Administration']);
});

test('switching property leaves the platform console', function () {
    $user = branchStaff($this->branch, 'Global Admin');
    $user->update(['is_global_admin' => true]);

    $this->actingAs($user)->post(route('platform.console.enter'));
    $this->post(route('branch.switch'), ['branch_id' => $this->branch->id]);

    expect(navigationOf($this->get(route('profile.edit')))['mode'])->toBe('hotel');
});

test('staff cannot enter the platform console', function () {
    $user = branchStaff($this->branch, 'Branch GM');

    $this->actingAs($user)->post(route('platform.console.enter'))->assertForbidden();
    $this->actingAs($user)->post(route('platform.console.exit'))->assertForbidden();
});
