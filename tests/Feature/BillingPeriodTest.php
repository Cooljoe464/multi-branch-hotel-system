<?php

use App\Models\BillingInvoice;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Services\BillingService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function periodSubscription(Plan $plan, array $attributes = []): Subscription
{
    $tenant = Tenant::factory()->create();

    return Subscription::factory()
        ->for($tenant)
        ->for($plan)
        ->create($attributes);
}

test('a monthly subscription period runs from the first of the month to its end', function () {
    $plan = Plan::factory()->create(['monthly_price_minor' => 1_000_000]);
    $subscription = periodSubscription($plan, ['current_period_ends_at' => now()->endOfMonth()]);

    expect($subscription->periodStart()->toDateString())->toBe(now()->startOfMonth()->toDateString())
        ->and($subscription->periodEndsAt()->toDateString())->toBe(now()->endOfMonth()->toDateString());
});

test('an annual subscription period spans twelve months', function () {
    $plan = Plan::factory()->create(['monthly_price_minor' => 1_000_000, 'annual_price_minor' => 10_200_000]);
    $subscription = periodSubscription($plan, [
        'billing_cycle' => 'annual',
        'current_period_ends_at' => now()->addMonths(6)->endOfMonth(),
    ]);

    expect((int) $subscription->periodStart()->diffInMonths($subscription->periodEndsAt()))->toBe(11)
        ->and($subscription->periodStart()->toDateString())->toBe(
            $subscription->periodEndsAt()
                ->copy()
                ->subMonthsNoOverflow(12)
                ->addDay()
                ->toDateString()
        );
});

test('generateInvoice bills the open annual period once and is idempotent', function () {
    $plan = Plan::factory()->create(['monthly_price_minor' => 1_000_000, 'annual_price_minor' => 10_200_000]);
    $subscription = periodSubscription($plan, [
        'billing_cycle' => 'annual',
        'current_period_ends_at' => now()->addMonths(6)->endOfMonth(),
    ]);

    $service = app(BillingService::class);
    $invoice = $service->generateInvoice($subscription, now());
    $again = $service->generateInvoice($subscription, now());

    expect($invoice)->not->toBeNull()
        ->and($again->id)->toBe($invoice->id)
        ->and($invoice->period_start->toDateString())->toBe($subscription->periodStart()->toDateString())
        ->and($invoice->period_end->toDateString())->toBe($subscription->periodEndsAt()->toDateString())
        ->and(BillingInvoice::query()->count())->toBe(1);
});

test('once an annual period has ended, the next generateInvoice opens the following twelve-month period', function () {
    $plan = Plan::factory()->create(['monthly_price_minor' => 1_000_000, 'annual_price_minor' => 10_200_000]);
    $subscription = periodSubscription($plan, [
        'billing_cycle' => 'annual',
        'current_period_ends_at' => now()->subDay(),
    ]);

    $service = app(BillingService::class);
    $invoice = $service->generateInvoice($subscription, now());

    expect($invoice)->not->toBeNull()
        ->and($invoice->period_start->toDateString())->toBe(now()->toDateString())
        ->and((int) $invoice->period_start->diffInMonths($invoice->period_end))->toBe(11)
        ->and(BillingInvoice::query()->count())->toBe(1);
});
