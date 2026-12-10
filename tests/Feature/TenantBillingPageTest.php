<?php

use App\Models\Branch;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Services\BillingService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

uses(RefreshDatabase::class);

/**
 * @return array{tenant: Tenant, branch: Branch, plan: Plan, subscription: Subscription, user: User}
 */
function billingTenantWithSubscription(TestCase $test): array
{
    $test->seed(RoleSeeder::class);

    $tenant = Tenant::factory()->create();
    $branch = Branch::factory()->for($tenant)->create();
    $plan = Plan::factory()->create([
        'key' => 'growth',
        'name' => 'Growth',
        'monthly_price_minor' => 5_000_000,
        'currency' => 'NGN',
    ]);

    $subscription = Subscription::factory()
        ->for($tenant)
        ->for($plan)
        ->create(['branch_id' => $branch->id, 'status' => Subscription::STATUS_ACTIVE]);

    $user = User::factory()->create(['branch_id' => $branch->id]);
    $user->assignRole('Property Owner');
    $user->branches()->syncWithoutDetaching([$branch->id]);

    return compact('tenant', 'branch', 'plan', 'subscription', 'user');
}

test('renders the billing page for a tenant with a plan and invoice', function () {
    ['branch' => $branch, 'user' => $user, 'subscription' => $subscription] = billingTenantWithSubscription($this);

    app(BillingService::class)->generateInvoice($subscription, now());

    $this->actingAs($user)->get('/billing')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('billing/Index')
            ->where('subscription.plan.key', 'growth')
            ->where('invoices.0.number', 'HOS-202612-'.$subscription->id)
            ->where('limits.0.key', 'limits.rooms.max'));
});

test('forbids a user without the billing view permission from the billing page', function () {
    ['branch' => $branch] = billingTenantWithSubscription($this);

    $user = User::factory()->create(['branch_id' => $branch->id]);
    $user->branches()->syncWithoutDetaching([$branch->id]);

    $this->actingAs($user)->get('/billing')->assertForbidden();
});
