<?php

use App\Models\BillingInvoice;
use App\Models\Branch;
use App\Models\Plan;
use App\Models\PlanEntitlement;
use App\Models\Room;
use App\Models\Subscription;
use App\Models\SubscriptionItem;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

/**
 * @return array{branch: Branch, user: User, subscription: Subscription, low: Plan, high: Plan}
 */
function planChangeTenant(bool $startHigh = false): array
{
    $tenant = Tenant::factory()->create();
    $branch = Branch::factory()->for($tenant)->create();

    $low = Plan::factory()->create(['key' => 'starter', 'name' => 'Starter', 'monthly_price_minor' => 1_000_000, 'currency' => 'NGN']);
    $high = Plan::factory()->create(['key' => 'growth', 'name' => 'Growth', 'monthly_price_minor' => 5_000_000, 'currency' => 'NGN']);

    $subscription = Subscription::factory()
        ->for($tenant)
        ->for($startHigh ? $high : $low)
        ->create(['branch_id' => $branch->id, 'status' => Subscription::STATUS_ACTIVE]);

    $user = User::factory()->create(['branch_id' => $branch->id]);
    $user->assignRole('Property Owner');
    $user->branches()->syncWithoutDetaching([$branch->id]);

    return compact('tenant', 'branch', 'low', 'high', 'subscription', 'user');
}

test('an immediate plan upgrade switches the plan and issues a prorated invoice', function () {
    config(['billing.self_service' => true]);
    ['branch' => $branch, 'user' => $user, 'high' => $high] = planChangeTenant();

    $this->actingAs($user)->post('/billing/plan', ['plan_id' => $high->id, 'timing' => 'immediate'])
        ->assertRedirect()
        ->assertSessionHas('success');

    $subscription = Subscription::query()->where('branch_id', $branch->id)->first();

    expect($subscription->plan_id)->toBe($high->id)
        ->and(SubscriptionItem::query()->where('subscription_id', $subscription->id)->where('entitlement_key', $high->key)->exists())->toBeTrue()
        ->and(BillingInvoice::query()->where('number', 'like', '%PLAN-'.$high->id.'%')->exists())->toBeTrue();
});

test('a plan downgrade is scheduled for the end of the period and can be cancelled', function () {
    config(['billing.self_service' => true]);
    ['branch' => $branch, 'user' => $user, 'low' => $low] = planChangeTenant(true);

    $this->actingAs($user)->post('/billing/plan', ['plan_id' => $low->id, 'timing' => 'end_of_cycle'])
        ->assertRedirect()
        ->assertSessionHas('success');

    $subscription = Subscription::query()->where('branch_id', $branch->id)->first();

    expect($subscription->scheduled_plan_id)->toBe($low->id)
        ->and(BillingInvoice::query()->where('number', 'like', 'PLAN-')->count())->toBe(0);

    $this->actingAs($user)->delete('/billing/plan/scheduled')->assertRedirect()->assertSessionHas('success');

    $subscription->refresh();

    expect($subscription->scheduled_plan_id)->toBeNull();
});

test('plan changes are refused while self-service billing is disabled', function () {
    ['branch' => $branch, 'user' => $user] = planChangeTenant();

    $this->actingAs($user)->post('/billing/plan', ['plan_id' => $branch->subscription->plan_id, 'timing' => 'immediate'])->assertForbidden();
});

test('enterprise plans are refused', function () {
    config(['billing.self_service' => true]);
    ['branch' => $branch, 'user' => $user] = planChangeTenant();

    $enterprise = Plan::factory()->create(['key' => 'enterprise', 'name' => 'Enterprise', 'is_enterprise' => true, 'monthly_price_minor' => 50_000_000, 'currency' => 'NGN']);

    $this->actingAs($user)->post('/billing/plan', ['plan_id' => $enterprise->id, 'timing' => 'immediate'])
        ->assertRedirect()
        ->assertSessionHasErrors('plan');
});

test('a plan the branch rooms exceed is refused', function () {
    config(['billing.self_service' => true]);
    ['branch' => $branch, 'user' => $user, 'high' => $high] = planChangeTenant();

    PlanEntitlement::create(['plan_id' => $high->id, 'entitlement_key' => 'limits.rooms.max', 'value_type' => 'integer_limit', 'value' => '1']);
    Room::factory()->count(2)->forBranch($branch->id)->create();

    $this->actingAs($user)->post('/billing/plan', ['plan_id' => $high->id, 'timing' => 'immediate'])
        ->assertRedirect()
        ->assertSessionHasErrors('plan');
});

test('requesting the plan the branch already runs is refused', function () {
    config(['billing.self_service' => true]);
    ['branch' => $branch, 'user' => $user, 'low' => $low] = planChangeTenant();

    $this->actingAs($user)->post('/billing/plan', ['plan_id' => $low->id, 'timing' => 'immediate'])
        ->assertRedirect()
        ->assertSessionHasErrors('plan');
});
