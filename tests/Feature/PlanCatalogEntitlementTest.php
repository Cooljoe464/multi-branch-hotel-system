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
