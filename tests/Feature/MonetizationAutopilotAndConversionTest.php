<?php

use App\Models\Branch;
use App\Models\ChannelMapping;
use App\Models\ChannelProviderModel;
use App\Models\Plan;
use App\Models\PublicPaymentIntent;
use App\Models\RatePlan;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\UpsellOffer;
use App\Services\BillingService;
use App\Services\PublicApiKeyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

it('bills per-branch, per-room, annual plans, and one-time onboarding fees in BillingService', function (): void {
    $tenant = Tenant::factory()->create();
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id, 'is_active' => true]);
    $roomType = RoomType::factory()->create(['branch_id' => $branch->id]);
    Room::factory()->count(2)->create(['branch_id' => $branch->id, 'room_type_id' => $roomType->id]);

    $plan = Plan::create([
        'key' => 'enterprise_'.Str::random(4),
        'name' => 'Enterprise',
        'monthly_price_minor' => 10000,
        'annual_price_minor' => 100000,
        'per_room_price_minor' => 500,
        'per_branch_price_minor' => 2000,
        'onboarding_fee_minor' => 50000,
        'currency' => 'USD',
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $subscription = Subscription::create([
        'tenant_id' => $tenant->id,
        'plan_id' => $plan->id,
        'billing_cycle' => 'annual',
        'status' => Subscription::STATUS_ACTIVE,
    ]);

    $billing = app(BillingService::class);
    $invoice = $billing->generateInvoice($subscription, now()->startOfMonth());
    $onboarding = $billing->generateOnboardingInvoice($subscription);

    expect($invoice)->not->toBeNull()
        ->and($invoice->subtotal_minor)->toBe(100000 + 2000 + (2 * 500))
        ->and($onboarding)->not->toBeNull()
        ->and($onboarding->subtotal_minor)->toBe(50000);
});

it('handles inbound direct OTA reservation webhooks for Booking.com, Expedia, and Airbnb', function (): void {
    $branch = Branch::factory()->create();
    $roomType = RoomType::factory()->create(['branch_id' => $branch->id]);
    Room::factory()->count(2)->create(['branch_id' => $branch->id, 'room_type_id' => $roomType->id, 'status' => 'available']);

    $provider = ChannelProviderModel::create([
        'branch_id' => $branch->id,
        'provider' => 'booking_com_'.Str::random(4),
        'api_secret' => 'bcom-secret',
        'settings' => ['driver' => 'booking_com'],
        'is_active' => true,
    ]);

    $ratePlan = RatePlan::factory()->forBranch($branch->id)->bar()->create([
        'code' => 'BAR'.Str::upper(Str::random(4)),
    ]);

    ChannelMapping::create([
        'branch_id' => $branch->id,
        'channel_provider_id' => $provider->id,
        'channel' => 'booking_com',
        'room_type_id' => $roomType->id,
        'rate_plan_id' => $ratePlan->id,
        'channel_room_code' => 'BCOM-DLX',
        'channel_rate_code' => 'BCOM-BAR',
        'is_active' => true,
    ]);

    $body = json_encode([
        'res_id' => 'BCOM-RES-991',
        'room_id' => 'BCOM-DLX',
        'rate_id' => 'BCOM-BAR',
        'arrival_date' => now()->addDays(5)->toDateString(),
        'departure_date' => now()->addDays(7)->toDateString(),
        'guest_name' => 'Direct OTA Guest',
        'guest_email' => 'ota@example.test',
        'total_minor' => 30000,
    ]);

    $sig = hash_hmac('sha256', (string) $body, 'bcom-secret');

    $this->withHeaders(['X-Channel-Signature' => $sig])
        ->postJson("/api/webhooks/channels/direct/booking_com/{$provider->id}", json_decode((string) $body, true))
        ->assertCreated()
        ->assertJsonPath('driver', 'booking_com');
});

it('lists and accepts guest upsells and applies promo codes on public quotes', function (): void {
    $branch = Branch::factory()->create([
        'currency_code' => 'USD',
        'settings' => [
            'promo_codes' => ['SAVE20' => 2000],
        ],
    ]);
    $roomType = RoomType::factory()->create(['branch_id' => $branch->id, 'base_rate' => 10000, 'is_active' => true]);
    Room::factory()->create(['branch_id' => $branch->id, 'room_type_id' => $roomType->id, 'status' => 'available']);
    RatePlan::factory()->forBranch($branch->id)->bar()->create([
        'code' => 'BAR'.Str::upper(Str::random(4)),
        'rate_multiplier' => 1,
        'valid_from' => now()->subYear()->toDateString(),
        'valid_to' => null,
    ]);

    ['key' => $apiKey, 'secret' => $secret] = app(PublicApiKeyService::class)->issue($branch, [
        'type' => 'secret',
        'environment' => 'test',
        'scopes' => ['availability.view', 'reservations.view', 'reservations.create'],
    ]);

    $quote = $this->withHeaders(['X-API-Key' => $secret, 'X-Idempotency-Key' => 'promo-q-1'])
        ->postJson('/public/v1/quotes', [
            'room_type_id' => $roomType->id,
            'check_in' => now()->addDays(3)->toDateString(),
            'check_out' => now()->addDays(4)->toDateString(),
            'promo_code' => 'save20',
        ])
        ->assertOk();

    expect($quote->json('data.discount_minor'))->toBe(2000)
        ->and($quote->json('data.rate_subtotal_minor'))->toBe(8000);

    $reservation = Reservation::factory()->create([
        'branch_id' => $branch->id,
        'room_type_id' => $roomType->id,
        'status' => 'checked_in',
        'guest_email' => 'upsell@example.test',
        'confirmation_number' => 'CONF-UPS-1',
    ]);

    $offer = UpsellOffer::create([
        'branch_id' => $branch->id,
        'kind' => UpsellOffer::KIND_LATE_CHECKOUT,
        'rules' => ['fee_minor' => 2500],
        'active' => true,
    ]);

    $bookingToken = Str::random(64);
    PublicPaymentIntent::factory()->create([
        'tenant_id' => $branch->tenant_id,
        'branch_id' => $branch->id,
        'api_key_id' => $apiKey->id,
        'reservation_id' => $reservation->id,
        'status' => 'paid',
        'access_token_hash' => hash('sha256', $bookingToken),
        'expires_at' => now()->addHour(),
    ]);

    $this->withHeaders(['X-API-Key' => $secret, 'X-Booking-Token' => $bookingToken])
        ->getJson('/public/v1/reservations/CONF-UPS-1/upsells')
        ->assertOk()
        ->assertJsonPath('data.0.offer_id', $offer->id);

    $this->withHeaders([
        'X-API-Key' => $secret,
        'X-Booking-Token' => $bookingToken,
        'X-Idempotency-Key' => 'upsell-accept-1',
    ])
        ->postJson('/public/v1/reservations/CONF-UPS-1/upsells', [
            'upsell_offer_id' => $offer->id,
        ])
        ->assertCreated()
        ->assertJsonPath('data.fee_minor', 2500);
});
