<?php

use App\Models\Branch;
use App\Models\Folio;
use App\Models\PaymentConnection;
use App\Models\PaymentMethod;
use App\Models\PaymentTransaction;
use App\Services\BusinessDateService;
use App\Services\FolioService;
use App\Services\Payments\PayPalDriver;
use App\Services\Payments\StripeDriver;
use App\Services\PaymentService;
use Database\Seeders\ChartSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->branch = Branch::factory()->create(['currency_code' => 'USD']);
    $this->user = $this->makeAdminUser($this->branch);
    $this->seed(ChartSeeder::class);
    app(BusinessDateService::class)->current($this->branch);
});

it('initializes stripe checkout using the branch payment connection', function (): void {
    $connection = PaymentConnection::factory()->forBranch($this->branch)->create([
        'provider' => 'stripe',
        'mode' => 'test',
        'secret_key' => 'sk_test_stripe_123',
        'merchant_reference' => 'acct_stripe_1',
    ]);
    $folio = Folio::factory()->create(['branch_id' => $this->branch->id]);

    Http::fake([
        'api.stripe.com/v1/checkout/sessions' => Http::response([
            'id' => 'cs_test_session_123',
            'url' => 'https://checkout.stripe.com/c/pay/cs_test_session_123',
        ], 200),
    ]);

    $payment = (new PaymentService)->forBranch($this->branch)->initializePayment($folio, 25000, 'guest@example.test');

    Http::assertSent(fn (HttpRequest $request): bool => $request->hasHeader('Authorization', 'Bearer sk_test_stripe_123')
        && $request['client_reference_id'] === $payment['reference']
        && (int) $request['line_items'][0]['price_data']['unit_amount'] === 25000);

    expect($payment['authorization_url'])->toBe('https://checkout.stripe.com/c/pay/cs_test_session_123')
        ->and($payment['access_code'])->toBe('cs_test_session_123')
        ->and(PaymentTransaction::query()->where('paystack_reference', $payment['reference'])->first())
        ->driver->toBe('stripe')
        ->payment_connection_id->toBe($connection->id);
});

it('supports stripe preauthorize, capture, refund, void, and health check', function (): void {
    Http::fake([
        'api.stripe.com/v1/payment_intents' => Http::response(['id' => 'pi_test_123'], 200),
        'api.stripe.com/v1/payment_intents/pi_test_123/capture' => Http::response(['latest_charge' => 'ch_test_123'], 200),
        'api.stripe.com/v1/refunds' => Http::response(['id' => 're_test_123'], 200),
        'api.stripe.com/v1/payment_intents/pi_test_123/cancel' => Http::response(['status' => 'canceled'], 200),
        'api.stripe.com/v1/account' => Http::response(['business_profile' => ['name' => 'Grand Hotel']], 200),
    ]);

    $driver = new StripeDriver('sk_test_stripe_123');
    $service = new PaymentService($driver);
    $folio = (new FolioService)->createStaffFolio($this->branch->id, 'Stripe Guest');
    $method = PaymentMethod::create([
        'driver' => 'stripe',
        'token' => 'pm_card_visa',
        'brand' => 'visa',
        'last4' => '4242',
    ]);

    $preauth = $service->preauthorize($folio, $folio, $method, 30000);
    expect($preauth->authorization_code)->toBe('pi_test_123');

    $capture = $service->capture($preauth, 20000, $this->user->id);
    expect($capture->paystack_reference)->toBe('ch_test_123');

    $refund = $service->refundPayment($capture, 5000, $this->user->id);
    expect($refund->paystack_reference)->toBe('REF-re_test_123');

    expect($driver->void('pi_test_123'))->toBeTrue()
        ->and($driver->healthCheck())->toMatchArray([
            'status' => 'active',
            'mode' => 'test',
            'merchant_name' => 'Grand Hotel',
            'reachable' => true,
        ]);
});

