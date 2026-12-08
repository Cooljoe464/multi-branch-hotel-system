<?php

use App\Models\Branch;
use App\Models\RoomType;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);

    $this->branch = Branch::factory()->create();
    $this->admin = $this->makeAdminUser($this->branch);
});

test('a percent adjustment rescales every room type rate', function () {
    $typeA = RoomType::factory()->create([
        'branch_id' => $this->branch->id,
        'name' => 'Standard',
        'code' => 'STD',
        'slug' => 'standard',
        'base_rate' => 100000,
    ]);
    $typeB = RoomType::factory()->create([
        'branch_id' => $this->branch->id,
        'name' => 'Deluxe',
        'code' => 'DLX',
        'slug' => 'deluxe',
        'base_rate' => 250000,
    ]);

    $this->actingAs($this->admin)
        ->post('/room-types/bulk-price', [
            'mode' => 'percent',
            'value' => 10,
            'apply_to_all' => true,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($typeA->fresh()->base_rate)->toBe(110000)
        ->and($typeB->fresh()->base_rate)->toBe(275000);
});

test('a fixed adjustment sets every selected room type rate', function () {
    $typeA = RoomType::factory()->create([
        'branch_id' => $this->branch->id,
        'name' => 'Standard',
        'code' => 'STD',
        'slug' => 'standard',
        'base_rate' => 100000,
    ]);
    $typeB = RoomType::factory()->create([
        'branch_id' => $this->branch->id,
        'name' => 'Deluxe',
        'code' => 'DLX',
        'slug' => 'deluxe',
        'base_rate' => 250000,
    ]);

    $this->actingAs($this->admin)
        ->post('/room-types/bulk-price', [
            'mode' => 'fixed',
            'value' => 75000,
            'room_type_ids' => [$typeA->id, $typeB->id],
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($typeA->fresh()->base_rate)->toBe(75000)
        ->and($typeB->fresh()->base_rate)->toBe(75000);
});

test('the adjustment requires a mode and a value', function () {
    $this->actingAs($this->admin)
        ->post('/room-types/bulk-price', ['mode' => 'percent'])
        ->assertSessionHasErrors('value');

    $this->actingAs($this->admin)
        ->post('/room-types/bulk-price', ['value' => 10])
        ->assertSessionHasErrors('mode');
});

test('branch managers cannot adjust room type prices', function () {
    $type = RoomType::factory()->create([
        'branch_id' => $this->branch->id,
        'name' => 'Standard',
        'code' => 'STD',
        'slug' => 'standard',
    ]);

    $manager = User::factory()->create([
        'branch_id' => $this->branch->id,
        'email_verified_at' => now(),
    ]);
    $manager->assignRole('Branch GM');
    $manager->branches()->syncWithoutDetaching([$this->branch->id]);

    $this->actingAs($manager)
        ->post('/room-types/bulk-price', [
            'mode' => 'percent',
            'value' => 10,
            'apply_to_all' => true,
        ])->assertForbidden();

    expect($type->fresh()->base_rate)->not->toBe(110000);
});
