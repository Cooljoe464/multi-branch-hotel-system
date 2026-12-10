<?php

use App\Models\Addon;
use App\Models\AddonFeature;
use App\Models\Branch;
use App\Models\Module;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

/**
 * A branch user who can issue mobile keys and manage billing, without the locks add-on.
 *
 * @return array{0: Addon, 1: Branch, 2: User}
 */
function locksUpsellTenant(): array
{
    $module = Module::create(['key' => 'locks', 'name' => 'Locks', 'billing_kind' => 'addon', 'is_active' => true]);
    $addon = Addon::create(['key' => 'locks', 'name' => 'Smart Locks', 'module_id' => $module->id, 'is_active' => true]);
    AddonFeature::create(['addon_id' => $addon->id, 'entitlement_key' => 'locks.issue', 'value_type' => 'boolean', 'value' => 'true']);

    $tenant = Tenant::factory()->create();
    $branch = Branch::factory()->for($tenant)->create();

    // A branch with a subscription that does not include the locks add-on.
    $plan = Plan::factory()->create(['key' => 'starter', 'name' => 'Starter']);
    Subscription::factory()->for($tenant)->for($plan)->create(['branch_id' => $branch->id]);

    $user = User::factory()->create(['branch_id' => $branch->id]);
    $user->assignRole('Property Owner');
    $user->givePermissionTo('door_lock.issue_mobile_key');
    $user->branches()->syncWithoutDetaching([$branch->id]);

    return [$addon, $branch, $user];
}

test('a JSON request for a missing entitlement returns upgrade_url pointing at the add-on', function () {
    [$addon, $branch, $user] = locksUpsellTenant();

    $this->actingAs($user)
        ->postJson("/branches/{$branch->id}/mobile-keys", ['room_id' => 1])
        ->assertForbidden()
        ->assertJsonPath('entitlement', 'locks.issue')
        ->assertJsonPath('upgrade_url', route('billing.index', ['addon' => $addon->key]));
});

test('a browser request from a billing manager is redirected to the add-on on the billing page', function () {
    [$addon, $branch, $user] = locksUpsellTenant();

    $this->actingAs($user)
        ->post("/branches/{$branch->id}/mobile-keys", ['room_id' => 1])
        ->assertRedirect(route('billing.index', ['addon' => $addon->key]));
});