it('verifies stripe webhook signature and settles folio payment', function (): void {
    $connection = PaymentConnection::factory()->forBranch($this->branch)->create([
        'provider' => 'stripe',
        'mode' => 'test',
        'secret_key' => 'sk_test_stripe_123',
        'webhook_secret' => 'whsec_test_secret',
    ]);
    $folio = (new FolioService)->createStaffFolio($this->branch->id, 'Stripe Webhook Guest');
    $transaction = PaymentTransaction::factory()->forFolio($folio)->create([
        'payment_connection_id' => $connection->id,
        'driver' => 'stripe',
        'amount' => 15000,
        'currency' => 'USD',
        'paystack_reference' => 'HMS-STRIPE-REF-1',
        'paystack_access_code' => 'cs_test_webhook_1',
    ]);

    Http::fake([
        'api.stripe.com/v1/checkout/sessions/cs_test_webhook_1' => Http::response([
            'id' => 'cs_test_webhook_1',
            'client_reference_id' => 'HMS-STRIPE-REF-1',
            'payment_status' => 'paid',
            'status' => 'complete',
            'amount_total' => 15000,
            'currency' => 'usd',
        ], 200),
    ]);

    $payload = [
        'type' => 'checkout.session.completed',
        'data' => [
            'object' => [
                'id' => 'cs_test_webhook_1',
                'client_reference_id' => 'HMS-STRIPE-REF-1',
            ],
        ],
    ];
    $rawPayload = json_encode($payload, JSON_UNESCAPED_SLASHES);

    $this->withHeader('Stripe-Signature', 't=1700000000,v1=invalid')
        ->postJson('/webhooks/stripe/'.$connection->id, $payload)
        ->assertUnauthorized();

    $timestamp = '1700000000';
    $validSig = hash_hmac('sha256', "{$timestamp}.{$rawPayload}", 'whsec_test_secret');

    $this->withHeader('Stripe-Signature', "t={$timestamp},v1={$validSig}")
        ->postJson('/webhooks/stripe/'.$connection->id, $payload)
        ->assertOk()
        ->assertJsonPath('replayed', false);

    expect($transaction->fresh()->status)->toBe('success')
        ->and($folio->fresh()->outstanding_balance)->toBe(-15000);
});

it('initializes paypal order using OAuth2 client credentials', function (): void {
    $connection = PaymentConnection::factory()->forBranch($this->branch)->create([
        'provider' => 'paypal',
        'mode' => 'test',
        'secret_key' => 'paypal_client_id:paypal_client_secret',
    ]);
    $folio = Folio::factory()->create(['branch_id' => $this->branch->id]);

    Http::fake([
        'api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response([
            'access_token' => 'pp_access_token_123',
        ], 200),
        'api-m.sandbox.paypal.com/v2/checkout/orders' => Http::response([
            'id' => 'ORDER-PP-123',
            'links' => [
                ['rel' => 'approve', 'href' => 'https://www.sandbox.paypal.com/checkoutnow?token=ORDER-PP-123'],
            ],
        ], 201),
    ]);

    $payment = (new PaymentService)->forBranch($this->branch)->initializePayment($folio, 18550, 'guest@example.test');

    expect($payment['authorization_url'])->toBe('https://www.sandbox.paypal.com/checkoutnow?token=ORDER-PP-123')
        ->and($payment['access_code'])->toBe('ORDER-PP-123')
        ->and(PaymentTransaction::query()->where('paystack_reference', $payment['reference'])->first())
        ->driver->toBe('paypal')
        ->payment_connection_id->toBe($connection->id);
});

it('supports paypal preauthorize, capture, refund, void, and health check', function (): void {
    Http::fake([
        'api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response(['access_token' => 'pp_token'], 200),
        'api-m.sandbox.paypal.com/v2/checkout/orders' => Http::response(['id' => 'ORDER-AUTH-1'], 201),
        'api-m.sandbox.paypal.com/v2/payments/authorizations/ORDER-AUTH-1/capture' => Http::response(['id' => 'CAP-PP-1'], 201),
        'api-m.sandbox.paypal.com/v2/payments/captures/CAP-PP-1/refund' => Http::response(['id' => 'REF-PP-1'], 201),
        'api-m.sandbox.paypal.com/v2/payments/authorizations/ORDER-AUTH-1/void' => Http::response([], 204),
    ]);

    $driver = new PayPalDriver('pp_client:pp_secret', 'test');
    $service = new PaymentService($driver);
    $folio = (new FolioService)->createStaffFolio($this->branch->id, 'PayPal Guest');
    $method = PaymentMethod::create([
        'driver' => 'paypal',
        'token' => 'pp_vault_1',
        'brand' => 'paypal',
        'last4' => '0000',
    ]);

    $preauth = $service->preauthorize($folio, $folio, $method, 22000);
    expect($preauth->authorization_code)->toBe('ORDER-AUTH-1');

    $capture = $service->capture($preauth, 22000, $this->user->id);
    expect($capture->paystack_reference)->toBe('CAP-PP-1');

    $refund = $service->refundPayment($capture, 10000, $this->user->id);
    expect($refund->paystack_reference)->toBe('REF-REF-PP-1');

    expect($driver->void('ORDER-AUTH-1'))->toBeTrue()
        ->and($driver->healthCheck())->toMatchArray([
            'status' => 'active',
            'mode' => 'test',
            'reachable' => true,
        ]);
});

