<?php

use App\Models\Addon;
use App\Models\AddonPrice;
use App\Models\Module;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Services\BillingService;
use App\Services\Feature\PricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function annualTestPlan(): Plan
{
    return Plan::factory()->create([
        'key' => 'growth',
        'name' => 'Growth',
        'monthly_price_minor' => 1_000_000,
        'annual_price_minor' => 10_200_000,
        'currency' => 'NGN',
    ]);
}

function annualTestSubscription(Plan $plan): Subscription
{
    $tenant = Tenant::factory()->create();

    return Subscription::factory()
        ->for($tenant)
        ->for($plan)
        ->create(['billing_cycle' => 'annual', 'current_period_ends_at' => now()->addMonths(6)->endOfMonth()]);
}

function annualTestAddon(): Addon
{
    $module = Module::create(['key' => 'locks', 'name' => 'Locks', 'billing_kind' => 'addon', 'is_active' => true]);

    $addon = Addon::create(['key' => 'locks', 'name' => 'Smart Locks', 'module_id' => $module->id, 'is_active' => true]);

    AddonPrice::create([
        'addon_id' => $addon->id,
        'amount_minor' => 1_000_000,
        'currency' => 'NGN',
        'interval' => 'monthly',
        'status' => 'published',
        'effective_from' => now()->toDateString(),
    ]);
    AddonPrice::create([
        'addon_id' => $addon->id,
        'amount_minor' => 10_200_000,
        'currency' => 'NGN',
        'interval' => 'annual',
        'status' => 'published',
        'effective_from' => now()->toDateString(),
    ]);

    return $addon;
}

test('an annual plan price is twelve monthly payments less the configured discount', function () {
    $subscription = annualTestSubscription(annualTestPlan());

    $resolved = app(BillingService::class)->resolveBasePrice($subscription);

    expect($resolved['amount_minor'])->toBe(10_200_000)
        ->and($resolved['cycle'])->toBe('annual');
});

test('an annual add-on price follows the same discount', function () {
    $addon = annualTestAddon();
    $pricing = app(PricingService::class);

    $monthly = $pricing->priceForAddon($addon->id, now(), 'NGN', 'monthly');
    $annual = $pricing->priceForAddon($addon->id, now(), 'NGN', 'annual');

    expect($monthly->amount_minor)->toBe(1_000_000)
        ->and($annual->amount_minor)->toBe(10_200_000);
});
