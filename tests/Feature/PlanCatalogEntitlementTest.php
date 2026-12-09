<?php

use App\Models\Plan;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;

uses(RefreshDatabase::class);

it('keeps paid add-ons out of every plan and leaves only core modules and limits', function () {
    Artisan::call('db:seed', ['--class' => PlanSeeder::class]);

    $professional = Plan::query()->where('key', 'professional')->firstOrFail();
    $enterprise = Plan::query()->where('key', 'enterprise')->firstOrFail();
    $starter = Plan::query()->where('key', 'starter')->firstOrFail();

    foreach ([$starter, $professional, $enterprise] as $plan) {
        expect($plan->entitlements()->where('entitlement_key', 'pms.reservations')->value('value'))->toBe('true')
            ->and($plan->entitlements()->where('entitlement_key', 'finance.folios')->value('value'))->toBe('true')
            ->and($plan->entitlements()->where('entitlement_key', 'api.public')->exists())->toBeFalse()
            ->and($plan->entitlements()->where('entitlement_key', 'channels.concierge')->exists())->toBeFalse()
            ->and($plan->entitlements()->where('entitlement_key', 'pos.sales')->exists())->toBeFalse();
    }

    expect($professional->entitlements()->where('entitlement_key', 'limits.api.keys.max')->value('value'))->toBe('5')
        ->and($professional->entitlements()->where('entitlement_key', 'limits.api.daily_calls')->value('value'))->toBe('10000')
        ->and($enterprise->entitlements()->where('entitlement_key', 'limits.api.keys.max')->value('value'))->toBe('25')
        ->and($enterprise->entitlements()->where('entitlement_key', 'limits.api.daily_calls')->value('value'))->toBe('100000');
});

it('publishes a version and monthly/annual prices per priced plan', function () {
    Artisan::call('db:seed', ['--class' => PlanSeeder::class]);

    $discountBp = config()->integer('billing.annual_discount_basis_points', 1500);

    foreach (['starter', 'growth', 'professional'] as $key) {
        $plan = Plan::query()->where('key', $key)->firstOrFail();
        $version = $plan->versions()->where('status', 'published')->orderByDesc('version')->first();

        expect($version)->not->toBeNull()
            ->and($version->features()->where('entitlement_key', 'pms.reservations')->exists())->toBeTrue();

        $monthly = $version->prices()->where('interval', 'monthly')->where('status', 'published')->first();
        $annual = $version->prices()->where('interval', 'annual')->where('status', 'published')->first();

        expect((int) $monthly?->amount_minor)->toBe($plan->monthly_price_minor)
            ->and((int) $annual?->amount_minor)->toBe((int) round($plan->monthly_price_minor * 12 * (1 - $discountBp / 10000)));
    }

    $enterprise = Plan::query()->where('key', 'enterprise')->firstOrFail();
    $enterpriseVersion = $enterprise->versions()->where('status', 'published')->first();

    expect($enterpriseVersion)->not->toBeNull()
        ->and($enterpriseVersion->prices()->count())->toBe(0);
});