it('verifies paypal webhook signature and settles folio payment', function (): void {
    $connection = PaymentConnection::factory()->forBranch($this->branch)->create([
        'provider' => 'paypal',
        'mode' => 'test',
        'secret_key' => 'pp_client:pp_secret',
        'webhook_secret' => 'WH-PAYPAL-123',
    ]);
    $folio = (new FolioService)->createStaffFolio($this->branch->id, 'PayPal Webhook Guest');
    $transaction = PaymentTransaction::factory()->forFolio($folio)->create([
        'payment_connection_id' => $connection->id,
        'driver' => 'paypal',
        'amount' => 19900,
        'currency' => 'USD',
        'paystack_reference' => 'HMS-PP-REF-1',
        'paystack_access_code' => 'ORDER-PP-999',
    ]);

    Http::fake([
        'api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response(['access_token' => 'pp_token'], 200),
        'api-m.sandbox.paypal.com/v1/notifications/verify-webhook-signature' => Http::response([
            'verification_status' => 'SUCCESS',
        ], 200),
        'api-m.sandbox.paypal.com/v2/checkout/orders/ORDER-PP-999' => Http::response([
            'id' => 'ORDER-PP-999',
            'status' => 'COMPLETED',
            'purchase_units' => [
                [
                    'custom_id' => 'HMS-PP-REF-1',
                    'amount' => [
                        'currency_code' => 'USD',
                        'value' => '199.00',
                    ],
                ],
            ],
        ], 200),
    ]);

    $payload = [
        'event_type' => 'PAYMENT.CAPTURE.COMPLETED',
        'resource' => [
            'id' => 'CAPTURE-999',
            'custom_id' => 'HMS-PP-REF-1',
        ],
    ];

    // Missing PayPal transmission headers -> 401
    $this->postJson('/webhooks/paypal/'.$connection->id, $payload)
        ->assertUnauthorized();

    $this->withHeaders([
        'PAYPAL-TRANSMISSION-SIG' => 'sig-123',
        'PAYPAL-TRANSMISSION-ID' => 'tx-123',
        'PAYPAL-TRANSMISSION-TIME' => '2026-11-27T12:00:00Z',
        'PAYPAL-CERT-URL' => 'https://api.sandbox.paypal.com/cert.pem',
        'PAYPAL-AUTH-ALGO' => 'SHA256withRSA',
    ])
        ->postJson('/webhooks/paypal/'.$connection->id, $payload)
        ->assertOk()
        ->assertJsonPath('replayed', false);

    expect($transaction->fresh()->status)->toBe('success')
        ->and($folio->fresh()->outstanding_balance)->toBe(-19900);
});

it('allows storing stripe and paypal payment connections in settings', function (): void {
    $this->actingAs($this->user)
        ->post('/settings/payment-connections', [
            'name' => 'US Stripe',
            'provider' => 'stripe',
            'mode' => 'test',
            'scope' => 'this_property',
            'secret_key' => 'sk_test_999',
            'webhook_secret' => 'whsec_999',
            'is_default' => true,
        ])
        ->assertRedirect();

    $this->actingAs($this->user)
        ->post('/settings/payment-connections', [
            'name' => 'Global PayPal',
            'provider' => 'paypal',
            'mode' => 'test',
            'scope' => 'all_properties',
            'secret_key' => 'client_id:client_secret',
            'webhook_secret' => 'WH-123',
            'is_default' => false,
        ])
        ->assertRedirect();

    $this->assertDatabaseHas('payment_connections', ['provider' => 'stripe', 'name' => 'US Stripe']);
    $this->assertDatabaseHas('payment_connections', ['provider' => 'paypal', 'name' => 'Global PayPal']);
});
