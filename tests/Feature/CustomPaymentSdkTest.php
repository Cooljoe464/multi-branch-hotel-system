<?php

use App\Models\Branch;
use App\Models\PaymentConnection;
use App\Models\RatePlan;
use App\Models\Room;
use App\Models\RoomType;
use App\Services\PublicApiKeyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

it('returns hosted checkout url and payment intent status for custom SDK polling', function (): void {
    Http::preventStrayRequests();
    Http::fake([
        'https://api.stripe.com/v1/checkout/sessions' => Http::response([
            'id' => 'cs_test_sdk_123',
            'url' => 'https://checkout.stripe.com/c/pay/cs_test_sdk_123',
        ]),
    ]);

    $branch = Branch::factory()->create(['currency_code' => 'USD']);
    $roomType = RoomType::factory()->create(['branch_id' => $branch->id, 'is_active' => true]);
    Room::factory()->create(['branch_id' => $branch->id, 'room_type_id' => $roomType->id, 'status' => 'available']);
    RatePlan::factory()->forBranch($branch->id)->bar()->create([
        'code' => 'SDK'.Str::upper(Str::random(6)),
        'rate_multiplier' => 1,
        'valid_from' => now()->subYear()->toDateString(),
        'valid_to' => null,
    ]);
    PaymentConnection::factory()->forBranch($branch)->create([
        'provider' => 'stripe',
        'mode' => 'test',
        'secret_key' => 'sk_test_sdk_123',
        'is_default' => true,
    ]);
    ['secret' => $secret] = app(PublicApiKeyService::class)->issue($branch, [
        'type' => 'secret',
        'environment' => 'test',
        'scopes' => ['availability.view', 'holds.create', 'holds.release', 'payments.create'],
    ]);

    $quote = $this->withHeaders(['X-API-Key' => $secret, 'X-Idempotency-Key' => 'sdk-quote'])
        ->postJson('/public/v1/quotes', [
            'room_type_id' => $roomType->id,
            'check_in' => now()->addDays(4)->toDateString(),
            'check_out' => now()->addDays(6)->toDateString(),
        ])
        ->assertOk();

    $hold = $this->withHeaders(['X-API-Key' => $secret, 'X-Idempotency-Key' => 'sdk-hold'])
        ->postJson('/public/v1/holds', [
            'quote_token' => $quote->json('data.quote_token'),
            'session_id' => 'sdk-session',
        ])
        ->assertCreated();

    $created = $this->withHeaders(['X-API-Key' => $secret, 'X-Idempotency-Key' => 'sdk-intent'])
        ->postJson('/public/v1/payments/intents', [
            'hold_id' => $hold->json('data.id'),
            'guest_name' => 'SDK Guest',
            'guest_email' => 'sdk@example.test',
            'adults' => 1,
            'children' => 0,
        ])
        ->assertCreated();

    $intentId = $created->json('data.id');
    $hostedUrl = $created->json('data.hosted_checkout_url');
    $token = $created->json('data.booking_access_token');

    expect($hostedUrl)->toContain("/checkout/{$intentId}");

    $this->withHeaders(['X-API-Key' => $secret])
        ->getJson("/public/v1/payments/intents/{$intentId}")
        ->assertOk()
        ->assertJsonPath('data.id', $intentId)
        ->assertJsonPath('data.status', 'pending');

    // Hosted checkout redirects to gateway URL when token is valid
    $this->get("/checkout/{$intentId}?token={$token}")
        ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_sdk_123');

    // Invalid token is rejected
    $this->get("/checkout/{$intentId}?token=wrong-token")
        ->assertForbidden();

    // Callback returns status JSON
    $this->getJson("/checkout/{$intentId}/callback?token={$token}")
        ->assertOk()
        ->assertJsonPath('data.status', 'pending');
});
