<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Guest;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Services\GuestPortalLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookingEngineTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $branch;

    protected RoomType $roomType;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::factory()->create();
        $this->roomType = RoomType::factory()->create(['branch_id' => $this->branch->id]);
    }

    public function test_booking_engine_page_loads(): void
    {
        $response = $this->get('/book');

        $response->assertStatus(200);
    }

    public function test_booking_engine_page_prefills_from_query_string(): void
    {
        $checkIn = now()->addDays(7)->format('Y-m-d');
        $checkOut = now()->addDays(9)->format('Y-m-d');

        $response = $this->get('/book?branch_id='.$this->branch->id
            .'&room_type_id='.$this->roomType->id
            .'&check_in='.$checkIn
            .'&check_out='.$checkOut
            .'&adults=2&children=1');

        $response->assertStatus(200)
            ->assertInertia(fn ($page) => $page->where('prefill.branch_id', $this->branch->id)
                ->where('prefill.room_type_id', $this->roomType->id)
                ->where('prefill.check_in', $checkIn)
                ->where('prefill.check_out', $checkOut)
                ->where('prefill.adults', 2)
                ->where('prefill.children', 1));
    }

    public function test_booking_engine_page_prefills_room_type_without_dates(): void
    {
        $response = $this->get('/book?branch_id='.$this->branch->id.'&room_type_id='.$this->roomType->id);

        $response->assertStatus(200)
            ->assertInertia(fn ($page) => $page->where('prefill.branch_id', $this->branch->id)
                ->where('prefill.room_type_id', $this->roomType->id));
    }

    public function test_booking_engine_page_404s_on_unknown_branch(): void
    {
        $response = $this->get('/book?branch_id=99999');

        $response->assertNotFound();
    }

    public function test_booking_engine_page_404s_on_room_type_from_other_branch(): void
    {
        $otherBranch = Branch::factory()->create();
        $otherRoomType = RoomType::factory()->create(['branch_id' => $otherBranch->id]);

        $response = $this->get('/book?branch_id='.$this->branch->id.'&room_type_id='.$otherRoomType->id);

        $response->assertNotFound();
    }

    public function test_search_availability_endpoint(): void
    {
        Room::factory()->count(3)->create([
            'branch_id' => $this->branch->id,
            'room_type_id' => $this->roomType->id,
            'status' => 'available',
        ]);

        $response = $this->postJson('/book/search', [
            'branch_id' => $this->branch->id,
            'check_in' => now()->addDays(7)->format('Y-m-d'),
            'check_out' => now()->addDays(10)->format('Y-m-d'),
            'adults' => 2,
            'children' => 0,
        ]);

        $response->assertOk();
        $response->assertJsonFragment([
            'room_type_id' => $this->roomType->id,
        ]);
    }

    public function test_booking_can_be_created(): void
    {
        Room::factory()->create([
            'branch_id' => $this->branch->id,
            'room_type_id' => $this->roomType->id,
            'status' => 'available',
        ]);

        $response = $this->postJson('/book', [
            'branch_id' => $this->branch->id,
            'room_type_id' => $this->roomType->id,
            'check_in' => now()->addDays(7)->format('Y-m-d'),
            'check_out' => now()->addDays(10)->format('Y-m-d'),
            'adults' => 2,
            'children' => 0,
            'first_name' => 'John',
            'last_name' => 'Doe',
            'email' => 'john@example.com',
            'phone' => '555-0123',
        ]);

        $response->assertCreated();
        $response->assertJsonStructure([
            'reservation' => ['confirmation_number', 'status'],
        ]);

        $this->assertDatabaseHas('reservations', [
            'branch_id' => $this->branch->id,
            'guest_email' => 'john@example.com',
            'status' => 'confirmed',
        ]);

        // Guest should be auto-created
        $this->assertDatabaseHas('guests', [
            'email' => 'john@example.com',
        ]);
    }

    public function test_guest_folio_page_loads(): void
    {
        $reservation = Reservation::factory()->create([
            'branch_id' => $this->branch->id,
            'room_type_id' => $this->roomType->id,
        ]);

        $response = $this->get(app(GuestPortalLink::class)->folio($reservation));

        $response->assertStatus(200);
    }

    public function test_guest_lookup_works(): void
    {
        $reservation = Reservation::factory()->create([
            'branch_id' => $this->branch->id,
            'room_type_id' => $this->roomType->id,
            'guest_email' => 'john@example.com',
        ]);

        $response = $this->post('/guest/lookup', [
            'email' => 'john@example.com',
            'confirmation' => $reservation->confirmation_number,
        ]);

        $response->assertStatus(200);
    }

    public function test_guest_lookup_fails_with_wrong_info(): void
    {
        $reservation = Reservation::factory()->create([
            'branch_id' => $this->branch->id,
            'room_type_id' => $this->roomType->id,
            'guest_email' => 'john@example.com',
        ]);

        $response = $this->post('/guest/lookup', [
            'email' => 'wrong@example.com',
            'confirmation' => $reservation->confirmation_number,
        ]);

        $response->assertSessionHasErrors('email');
    }

    public function test_search_availability_returns_images_array(): void
    {
        $this->roomType->update([
            'metadata' => [
                'images' => [
                    'https://images.unsplash.com/photo-1590490360182-c33d57733427',
                ],
            ],
        ]);

        Room::factory()->create([
            'branch_id' => $this->branch->id,
            'room_type_id' => $this->roomType->id,
            'status' => 'available',
        ]);

        $response = $this->postJson('/book/search', [
            'branch_id' => $this->branch->id,
            'check_in' => now()->addDays(5)->format('Y-m-d'),
            'check_out' => now()->addDays(7)->format('Y-m-d'),
            'adults' => 2,
            'children' => 0,
        ]);

        $response->assertOk();
        $response->assertJsonPath('room_types.0.images.0', 'https://images.unsplash.com/photo-1590490360182-c33d57733427');
    }

    public function test_booking_can_be_created_with_multiple_rooms(): void
    {
        $secondRoomType = RoomType::factory()->create(['branch_id' => $this->branch->id]);

        Room::factory()->create([
            'branch_id' => $this->branch->id,
            'room_type_id' => $this->roomType->id,
            'status' => 'available',
        ]);

        Room::factory()->create([
            'branch_id' => $this->branch->id,
            'room_type_id' => $secondRoomType->id,
            'status' => 'available',
        ]);

        $response = $this->postJson('/book', [
            'branch_id' => $this->branch->id,
            'check_in' => now()->addDays(12)->format('Y-m-d'),
            'check_out' => now()->addDays(14)->format('Y-m-d'),
            'adults' => 4,
            'children' => 0,
            'first_name' => 'Alice',
            'last_name' => 'Smith',
            'email' => 'alice.smith@example.com',
            'phone' => '+234 800 123 4567',
            'rooms' => [
                [
                    'room_type_id' => $this->roomType->id,
                    'adults' => 2,
                    'children' => 0,
                    'guest_name' => 'Alice Smith',
                ],
                [
                    'room_type_id' => $secondRoomType->id,
                    'adults' => 2,
                    'children' => 0,
                    'guest_name' => 'Bob Smith',
                ],
            ],
        ]);

        $response->assertCreated();
        $response->assertJsonStructure([
            'reservation' => ['confirmation_number', 'status'],
            'reservations',
        ]);

        $this->assertCount(2, $response->json('reservations'));
        $this->assertDatabaseHas('reservations', [
            'branch_id' => $this->branch->id,
            'guest_name' => 'Alice Smith',
            'room_type_id' => $this->roomType->id,
        ]);
        $this->assertDatabaseHas('reservations', [
            'branch_id' => $this->branch->id,
            'guest_name' => 'Bob Smith',
            'room_type_id' => $secondRoomType->id,
        ]);
    }
}
