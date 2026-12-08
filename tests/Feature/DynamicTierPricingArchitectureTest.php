<?php

use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\PlanVersion;
use App\Models\PlanVersionFeature;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Services\BillingService;
use App\Services\EntitlementService;
use App\Services\Platform\CatalogService;
use App\Services\SubscriptionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(RefreshDatabase::class);

function globalAdminWithMfa(TestCase $test): User
{
    $test->seed(RoleSeeder::class);

    $user = User::factory()->create([
        'is_global_admin' => true,
        'two_factor_confirmed_at' => now(),
        'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
    ]);
    $user->assignRole('Catalog Manager');

    return $user;
}

it('rolls out new version entitlements to active subscribers without changing their pinned price', function (): void {
    $admin = globalAdminWithMfa($this);
    $catalog = app(CatalogService::class);
    $entitlements = app(EntitlementService::class);

    $plan = Plan::factory()->create([
        'key' => 'plus',
        'name' => 'Plus',
        'currency' => 'NGN',
        'is_active' => true,
    ]);

    $v1 = PlanVersion::create([
        'plan_id' => $plan->id,
        'version' => 1,
        'key' => $plan->key,
        'name' => $plan->name,
        'sort_order' => 10,
        'monthly_price_minor' => 2_000_000,
        'currency' => 'NGN',
        'status' => PlanVersion::STATUS_PUBLISHED,
        'published_at' => now()->subDays(10),
    ]);

    PlanVersionFeature::create([
        'plan_version_id' => $v1->id,
        'entitlement_key' => 'limits.rooms',
        'value_type' => 'integer_limit',
        'value' => '20',
        'sort_order' => 0,
    ]);

    $priceV1 = PlanPrice::create([
        'plan_version_id' => $v1->id,
        'amount_minor' => 2_000_000,
        'currency' => 'NGN',
        'interval' => 'monthly',
        'effective_from' => now()->subDays(10)->toDateString(),
        'status' => 'published',
    ]);

    $tenant = Tenant::factory()->create(['status' => Tenant::STATUS_ACTIVE]);
    $subscription = Subscription::factory()->create([
        'tenant_id' => $tenant->id,
        'plan_id' => $plan->id,
        'plan_version_id' => $v1->id,
        'plan_price_id' => $priceV1->id,
        'status' => Subscription::STATUS_ACTIVE,
    ]);

    expect($entitlements->limit($tenant->id, 'limits.rooms'))->toBe(20);

    // Draft and publish v2 with doubled room limit
    $v2 = $catalog->draftPlanVersion($plan, $admin, 'Double room limit for Plus');
    $catalog->syncPlanVersionFeatures($v2, [
        ['entitlement_key' => 'limits.rooms', 'value_type' => 'integer_limit', 'value' => '40'],
    ], $admin, 'Double room limit');
    $catalog->publishVersion($v2, $admin, 'Publish v2');

    // Roll out via controller endpoint
    $this->actingAs($admin)
        ->withSession(['auth.mfa_verified_at' => now()->timestamp])
        ->post("/platform/catalog/plan-versions/{$v2->id}/rollout", [
            'reason' => 'Instant entitlement rollout',
        ])
        ->assertRedirect();

    $subscription->refresh();

    expect($subscription->plan_version_id)->toBe($v2->id)
        ->and($subscription->plan_price_id)->toBe($priceV1->id)
        ->and($entitlements->limit($tenant->id, 'limits.rooms'))->toBe(40);
});

