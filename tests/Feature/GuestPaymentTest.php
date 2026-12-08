<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Folio;
use App\Models\PaymentTransaction;
use App\Models\Reservation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class GuestPaymentTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_folio_with_no_balance_cannot_start_a_payment(): void
    {
        $branch = Branch::factory()->create();
        $reservation = Reservation::factory()->checkedIn()->create(['branch_id' => $branch->id]);

        Folio::create([
            'branch_id' => $branch->id,
            'reservation_id' => $reservation->id,
            'folio_number' => 'FOL-ZERO-001',
            'type' => 'individual',
            'status' => 'open',
            'balance' => 0,
        ]);

        $url = URL::temporarySignedRoute(
            'guest.payment.initiate',
            now()->addDay(),
            ['confirmationNumber' => $reservation->confirmation_number],
        );

        $this->post($url, ['amount' => 5000])->assertStatus(422);

        $this->assertDatabaseCount('payment_transactions', 0);
        expect(PaymentTransaction::count())->toBe(0);
    }
}
