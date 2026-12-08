<?php

use App\Models\Branch;
use App\Models\Plan;
use App\Models\PlanEntitlement;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Subscription;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);

    $this->branch = Branch::factory()->create();
    $this->admin = $this->makeAdminUser($this->branch);
    $this->roomType = RoomType::factory()->create([
        'branch_id' => $this->branch->id,
    ]);
});

test('bulk creation generates sequential numbers for the selected type', function () {
    $this->actingAs($this->admin)
        ->post('/rooms/bulk', [
            'room_type_id' => $this->roomType->id,
            'floor' => '2',
            'wing' => 'East',
            'prefix' => 'B',
            'start_number' => 201,
            'count' => 3,
            'is_accessible' => true,
            'is_smoking' => false,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $numbers = Room::query()
        ->where('branch_id', $this->branch->id)
        ->orderBy('number')
        ->pluck('number')
        ->all();

    expect($numbers)->toBe(['B201', 'B202', 'B203']);

    $this->assertDatabaseHas('rooms', [
        'branch_id' => $this->branch->id,
        'room_type_id' => $this->roomType->id,
        'number' => 'B201',
        'floor' => '2',
        'wing' => 'East',
        'is_accessible' => true,
        'is_smoking' => false,
        'status' => 'available',
    ]);
});

test('bulk creation rolls back when any number already exists', function () {
    Room::factory()->create([
        'branch_id' => $this->branch->id,
        'room_type_id' => $this->roomType->id,
        'number' => 'B202',
    ]);

    $this->actingAs($this->admin)
        ->post('/rooms/bulk', [
            'room_type_id' => $this->roomType->id,
            'prefix' => 'B',
            'start_number' => 201,
            'count' => 3,
        ])
        ->assertSessionHasErrors('start_number');

    expect(Room::query()->where('branch_id', $this->branch->id)->count())->toBe(1);
});

test('bulk creation enforces the plan room limit', function () {
    $plan = Plan::factory()->create();
    PlanEntitlement::create([
        'plan_id' => $plan->id,
        'entitlement_key' => 'limits.rooms.max',
        'value_type' => PlanEntitlement::TYPE_INTEGER_LIMIT,
        'value' => '2',
    ]);
    Subscription::factory()->for($this->branch->tenant)->for($plan)->create();

    $this->actingAs($this->admin)
        ->post('/rooms/bulk', [
            'room_type_id' => $this->roomType->id,
            'start_number' => 101,
            'count' => 3,
        ])
        ->assertSessionHasErrors('count');

    expect(Room::query()->where('branch_id', $this->branch->id)->count())->toBe(0);
});

test('bulk creation rejects a room type from another property', function () {
    $otherType = RoomType::factory()->create([
        'branch_id' => Branch::factory()->create()->id,
    ]);

    $this->actingAs($this->admin)
        ->post('/rooms/bulk', [
            'room_type_id' => $otherType->id,
            'start_number' => 101,
            'count' => 2,
        ])
        ->assertSessionHasErrors('room_type_id');

    expect(Room::query()->where('branch_id', $this->branch->id)->count())->toBe(0);
});

test('bulk creation caps a single batch at two hundred rooms', function () {
    $this->actingAs($this->admin)
        ->post('/rooms/bulk', [
            'room_type_id' => $this->roomType->id,
            'start_number' => 1,
            'count' => 201,
        ])
        ->assertSessionHasErrors('count');

    expect(Room::query()->where('branch_id', $this->branch->id)->count())->toBe(0);
});

test('branch managers cannot bulk create rooms', function () {
    $manager = $this->makeAdminUser($this->branch, [
        'email_verified_at' => now(),
    ]);
    $manager->syncRoles(['Branch GM']);

    $this->actingAs($manager)
        ->post('/rooms/bulk', [
            'room_type_id' => $this->roomType->id,
            'start_number' => 101,
            'count' => 2,
        ])
        ->assertForbidden();
});