it('grandfathers existing subscribers on old PlanPrice while routing new signups to the new PlanPrice', function (): void {
    $admin = globalAdminWithMfa($this);
    $catalog = app(CatalogService::class);
    $subscriptions = app(SubscriptionService::class);
    $billing = app(BillingService::class);

    $plan = Plan::factory()->create([
        'key' => 'pro',
        'name' => 'Pro',
        'currency' => 'NGN',
        'is_active' => true,
    ]);

    $v1 = PlanVersion::create([
        'plan_id' => $plan->id,
        'version' => 1,
        'key' => $plan->key,
        'name' => $plan->name,
        'sort_order' => 20,
        'monthly_price_minor' => 2_000_000,
        'currency' => 'NGN',
        'status' => PlanVersion::STATUS_PUBLISHED,
        'published_at' => now()->subMonth(),
    ]);

    $oldPrice = $catalog->setPlanPrice($v1, [
        'amount_minor' => 2_000_000,
        'currency' => 'NGN',
        'interval' => 'monthly',
        'effective_from' => now()->subMonth()->toDateString(),
    ], $admin, 'Initial launch price');

    $existingTenant = Tenant::factory()->create(['status' => Tenant::STATUS_ACTIVE]);
    $existingSub = $subscriptions->assignPlan($existingTenant, $plan->id, $admin->id, 'Initial signup');
    $existingSub->update(['status' => Subscription::STATUS_ACTIVE]);

    expect($existingSub->plan_price_id)->toBe($oldPrice->id);

    // Raise price to 2,500,000 minor for new signups
    $newPrice = $catalog->setPlanPrice($v1, [
        'amount_minor' => 2_500_000,
        'currency' => 'NGN',
        'interval' => 'monthly',
        'effective_from' => now()->toDateString(),
    ], $admin, 'Price increase for new signups');

    $newTenant = Tenant::factory()->create(['status' => Tenant::STATUS_ACTIVE]);
    $newSub = $subscriptions->assignPlan($newTenant, $plan->id, $admin->id, 'New signup');
    $newSub->update(['status' => Subscription::STATUS_ACTIVE]);

    expect($newSub->plan_price_id)->toBe($newPrice->id)
        ->and($existingSub->fresh()->plan_price_id)->toBe($oldPrice->id);

    $existingInvoice = $billing->generateInvoice($existingSub->fresh(), now());
    $newInvoice = $billing->generateInvoice($newSub->fresh(), now());

    expect($existingInvoice?->subtotal_minor)->toBe(2_000_000)
        ->and($newInvoice?->subtotal_minor)->toBe(2_500_000);

    // Explicit price migration moves grandfathered subscriber to new price
    $migrated = $catalog->migrateSubscribersToPrice($oldPrice, $newPrice, $admin, 'Notice period elapsed');

    expect($migrated)->toBe(1)
        ->and($existingSub->fresh()->plan_price_id)->toBe($newPrice->id);
});

it('retires a plan for new signups while keeping grandfathered subscribers billing and entitled', function (): void {
    $admin = globalAdminWithMfa($this);
    $subscriptions = app(SubscriptionService::class);
    $billing = app(BillingService::class);
    $entitlements = app(EntitlementService::class);

    $plan = Plan::factory()->create([
        'key' => 'legacy-starter',
        'name' => 'Legacy Starter',
        'currency' => 'NGN',
        'is_active' => true,
    ]);

    $v1 = PlanVersion::create([
        'plan_id' => $plan->id,
        'version' => 1,
        'key' => $plan->key,
        'name' => $plan->name,
        'sort_order' => 5,
        'monthly_price_minor' => 1_500_000,
        'currency' => 'NGN',
        'status' => PlanVersion::STATUS_PUBLISHED,
        'published_at' => now()->subMonth(),
    ]);

    PlanVersionFeature::create([
        'plan_version_id' => $v1->id,
        'entitlement_key' => 'pms.front_desk',
        'value_type' => 'boolean',
        'value' => 'true',
        'sort_order' => 0,
    ]);

    $price = PlanPrice::create([
        'plan_version_id' => $v1->id,
        'amount_minor' => 1_500_000,
        'currency' => 'NGN',
        'interval' => 'monthly',
        'effective_from' => now()->subMonth()->toDateString(),
        'status' => 'published',
    ]);

    $grandfatheredTenant = Tenant::factory()->create(['status' => Tenant::STATUS_ACTIVE]);
    $sub = Subscription::factory()->create([
        'tenant_id' => $grandfatheredTenant->id,
        'plan_id' => $plan->id,
        'plan_version_id' => $v1->id,
        'plan_price_id' => $price->id,
        'status' => Subscription::STATUS_ACTIVE,
    ]);

    $this->actingAs($admin)
        ->withSession(['auth.mfa_verified_at' => now()->timestamp])
        ->post("/platform/catalog/plans/{$plan->id}/retire", [
            'reason' => 'Replaced by Plus tier',
        ])
        ->assertRedirect();

    expect($plan->fresh()->is_active)->toBeFalse();

    // New tenant cannot start a trial on the retired plan
    $newTenant = Tenant::factory()->create();
    expect($subscriptions->startTrial($newTenant, 'legacy-starter'))->toBeNull();

    // Grandfathered tenant keeps entitlements and continues billing
    expect($entitlements->allows($grandfatheredTenant->id, 'pms.front_desk'))->toBeTrue();
    $invoice = $billing->generateInvoice($sub, now());
    expect($invoice?->subtotal_minor)->toBe(1_500_000);
});

