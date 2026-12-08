<?php

use App\Models\Branch;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

function sameTenantBranches(): array
{
    $tenant = Tenant::factory()->create();

    return [
        'source' => Branch::factory()->create(['tenant_id' => $tenant->id]),
        'target' => Branch::factory()->create(['tenant_id' => $tenant->id]),
    ];
}

test('a room type can be copied to the current property', function () {
    $branches = sameTenantBranches();
    $sourceType = RoomType::factory()->create([
        'branch_id' => $branches['source']->id,
        'name' => 'Standard',
        'code' => 'STD',
        'slug' => 'standard',
        'base_rate' => 100000,
    ]);

    $admin = $this->makeAdminUser($branches['target'], ['is_global_admin' => true]);

    $this->actingAs($admin)
        ->post('/room-types/copy', [
            'source_branch_id' => $branches['source']->id,
            'room_type_ids' => [$sourceType->id],
            'copy_rooms' => false,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $copied = RoomType::query()
        ->where('branch_id', $branches['target']->id)
        ->where('name', 'Standard')
        ->firstOrFail();

    expect($copied->base_rate)->toBe(100000)
        ->and($copied->is_public)->toBeFalse()
        ->and($copied->slug)->not->toBeNull();
});

test('copied rooms keep their attributes with the given prefix', function () {
    $branches = sameTenantBranches();
    $sourceType = RoomType::factory()->create([
        'branch_id' => $branches['source']->id,
        'name' => 'Standard',
        'code' => 'STD',
        'slug' => 'standard',
    ]);
    $room = Room::factory()->create([
        'branch_id' => $branches['source']->id,
        'room_type_id' => $sourceType->id,
    ]);

    $admin = $this->makeAdminUser($branches['target'], ['is_global_admin' => true]);

    $this->actingAs($admin)
        ->post('/room-types/copy', [
            'source_branch_id' => $branches['source']->id,
            'room_type_ids' => [$sourceType->id],
            'copy_rooms' => true,
            'room_number_prefix' => 'C',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $copiedType = RoomType::query()
        ->where('branch_id', $branches['target']->id)
        ->where('name', 'Standard')
        ->firstOrFail();

    $copiedRoom = Room::query()
        ->where('branch_id', $branches['target']->id)
        ->where('room_type_id', $copiedType->id)
        ->firstOrFail();

    expect($copiedRoom->number)->toBe('C'.$room->number)
        ->and($copiedRoom->floor)->toBe($room->floor)
        ->and($copiedRoom->is_accessible)->toBe($room->is_accessible)
        ->and($copiedRoom->is_smoking)->toBe($room->is_smoking)
        ->and($copiedRoom->status)->toBe('available');
});

test('copying from a property of another tenant is rejected', function () {
    $sourceType = RoomType::factory()->create();
    $target = Branch::factory()->create();
    $admin = $this->makeAdminUser($target);

    $this->actingAs($admin)
        ->post('/room-types/copy', [
            'source_branch_id' => $sourceType->branch_id,
            'room_type_ids' => [$sourceType->id],
            'copy_rooms' => false,
        ])
        ->assertSessionHasErrors('source_branch_id');
});

test('a user without access to the source property gets a 403', function () {
    $branches = sameTenantBranches();
    $sourceType = RoomType::factory()->create([
        'branch_id' => $branches['source']->id,
        'name' => 'Standard',
        'code' => 'STD',
        'slug' => 'standard',
    ]);

    $target = $branches['target'];
    $user = User::factory()->create(['branch_id' => $target->id]);
    $user->assignRole('Property Owner');
    $user->branches()->syncWithoutDetaching([$target->id]);

    $this->actingAs($user)
        ->post('/room-types/copy', [
            'source_branch_id' => $branches['source']->id,
            'room_type_ids' => [$sourceType->id],
            'copy_rooms' => false,
        ])->assertForbidden();
});
