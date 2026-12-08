<?php

use App\Models\ApiKey;
use App\Models\Branch;
use App\Models\Folio;
use App\Models\PublicPaymentIntent;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\SpaService;
use App\Models\Transaction;
use App\Services\PublicApiKeyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/**
 * Create the paid booking intent that authorises guest-API access, returning
 * the opaque token the client keeps from `POST /payments/intents`.
 */
function guestBookingToken(Branch $branch, ApiKey $apiKey, Reservation $reservation): string
{
    $token = Str::random(64);

    PublicPaymentIntent::factory()->create([
        'tenant_id' => $branch->tenant_id,
        'branch_id' => $branch->id,
        'api_key_id' => $apiKey->id,
        'reservation_id' => $reservation->id,
        'status' => 'paid',
        'access_token_hash' => hash('sha256', $token),
        'expires_at' => now()->addHour(),
    ]);

    return $token;
}

it('allows native guest apps to inspect folio and complete self-checkout when balance is zero', function (): void {
    $branch = Branch::factory()->create(['currency_code' => 'USD']);
    $roomType = RoomType::factory()->create(['branch_id' => $branch->id]);
    $room = Room::factory()->create(['branch_id' => $branch->id, 'room_type_id' => $roomType->id, 'status' => 'occupied']);
    $reservation = Reservation::factory()->create([
        'branch_id' => $branch->id,
        'room_type_id' => $roomType->id,
        'room_id' => $room->id,
        'status' => 'checked_in',
        'guest_email' => 'guest@example.test',
        'confirmation_number' => 'CONF-SELF-1',
    ]);
    $folio = Folio::factory()->create([
        'branch_id' => $branch->id,
        'reservation_id' => $reservation->id,
        'balance' => 5000,
    ]);
    Transaction::factory()->create([
        'folio_id' => $folio->id,
        'type' => 'debit',
        'amount' => 5000,
        'is_voided' => false,
    ]);

    ['key' => $apiKey, 'secret' => $secret] = app(PublicApiKeyService::class)->issue($branch, [
        'type' => 'secret',
        'environment' => 'test',
        'scopes' => ['reservations.view', 'reservations.create', 'reservations.cancel', 'availability.view'],
    ]);

    $token = guestBookingToken($branch, $apiKey, $reservation);

    // A guest email alone is no longer an authorization credential.
    $this->withHeaders(['X-API-Key' => $secret, 'X-Guest-Email' => 'guest@example.test'])
        ->getJson('/public/v1/reservations/CONF-SELF-1/folio')
        ->assertForbidden();

    // Unpaid folio -> eligible_for_self_checkout false, self-checkout rejected
    $this->withHeaders(['X-API-Key' => $secret, 'X-Booking-Token' => $token])
        ->getJson('/public/v1/reservations/CONF-SELF-1/folio')
        ->assertOk()
        ->assertJsonPath('data.eligible_for_self_checkout', false)
        ->assertJsonPath('data.outstanding_balance_minor', 5000);

    $this->withHeaders([
        'X-API-Key' => $secret,
        'X-Booking-Token' => $token,
        'X-Idempotency-Key' => 'self-checkout-unpaid',
    ])
        ->postJson('/public/v1/reservations/CONF-SELF-1/self-checkout')
        ->assertUnprocessable();

    // Settled folio -> self-checkout succeeds
    Transaction::factory()->create([
        'folio_id' => $folio->id,
        'type' => 'credit',
        'amount' => 5000,
        'is_voided' => false,
    ]);
    $folio->update(['balance' => 0]);

    $this->withHeaders([
        'X-API-Key' => $secret,
        'X-Booking-Token' => $token,
        'X-Idempotency-Key' => 'self-checkout-paid',
    ])
        ->postJson('/public/v1/reservations/CONF-SELF-1/self-checkout')
        ->assertOk()
        ->assertJsonPath('data.status', 'checked_out');

    expect($reservation->fresh()->status)->toBe('checked_out')
        ->and($room->fresh()->status)->toBe('dirty');
});

it('lists spa services, books an appointment, and cancels it via guest API', function (): void {
    $branch = Branch::factory()->create(['currency_code' => 'USD']);
    $reservation = Reservation::factory()->create([
        'branch_id' => $branch->id,
        'status' => 'checked_in',
        'guest_email' => 'spa@example.test',
        'confirmation_number' => 'CONF-SPA-1',
    ]);
    $service = SpaService::create([
        'branch_id' => $branch->id,
        'name' => 'Deep Tissue Massage',
        'category' => 'massage',
        'duration_minutes' => 60,
        'price_minor' => 12000,
        'is_active' => true,
    ]);

    ['key' => $apiKey, 'secret' => $secret] = app(PublicApiKeyService::class)->issue($branch, [
        'type' => 'secret',
        'environment' => 'test',
        'scopes' => ['availability.view', 'reservations.view', 'reservations.create', 'reservations.cancel'],
    ]);

    $token = guestBookingToken($branch, $apiKey, $reservation);

    $this->withHeaders(['X-API-Key' => $secret])
        ->getJson('/public/v1/spa/services')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Deep Tissue Massage');

    $booked = $this->withHeaders([
        'X-API-Key' => $secret,
        'X-Booking-Token' => $token,
        'X-Idempotency-Key' => 'spa-book-1',
    ])
        ->postJson('/public/v1/reservations/CONF-SPA-1/spa/appointments', [
            'spa_service_id' => $service->id,
            'scheduled_at' => now()->addDays(2)->toIso8601String(),
            'notes' => 'Firm pressure',
        ])
        ->assertCreated()
        ->assertJsonPath('data.status', 'scheduled');

    $appointmentId = $booked->json('data.id');

    $this->withHeaders(['X-API-Key' => $secret, 'X-Booking-Token' => $token])
        ->getJson('/public/v1/reservations/CONF-SPA-1/spa/appointments')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $this->withHeaders([
        'X-API-Key' => $secret,
        'X-Booking-Token' => $token,
        'X-Idempotency-Key' => 'spa-cancel-1',
    ])
        ->postJson("/public/v1/reservations/CONF-SPA-1/spa/appointments/{$appointmentId}/cancel")
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled');
});

it('does not authorize a booking token minted by a different API key', function (): void {
    $branch = Branch::factory()->create(['currency_code' => 'USD']);
    $reservation = Reservation::factory()->create([
        'branch_id' => $branch->id,
        'status' => 'checked_in',
        'guest_email' => 'tenant-a@example.test',
        'confirmation_number' => 'CONF-KEY-SCOPE',
    ]);

    ['key' => $keyA] = app(PublicApiKeyService::class)->issue($branch, [
        'type' => 'secret',
        'environment' => 'test',
        'scopes' => ['reservations.view'],
    ]);
    ['secret' => $secretB] = app(PublicApiKeyService::class)->issue($branch, [
        'type' => 'secret',
        'environment' => 'test',
        'scopes' => ['reservations.view'],
    ]);

    $token = guestBookingToken($branch, $keyA, $reservation);

    $this->withHeaders(['X-API-Key' => $secretB, 'X-Booking-Token' => $token])
        ->getJson('/public/v1/reservations/CONF-KEY-SCOPE/folio')
        ->assertForbidden();
});

it('gates the web guest portal behind the web_guest_portal feature flag', function (): void {
    Config::set('features.web_guest_portal', false);
    $this->get('/guest')->assertNotFound();

    Config::set('features.web_guest_portal', true);
    $this->get('/guest')->assertOk();
});
