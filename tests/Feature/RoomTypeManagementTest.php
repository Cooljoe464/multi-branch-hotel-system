<?php

use App\Models\Branch;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);

    $this->branch = Branch::factory()->create();
    $this->admin = $this->makeAdminUser($this->branch);
});

test('the room type page lists only the current property types with room counts', function () {
    $type = RoomType::factory()->create([
        'branch_id' => $this->branch->id,
        'name' => 'Deluxe Suite',
        'code' => 'DLX',
    ]);

    Room::factory()->count(2)->create([
        'branch_id' => $this->branch->id,
        'room_type_id' => $type->id,
    ]);

    RoomType::factory()->create([
        'branch_id' => Branch::factory()->create()->id,
        'name' => 'Other Property Room',
    ]);

    $this->actingAs($this->admin)
        ->get('/room-types')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('rooms/types/Index')
            ->has('roomTypes', 1)
            ->where('roomTypes.0.name', 'Deluxe Suite')
            ->where('roomTypes.0.rooms_count', 2)
            ->has('bedTypes')
            ->has('viewTypes')
            ->has('amenityOptions')
        );
});

test('an owner can create a room type and the code is generated from the name', function () {
    $this->actingAs($this->admin)
        ->post('/room-types', [
            'name' => 'Deluxe Suite',
            'description' => 'A larger room with a view.',
            'base_rate' => 95000,
            'max_adults' => 2,
            'max_children' => 1,
            'max_infants' => 0,
            'bed_count' => 1,
            'bed_type' => 'king',
            'size_sqm' => 42,
            'view_type' => 'city',
            'amenities' => ['wifi', 'minibar'],
            'is_active' => true,
            'is_public' => true,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $type = RoomType::query()->where('branch_id', $this->branch->id)->firstOrFail();

    expect($type->name)->toBe('Deluxe Suite')
        ->and($type->code)->toBe('DELUXE_SUITE')
        ->and($type->base_rate)->toBe(95000)
        ->and($type->max_occupancy)->toBe(3)
        ->and($type->max_adults)->toBe(2)
        ->and($type->max_children)->toBe(1)
        ->and($type->amenities)->toBe(['wifi', 'minibar'])
        ->and($type->is_public)->toBeTrue();
});

test('auto generated codes stay unique within a property', function () {
    RoomType::factory()->create([
        'branch_id' => $this->branch->id,
        'name' => 'Deluxe',
        'code' => 'DELUXE',
    ]);

    $this->actingAs($this->admin)
        ->post('/room-types', [
            'name' => 'Deluxe',
            'base_rate' => 50000,
            'max_adults' => 2,
            'bed_count' => 1,
            'bed_type' => 'queen',
            'is_active' => true,
            'is_public' => true,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(
        RoomType::query()->where('branch_id', $this->branch->id)->pluck('code')->all()
    )->toContain('DELUXE', 'DELUXE-2');
});

test('a duplicate supplied code is rejected', function () {
    RoomType::factory()->create([
        'branch_id' => $this->branch->id,
        'code' => 'DLX',
    ]);

    $this->actingAs($this->admin)
        ->post('/room-types', [
            'name' => 'Deluxe Two',
            'code' => 'DLX',
            'base_rate' => 50000,
            'max_adults' => 2,
            'bed_count' => 1,
            'bed_type' => 'queen',
            'is_active' => true,
            'is_public' => true,
        ])
        ->assertSessionHasErrors('code');
});

test('an owner can update a room type at their property', function () {
    $type = RoomType::factory()->create([
        'branch_id' => $this->branch->id,
        'name' => 'Standard',
        'code' => 'STD',
        'base_rate' => 30000,
    ]);

    $this->actingAs($this->admin)
        ->put("/room-types/{$type->id}", [
            'name' => 'Standard Plus',
            'code' => 'STD',
            'base_rate' => 35000,
            'max_adults' => 3,
            'bed_count' => 2,
            'bed_type' => 'twin',
            'is_active' => false,
            'is_public' => false,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $type->refresh();

    expect($type->name)->toBe('Standard Plus')
        ->and($type->base_rate)->toBe(35000)
        ->and($type->max_occupancy)->toBe(3)
        ->and($type->is_active)->toBeFalse()
        ->and($type->is_public)->toBeFalse();
});

test('staff cannot update a room type belonging to another property', function () {
    $type = RoomType::factory()->create(['branch_id' => $this->branch->id]);

    $otherBranch = Branch::factory()->create();
    $manager = User::factory()->create([
        'branch_id' => $otherBranch->id,
        'email_verified_at' => now(),
    ]);
    $manager->assignRole('Branch GM');
    $manager->branches()->syncWithoutDetaching([$otherBranch->id]);

    $this->actingAs($manager)
        ->put("/room-types/{$type->id}", [
            'name' => 'Hijacked',
            'base_rate' => 1,
            'max_adults' => 1,
            'bed_count' => 1,
            'bed_type' => 'single',
            'is_active' => true,
            'is_public' => true,
        ])
        ->assertForbidden();
});

test('a room type with rooms assigned cannot be deleted', function () {
    $type = RoomType::factory()->create(['branch_id' => $this->branch->id]);

    Room::factory()->create([
        'branch_id' => $this->branch->id,
        'room_type_id' => $type->id,
    ]);

    $this->actingAs($this->admin)
        ->delete("/room-types/{$type->id}")
        ->assertRedirect()
        ->assertSessionHas('toast');

    expect($type->fresh())->not->toBeNull();
    $this->assertNotSoftDeleted('room_types', ['id' => $type->id]);
});

test('a room type with active reservations cannot be deleted', function () {
    $type = RoomType::factory()->create(['branch_id' => $this->branch->id]);

    Reservation::factory()->confirmed()->create([
        'branch_id' => $this->branch->id,
        'room_type_id' => $type->id,
    ]);

    $this->actingAs($this->admin)
        ->delete("/room-types/{$type->id}")
        ->assertRedirect()
        ->assertSessionHas('toast');

    $this->assertNotSoftDeleted('room_types', ['id' => $type->id]);
});

test('an unused room type can be deleted', function () {
    $type = RoomType::factory()->create(['branch_id' => $this->branch->id]);

    $this->actingAs($this->admin)
        ->delete("/room-types/{$type->id}")
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $this->assertSoftDeleted('room_types', ['id' => $type->id]);
});

test('property owners can create and update room types at their property', function () {
    $owner = User::factory()->create([
        'branch_id' => $this->branch->id,
        'email_verified_at' => now(),
    ]);
    $owner->assignRole('Property Owner');
    $owner->branches()->syncWithoutDetaching([$this->branch->id]);

    expect($owner->can('rooms.manage'))->toBeTrue();

    $this->actingAs($owner)
        ->post('/room-types', [
            'name' => 'Owner Suite',
            'base_rate' => 125000,
            'max_adults' => 2,
            'bed_count' => 1,
            'bed_type' => 'king',
            'is_active' => true,
            'is_public' => true,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $type = RoomType::query()->where('branch_id', $this->branch->id)->firstOrFail();

    $this->actingAs($owner)
        ->put("/room-types/{$type->id}", [
            'name' => 'Owner Suite Renamed',
            'base_rate' => 130000,
            'max_adults' => 2,
            'bed_count' => 1,
            'bed_type' => 'king',
            'is_active' => true,
            'is_public' => true,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($type->fresh()->name)->toBe('Owner Suite Renamed')
        ->and($type->fresh()->base_rate)->toBe(130000);
});

test('branch managers can view room types but cannot change them', function () {
    $type = RoomType::factory()->create(['branch_id' => $this->branch->id]);

    $manager = User::factory()->create([
        'branch_id' => $this->branch->id,
        'email_verified_at' => now(),
    ]);
    $manager->assignRole('Branch GM');
    $manager->branches()->syncWithoutDetaching([$this->branch->id]);

    $this->actingAs($manager)
        ->get('/room-types')
        ->assertOk();

    $this->actingAs($manager)
        ->post('/room-types', [
            'name' => 'Blocked',
            'base_rate' => 1000,
            'max_adults' => 1,
            'bed_count' => 1,
            'bed_type' => 'single',
        ])
        ->assertForbidden();

    $this->actingAs($manager)
        ->delete("/room-types/{$type->id}")
        ->assertForbidden();
});
