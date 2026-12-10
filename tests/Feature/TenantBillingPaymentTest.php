<?php

use App\Models\BillingInvoice;
use App\Models\BillingPaymentIntent;
use App\Models\Branch;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Services\BillingService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

/**
 * @return array{branch: Branch, user: User, subscription: Subscription, invoice: BillingInvoice}
 */
function billingPaymentTenant(): array
{
    $tenant = Tenant::factory()->create();
    $branch = Branch::factory()->for($tenant)->create();
    $plan = Plan::factory()->create(['key' => 'growth', 'name' => 'Growth', 'monthly_price_minor' => 5_000_000, 'currency' => 'NGN']);

    $subscription = Subscription::factory()
        ->for($tenant)
        ->for($plan)
        ->create(['branch_id' => $branch->id, 'status' => Subscription::STATUS_ACTIVE]);

    $invoice = app(BillingService::class)->generateInvoice($subscription, now());

    $user = User::factory()->create(['branch_id' => $branch->id]);
    $user->assignRole('Property Owner');
    $user->branches()->syncWithoutDetaching([$branch->id]);

    return compact('tenant', 'branch', 'subscription', 'invoice', 'user');
}

test('checkout is refused when no online provider is configured', function () {
    ['invoice' => $invoice, 'user' => $user] = billingPaymentTenant();

    $this->actingAs($user)->post("/billing/invoices/{$invoice->id}/checkout", ['provider' => 'paystack'])
        ->assertRedirect()
        ->assertSessionHasErrors('payment');

    expect(BillingPaymentIntent::query()->count())->toBe(0);
});

test('a tenant can start a paystack checkout and the callback settles the invoice', function () {
    config(['services.paystack.secret_key' => 'sk_test_platform']);
    ['invoice' => $invoice, 'user' => $user] = billingPaymentTenant();

    Http::fake([
        'api.paystack.co/transaction/initialize' => Http::response(['data' => [
            'authorization_url' => 'https://paystack.example/checkout',
            'access_code' => 'AC-1',
        ]]),
        'api.paystack.co/transaction/verify/*' => Http::response(['data' => [
            'status' => 'success',
            'amount' => $invoice->total_minor,
            'currency' => 'NGN',
        ]]),
    ]);

    $this->actingAs($user)->post("/billing/invoices/{$invoice->id}/checkout", ['provider' => 'paystack'])
        ->assertRedirect('https://paystack.example/checkout');

    $intent = BillingPaymentIntent::query()->where('billing_invoice_id', $invoice->id)->first();

    expect($intent)->not->toBeNull()
        ->and($intent->checkout_url)->toBe('https://paystack.example/checkout')
        ->and($intent->status)->toBe(BillingPaymentIntent::STATUS_PENDING);

    $this->actingAs($user)->get('/billing/payments/callback?reference='.$intent->reference)
        ->assertRedirect(route('billing.index'));

    expect($intent->fresh()->status)->toBe(BillingPaymentIntent::STATUS_PAID)
        ->and($invoice->fresh()->status)->toBe(BillingInvoice::STATUS_PAID);
});

test('a tenant can start a flutterwave checkout and the callback settles the invoice', function () {
    config(['services.flutterwave.secret_key' => 'flw_test_platform']);
    ['invoice' => $invoice, 'user' => $user] = billingPaymentTenant();

    Http::fake([
        'api.flutterwave.com/v3/payments' => Http::response(['data' => ['link' => 'https://flutterwave.example/checkout']]),
        'api.flutterwave.com/v3/transactions/verify_by_reference*' => Http::response(['data' => [
            'status' => 'successful',
            'amount' => $invoice->total_minor / 100,
            'currency' => 'NGN',
        ]]),
    ]);

    $this->actingAs($user)->post("/billing/invoices/{$invoice->id}/checkout", ['provider' => 'flutterwave'])
        ->assertRedirect('https://flutterwave.example/checkout');

    $intent = BillingPaymentIntent::query()->where('billing_invoice_id', $invoice->id)->first();

    expect($intent)->not->toBeNull()
        ->and($intent->checkout_url)->toBe('https://flutterwave.example/checkout')
        ->and($intent->status)->toBe(BillingPaymentIntent::STATUS_PENDING);

    $this->actingAs($user)->get('/billing/payments/callback?reference='.$intent->reference)
        ->assertRedirect(route('billing.index'));

    expect($intent->fresh()->status)->toBe(BillingPaymentIntent::STATUS_PAID)
        ->and($invoice->fresh()->status)->toBe(BillingInvoice::STATUS_PAID);
});
