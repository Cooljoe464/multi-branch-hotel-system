<?php

use App\Http\Controllers\GuestPortalController;
use App\Models\Branch;
use App\Models\Reservation;
use App\Services\GuestPortalLink;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->branch = Branch::factory()->create(['timezone' => 'Africa/Lagos']);
    $this->user = $this->makeAdminUser($this->branch);
});

it('rejects a guest check-in link without a valid signature', function () {
    // Close the transitional email-unlock window so unsigned links fail hard.
    config(['features.guest_portal.email_unlock_until' => now()->subDay()->toDateString()]);

    $reservation = Reservation::factory()->forBranch($this->branch->id)->create();

    $this->get("/guest/checkin/{$reservation->confirmation_number}")
        ->assertForbidden();

    $this->postJson("/guest/checkin/{$reservation->confirmation_number}/submit", [
        'eta' => now()->toDateString(),
    ])->assertForbidden();
});

it('renders the guest check-in form for a reservation with a valid signed token', function () {
    $this->withoutVite();
    $reservation = Reservation::factory()->forBranch($this->branch->id)->create([
        'status' => 'confirmed',
        'check_in_date' => now()->toDateString(),
        'check_out_date' => now()->addDay()->toDateString(),
    ]);

    $token = app(GuestPortalController::class)->checkinToken($reservation);
    $url = app(GuestPortalLink::class)->checkin($reservation, $token);

    $this->get($url)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('guest/Checkin')
            ->where('reservation.confirmation_number', $reservation->confirmation_number));

    $this->postJson(app(GuestPortalLink::class)->checkinSubmit($reservation, $token), [
        'eta' => now()->toDateString(),
    ])->assertOk();
});

it('rejects a check-in token signed for a different reservation', function () {
    $reservation = Reservation::factory()->forBranch($this->branch->id)->create();

    $token = app(GuestPortalController::class)->checkinToken($reservation);

    $other = Reservation::factory()->forBranch($this->branch->id)->create();

    $this->get(app(GuestPortalLink::class)->checkin($other, $token))
        ->assertForbidden();
});