it('prorates mid-cycle upgrades and schedules downgrades for end of billing cycle', function (): void {
    $admin = globalAdminWithMfa($this);
    $subscriptions = app(SubscriptionService::class);
    $billing = app(BillingService::class);
    $entitlements = app(EntitlementService::class);

    $plus = Plan::factory()->create(['key' => 'plus', 'name' => 'Plus', 'currency' => 'NGN', 'is_active' => true]);
    $plusV1 = PlanVersion::create([
        'plan_id' => $plus->id,
        'version' => 1,
        'key' => $plus->key,
        'name' => $plus->name,
        'sort_order' => 10,
        'monthly_price_minor' => 2_000_000,
        'currency' => 'NGN',
        'status' => PlanVersion::STATUS_PUBLISHED,
        'published_at' => now()->subMonth(),
    ]);
    PlanVersionFeature::create([
        'plan_version_id' => $plusV1->id,
        'entitlement_key' => 'ai.concierge',
        'value_type' => 'boolean',
        'value' => 'false',
        'sort_order' => 0,
    ]);
    $plusPrice = PlanPrice::create([
        'plan_version_id' => $plusV1->id,
        'amount_minor' => 2_000_000,
        'currency' => 'NGN',
        'interval' => 'monthly',
        'effective_from' => now()->subMonth()->toDateString(),
        'status' => 'published',
    ]);

    $pro = Plan::factory()->create(['key' => 'pro', 'name' => 'Pro', 'currency' => 'NGN', 'is_active' => true]);
    $proV1 = PlanVersion::create([
        'plan_id' => $pro->id,
        'version' => 1,
        'key' => $pro->key,
        'name' => $pro->name,
        'sort_order' => 20,
        'monthly_price_minor' => 5_000_000,
        'currency' => 'NGN',
        'status' => PlanVersion::STATUS_PUBLISHED,
        'published_at' => now()->subMonth(),
    ]);
    PlanVersionFeature::create([
        'plan_version_id' => $proV1->id,
        'entitlement_key' => 'ai.concierge',
        'value_type' => 'boolean',
        'value' => 'true',
        'sort_order' => 0,
    ]);
    $proPrice = PlanPrice::create([
        'plan_version_id' => $proV1->id,
        'amount_minor' => 5_000_000,
        'currency' => 'NGN',
        'interval' => 'monthly',
        'effective_from' => now()->subMonth()->toDateString(),
        'status' => 'published',
    ]);

    $tenant = Tenant::factory()->create(['status' => Tenant::STATUS_ACTIVE]);
    $periodEnd = now()->endOfMonth();
    $subscription = Subscription::factory()->create([
        'tenant_id' => $tenant->id,
        'plan_id' => $plus->id,
        'plan_version_id' => $plusV1->id,
        'plan_price_id' => $plusPrice->id,
        'status' => Subscription::STATUS_ACTIVE,
        'current_period_ends_at' => $periodEnd,
    ]);

    // Mid-cycle upgrade quote: credits unused Plus days and charges Pro net difference
    $periodStart = now()->startOfMonth();
    $midMonth = $periodStart->copy()->addDays(15);
    $quote = $billing->quotePlanChange($subscription, $pro, $periodStart, $periodEnd, $midMonth, $proPrice);

    expect($quote['old_credit_minor'])->toBeGreaterThan(0)
        ->and($quote['new_charge_minor'])->toBeGreaterThan($quote['old_credit_minor'])
        ->and($quote['amount_minor'])->toBe($quote['new_charge_minor'] - $quote['old_credit_minor']);

    // Perform immediate upgrade
    $subscriptions->assignPlan($tenant, $pro->id, $admin->id, 'Upgrade to Pro', 'immediate');

    expect($subscription->fresh()->plan_id)->toBe($pro->id)
        ->and($subscription->fresh()->plan_price_id)->toBe($proPrice->id)
        ->and($entitlements->allows($tenant->id, 'ai.concierge'))->toBeTrue();

    // Schedule downgrade back to Plus at end of billing cycle
    $subscriptions->assignPlan($tenant, $plus->id, $admin->id, 'Downgrade at renewal', 'end_of_cycle');

    $afterSchedule = $subscription->fresh();
    expect($afterSchedule->plan_id)->toBe($pro->id)
        ->and($afterSchedule->scheduled_plan_id)->toBe($plus->id)
        ->and($entitlements->allows($tenant->id, 'ai.concierge'))->toBeTrue();

    // Simulate period end reached and apply scheduled changes
    $afterSchedule->update(['scheduled_change_at' => now()->subMinute()]);
    $applied = $subscriptions->applyScheduledChanges();

    $afterApply = $subscription->fresh();
    expect($applied)->toBe(1)
        ->and($afterApply->plan_id)->toBe($plus->id)
        ->and($afterApply->plan_version_id)->toBe($plusV1->id)
        ->and($afterApply->plan_price_id)->toBe($plusPrice->id)
        ->and($afterApply->scheduled_plan_id)->toBeNull()
        ->and($entitlements->allows($tenant->id, 'ai.concierge'))->toBeFalse();
});
