<?php

use App\Models\BillingInvoice;
use App\Models\BillingPaymentIntent;
use App\Models\Branch;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Services\BillingService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * A tenant subscription invoice plus a pending platform payment intent.
 *
 * @return array{0: BillingInvoice, 1: BillingPaymentIntent}
 */
function platformWebhookPayment(string $provider): array
{
    $tenant = Tenant::factory()->create();
    $branch = Branch::factory()->for($tenant)->create();
    $plan = Plan::factory()->create(['key' => 'growth', 'name' => 'Growth', 'monthly_price_minor' => 5_000_000, 'currency' => 'NGN']);

    $subscription = Subscription::factory()
        ->for($tenant)
        ->for($plan)
        ->create(['branch_id' => $branch->id, 'status' => Subscription::STATUS_ACTIVE]);

    $invoice = app(BillingService::class)->generateInvoice($subscription, now());

    $intent = BillingPaymentIntent::create([
        'tenant_id' => $invoice->tenant_id,
        'branch_id' => $invoice->branch_id,
        'billing_invoice_id' => $invoice->id,
        'provider' => $provider,
        'reference' => 'HMS-WF-REF',
        'amount_minor' => $invoice->total_minor,
        'currency' => $invoice->currency,
        'status' => BillingPaymentIntent::STATUS_PENDING,
    ]);

    return [$invoice, $intent];
}

test('a paystack platform webhook settles the matching intent and invoice', function () {
    config(['services.paystack.secret_key' => 'sk_test_platform']);

    [$invoice, $intent] = platformWebhookPayment('paystack');

    $payload = [
        'event' => 'charge.success',
        'data' => [
            'reference' => 'HMS-WF-REF',
            'status' => 'success',
            'amount' => $invoice->total_minor,
            'currency' => $invoice->currency,
        ],
    ];

    $content = json_encode($payload);
    $signature = hash_hmac('sha512', $content, 'sk_test_platform');

    $response = $this->postJson('/api/webhooks/platform/paystack', $payload, [
        'x-paystack-signature' => $signature,
    ]);

    $response->assertOk();

    expect($intent->fresh()->status)->toBe(BillingPaymentIntent::STATUS_PAID)
        ->and($invoice->fresh()->status)->toBe(BillingInvoice::STATUS_PAID)
        ->and($invoice->fresh()->payment_reference)->toBe('HMS-WF-REF');
});

test('a paystack platform webhook with a wrong signature is rejected', function () {
    config(['services.paystack.secret_key' => 'sk_test_platform']);

    $response = $this->postJson('/api/webhooks/platform/paystack', [
        'event' => 'charge.success',
        'data' => ['reference' => 'X', 'status' => 'success', 'amount' => 1, 'currency' => 'NGN'],
    ], ['x-paystack-signature' => 'wrong']);

    $response->assertUnauthorized();
});

test('a flutterwave platform webhook settles the matching intent and invoice', function () {
    config(['services.flutterwave.webhook_hash' => 'flw_webhook_hash']);

    [$invoice, $intent] = platformWebhookPayment('flutterwave');

    $payload = [
        'data' => [
            'tx_ref' => 'HMS-WF-REF',
            'status' => 'successful',
            'amount' => $invoice->total_minor / 100,
            'currency' => $invoice->currency,
        ],
    ];

    $response = $this->postJson('/api/webhooks/platform/flutterwave', $payload, [
        'verif-hash' => 'flw_webhook_hash',
    ]);

    $response->assertOk();

    expect($intent->fresh()->status)->toBe(BillingPaymentIntent::STATUS_PAID)
        ->and($invoice->fresh()->status)->toBe(BillingInvoice::STATUS_PAID)
        ->and($invoice->fresh()->payment_reference)->toBe('HMS-WF-REF');
});

test('a flutterwave platform webhook with a wrong signature is rejected', function () {
    config(['services.flutterwave.webhook_hash' => 'flw_webhook_hash']);

    $response = $this->postJson('/api/webhooks/platform/flutterwave', [
        'data' => ['tx_ref' => 'X', 'status' => 'successful', 'amount' => 1, 'currency' => 'NGN'],
    ], ['verif-hash' => 'wrong']);

    $response->assertUnauthorized();
});
