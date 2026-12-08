<?php

use App\Models\Credit;
use App\Models\Tenant;
use App\Services\CreditService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('issues a credit against a tenant and reports its availability', function () {
    $tenant = Tenant::factory()->create();
    $credit = app(CreditService::class)->issue($tenant, 'pos.sales', 5_000_000, 'goodwill_refund');

    expect($credit->status)->toBe(Credit::STATUS_AVAILABLE)
        ->and(app(CreditService::class)->available($tenant))->toBe(5_000_000)
        ->and(app(CreditService::class)->available($tenant, 'wifi.vouchers'))->toBe(0);
});

test('consumes credit across the oldest available grants first', function () {
    $tenant = Tenant::factory()->create();
    $first = app(CreditService::class)->issue($tenant, 'pos.sales', 2_000_000, 'goodwill_refund');
    $second = app(CreditService::class)->issue($tenant, 'pos.sales', 3_000_000, 'overage_rebate');

    expect(app(CreditService::class)->consume($tenant, 'pos.sales', 4_000_000))->toBe(4_000_000)
        ->and($first->fresh()->amount_minor)->toBe(0)
        ->and($first->fresh()->status)->toBe(Credit::STATUS_CONSUMED)
        ->and($second->fresh()->amount_minor)->toBe(1_000_000)
        ->and($second->fresh()->status)->toBe(Credit::STATUS_AVAILABLE);
});

test('an expired credit is not available', function () {
    $tenant = Tenant::factory()->create();
    app(CreditService::class)->issue($tenant, 'pos.sales', 1_000_000, 'goodwill_refund', now()->subDay());

    expect(app(CreditService::class)->available($tenant))->toBe(0);
});
