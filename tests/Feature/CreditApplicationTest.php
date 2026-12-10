<?php

use App\Models\BillingInvoice;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Services\BillingService;
use App\Services\CreditService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('account credits reduce the invoice total and a zero total is auto-paid', function () {
    $plan = Plan::factory()->create(['key' => 'growth', 'name' => 'Growth', 'monthly_price_minor' => 1_000_000, 'currency' => 'NGN']);
    $tenant = Tenant::factory()->create();

    $subscription = Subscription::factory()
        ->for($tenant)
        ->for($plan)
        ->create(['status' => Subscription::STATUS_ACTIVE]);

    app(CreditService::class)->issue($tenant, '', 1_000_000, 'goodwill_refund');

    $invoice = app(BillingService::class)->generateInvoice($subscription, now());

    expect($invoice)->not->toBeNull()
        ->and($invoice->total_minor)->toBe(0)
        ->and($invoice->status)->toBe(BillingInvoice::STATUS_PAID)
        ->and($invoice->paid_at)->not->toBeNull()
        ->and($invoice->payment_reference)->toBe('ACCOUNT-CREDIT');
});

test('credits partially covering the invoice leave the remainder billed', function () {
    $plan = Plan::factory()->create(['key' => 'growth', 'name' => 'Growth', 'monthly_price_minor' => 1_000_000, 'currency' => 'NGN']);
    $tenant = Tenant::factory()->create();

    $subscription = Subscription::factory()
        ->for($tenant)
        ->for($plan)
        ->create(['status' => Subscription::STATUS_ACTIVE]);

    app(CreditService::class)->issue($tenant, '', 400_000, 'goodwill_refund');

    $invoice = app(BillingService::class)->generateInvoice($subscription, now());

    expect($invoice->subtotal_minor)->toBe(600_000)
        ->and($invoice->total_minor)->toBe(600_000 + intdiv(600_000 * 750 + 5000, 10000))
        ->and($invoice->status)->toBe(BillingInvoice::STATUS_ISSUED);
});
