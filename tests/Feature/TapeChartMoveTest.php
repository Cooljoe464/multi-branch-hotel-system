<?php

use App\Models\Branch;
use App\Models\Room;
use App\Models\RoomType;
use App\Services\AvailabilityService;
use Database\Seeders\ChartSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->branch = Branch::factory()->create(['timezone' => 'Africa/Lagos']);
    $this->user = $this->makeAdminUser($this->branch);
    $this->seed(ChartSeeder::class);
    $this->roomType = RoomType::factory()->create(['branch_id' => $this->branch->id, 'base_rate' => 20000]);
    $this->oldRoom = Room::factory()->create([
        'branch_id' => $this->branch->id,
        'room_type_id' => $this->roomType->id,
        'number' => '101',
        'status' => 'occupied',
    ]);
    $this->newRoom = Room::factory()->create([
        'branch_id' => $this->branch->id,
        'room_type_id' => $this->roomType->id,
        'number' => '102',
        'status' => 'available',
    ]);

    $this->in = Carbon::now()->subDay()->toDateString();
    $this->out = Carbon::now()->addDays(2)->toDateString();

    $this->reservation = app(AvailabilityService::class)->reserve(
        $this->branch,
        $this->roomType,
        $this->in,
        $this->out,
        [
            'guest_name' => 'Tape Chart Guest',
            'adults' => 2,
            'children' => 0,
            'room_rate' => 20000,
            'total_amount' => 60000,
            'status' => 'reserved',
            'source' => 'direct',
            'payment_status' => 'pending',
        ],
        null,
        (string) Str::uuid(),
    );
});

it('assigns an unassigned reservation to a free room through the tape chart move endpoint', function () {
    expect($this->reservation->fresh()->room_id)->toBeNull();

    $response = $this->actingAs($this->user)->patch("/tape-chart/reservations/{$this->reservation->id}", [
        'room_id' => $this->newRoom->id,
        'confirm_rate_change' => false,
        'expected_total_minor' => null,
    ]);

    $response->assertRedirect();

    expect($this->reservation->fresh()->room_id)->toBe($this->newRoom->id)
        ->and($this->newRoom->fresh()->status)->toBe('reserved');
});

it('requires a rate change confirmation before moving to another room type', function () {
    $otherRoomType = RoomType::factory()->create(['branch_id' => $this->branch->id, 'base_rate' => 25000]);
    $otherRoom = Room::factory()->create([
        'branch_id' => $this->branch->id,
        'room_type_id' => $otherRoomType->id,
        'number' => '103',
        'status' => 'available',
    ]);

    $response = $this->actingAs($this->user)->patch("/tape-chart/reservations/{$this->reservation->id}", [
        'room_id' => $otherRoom->id,
        'confirm_rate_change' => false,
        'expected_total_minor' => null,
    ]);

    $response->assertSessionHasErrors('room_id');

    expect($this->reservation->fresh()->room_id)->toBeNull();
});
