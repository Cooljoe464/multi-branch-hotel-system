<?php

use App\Models\Branch;
use App\Models\RoomType;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('public');
    $this->seed(RoleSeeder::class);

    $this->branch = Branch::factory()->create();
    $this->admin = $this->makeAdminUser($this->branch);
    $this->roomType = RoomType::factory()->create(['branch_id' => $this->branch->id]);
});

test('room type photos are stored on the public disk', function () {
    $this->actingAs($this->admin)
        ->post("/room-types/{$this->roomType->id}/images", [
            'images' => [
                UploadedFile::fake()->image('room-one.jpg', 1200, 800),
                UploadedFile::fake()->image('room-two.png', 1200, 800),
            ],
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $roomType = $this->roomType->fresh();

    expect($roomType->images)->toHaveCount(2);

    foreach ($roomType->images as $path) {
        Storage::disk('public')->assertExists($path);
    }

    expect($roomType->image_urls)->toHaveCount(2);
});

test('a single room type photo can be removed', function () {
    $path = UploadedFile::fake()
        ->image('room.jpg', 1200, 800)
        ->store("room-types/{$this->roomType->id}", 'public');

    $this->roomType->update(['images' => [$path]]);

    $this->actingAs($this->admin)
        ->delete("/room-types/{$this->roomType->id}/images", ['path' => $path])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($this->roomType->fresh()->images)->toBe([]);
    Storage::disk('public')->assertMissing($path);
});

test('staff from another property cannot upload photos', function () {
    $otherBranch = Branch::factory()->create();
    $manager = User::factory()->create([
        'branch_id' => $otherBranch->id,
        'email_verified_at' => now(),
    ]);
    $manager->assignRole('Branch GM');
    $manager->branches()->syncWithoutDetaching([$otherBranch->id]);

    $this->actingAs($manager)
        ->post("/room-types/{$this->roomType->id}/images", [
            'images' => [UploadedFile::fake()->image('room.jpg', 1200, 800)],
        ])
        ->assertForbidden();
});

test('property owners can upload and remove room type photos', function () {
    $owner = User::factory()->create([
        'branch_id' => $this->branch->id,
        'email_verified_at' => now(),
    ]);
    $owner->assignRole('Property Owner');
    $owner->branches()->syncWithoutDetaching([$this->branch->id]);

    expect($owner->can('rooms.manage'))->toBeTrue();

    $this->actingAs($owner)
        ->post("/room-types/{$this->roomType->id}/images", [
            'images' => [UploadedFile::fake()->image('owner-photo.jpg', 1200, 800)],
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $path = $this->roomType->fresh()->images[0];

    Storage::disk('public')->assertExists($path);

    $this->actingAs($owner)
        ->delete("/room-types/{$this->roomType->id}/images", ['path' => $path])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($this->roomType->fresh()->images)->toBe([]);
});

test('roles with only rooms view can see photos but not change them', function () {
    $path = UploadedFile::fake()
        ->image('room.jpg', 1200, 800)
        ->store("room-types/{$this->roomType->id}", 'public');

    $this->roomType->update(['images' => [$path]]);

    $manager = User::factory()->create([
        'branch_id' => $this->branch->id,
        'email_verified_at' => now(),
    ]);
    $manager->assignRole('Branch GM');
    $manager->branches()->syncWithoutDetaching([$this->branch->id]);

    $this->actingAs($manager)
        ->get('/rooms')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('rooms/Index')
            ->has('roomTypes', 1)
            ->has('roomTypes.0.image_urls', 1)
        );

    $this->actingAs($manager)
        ->post("/room-types/{$this->roomType->id}/images", [
            'images' => [UploadedFile::fake()->image('blocked.jpg', 1200, 800)],
        ])
        ->assertForbidden();

    $this->actingAs($manager)
        ->delete("/room-types/{$this->roomType->id}/images", ['path' => $path])
        ->assertForbidden();
});
