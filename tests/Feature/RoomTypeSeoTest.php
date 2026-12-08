<?php

use App\Models\Branch;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\SitemapSetting;
use App\Services\PublicApiKeyService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);

    $this->branch = Branch::factory()->create();
    $this->admin = $this->makeAdminUser($this->branch);
});

test('creating a room type without a slug generates one from the name', function () {
    $this->actingAs($this->admin)
        ->post('/room-types', [
            'name' => 'Deluxe Suite',
            'base_rate' => 95000,
            'max_adults' => 2,
            'bed_count' => 1,
            'bed_type' => 'king',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $type = RoomType::query()
        ->where('branch_id', $this->branch->id)
        ->firstOrFail();

    expect($type->slug)->toBe('deluxe-suite');
});

test('the slug can be provided explicitly and must be unique per branch', function () {
    $this->actingAs($this->admin)
        ->post('/room-types', [
            'name' => 'Deluxe Suite',
            'code' => 'DLX',
            'slug' => 'luxury',
            'base_rate' => 95000,
            'max_adults' => 2,
            'bed_count' => 1,
            'bed_type' => 'king',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $this->actingAs($this->admin)
        ->post('/room-types', [
            'name' => 'Other Suite',
            'base_rate' => 50000,
            'max_adults' => 2,
            'bed_count' => 1,
            'bed_type' => 'queen',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $duplicate = $this->actingAs($this->admin)
        ->post('/room-types', [
            'name' => 'Third Suite',
            'slug' => 'luxury',
            'base_rate' => 30000,
            'max_adults' => 2,
            'bed_count' => 1,
            'bed_type' => 'single',
        ]);

    $duplicate->assertSessionHasErrors('slug');

    $this->assertDatabaseMissing('room_types', ['name' => 'Third Suite', 'slug' => 'luxury']);
});

test('the room type page exposes the slug and public url', function () {
    $type = RoomType::factory()->create([
        'branch_id' => $this->branch->id,
        'name' => 'Deluxe Suite',
        'code' => 'DLX',
        'slug' => 'deluxe-suite',
        'is_public' => true,
    ]);

    $response = $this->actingAs($this->admin)
        ->get('/room-types')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('rooms/types/Index')
            ->has('roomTypes', 1)
            ->where('roomTypes.0.slug', 'deluxe-suite')
        );

    expect($response->viewData('page')['props']['roomTypes'][0]['public_url'])
        ->toBe(route('booking.room-type', [
            'branch' => $this->branch->slug,
            'room_type' => 'deluxe-suite',
        ]));
});

test('the public room type page renders for an active public type', function () {
    $branch = Branch::factory()->create();
    $type = RoomType::factory()->create([
        'branch_id' => $branch->id,
        'name' => 'Deluxe Suite',
        'code' => 'DLX',
        'slug' => 'deluxe-suite',
        'is_public' => true,
    ]);

    $response = $this->get('/book/'.$branch->slug.'/'.$type->slug);

    $response->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('booking/RoomType')
            ->has('roomType')
            ->where('roomType.name', 'Deluxe Suite')
        );
});

test('the public room type page is not reachable for hidden, inactive or unknown slugs', function () {
    $branch = Branch::factory()->create();

    $hidden = RoomType::factory()->create([
        'branch_id' => $branch->id,
        'name' => 'Hidden Suite',
        'code' => 'HIDE',
        'slug' => 'hidden-suite',
        'is_public' => false,
    ]);

    $inactive = RoomType::factory()->create([
        'branch_id' => $branch->id,
        'name' => 'Inactive Suite',
        'code' => 'INAC',
        'slug' => 'inactive-suite',
        'is_active' => false,
    ]);

    $this->get('/book/'.$branch->slug.'/hidden-suite')->assertNotFound();
    $this->get('/book/'.$branch->slug.'/inactive-suite')->assertNotFound();
    $this->get('/book/'.$branch->slug.'/missing-suite')->assertNotFound();

    expect($hidden->is_public)->toBeFalse()
        ->and($inactive->is_active)->toBeFalse();
});

test('the sitemap includes public room type pages', function () {
    $type = RoomType::factory()->create([
        'branch_id' => $this->branch->id,
        'name' => 'Deluxe Suite',
        'code' => 'DLX',
        'slug' => 'deluxe-suite',
        'is_public' => true,
    ]);

    $urls = SitemapSetting::instance()->urls();

    $expected = route('booking.room-type', [
        'branch' => $this->branch->slug,
        'room_type' => $type->slug,
    ]);

    expect(collect($urls)->pluck('loc'))->toContain($expected);
});

test('the public API room types expose the slug and public url and exclude hidden types', function () {
    $branch = Branch::factory()->create();
    RoomType::factory()->create([
        'branch_id' => $branch->id,
        'name' => 'Deluxe Suite',
        'code' => 'DLX',
        'slug' => 'deluxe-suite',
        'is_public' => true,
    ]);
    RoomType::factory()->create([
        'branch_id' => $branch->id,
        'name' => 'Hidden Suite',
        'code' => 'HID',
        'slug' => 'hidden-suite',
        'is_public' => false,
    ]);

    ['secret' => $secret] = app(PublicApiKeyService::class)
        ->issue($branch, ['scopes' => ['availability.view']]);

    $response = $this->withHeaders(['X-API-Key' => $secret])
        ->getJson('/public/v1/room-types');

    $response->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.slug', 'deluxe-suite')
        ->assertJsonPath('data.0.url', route('booking.room-type', [
            'branch' => $branch->slug,
            'room_type' => 'deluxe-suite',
        ]));
});

test('the room type page includes tonight availability and effective rates', function () {
    $type = RoomType::factory()->create([
        'branch_id' => $this->branch->id,
        'name' => 'Deluxe Suite',
        'code' => 'DLX',
        'slug' => 'deluxe-suite',
    ]);
    Room::factory()->count(2)->create([
        'branch_id' => $this->branch->id,
        'room_type_id' => $type->id,
    ]);

    $this->actingAs($this->admin)
        ->get('/room-types')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('rooms/types/Index')
            ->has('roomTypes', 1)
            ->where('roomTypes.0.available_count', 2)
            ->where('roomTypes.0.effective_rate', $type->base_rate)
            ->has('ratePlans')
            ->has('today')
        );
});

test('the public search exposes the slug and public url for each room type', function () {
    $branch = Branch::factory()->create();
    $type = RoomType::factory()->create([
        'branch_id' => $branch->id,
        'name' => 'Deluxe Suite',
        'code' => 'DLX',
        'slug' => 'deluxe-suite',
    ]);
    Room::factory()->create([
        'branch_id' => $branch->id,
        'room_type_id' => $type->id,
    ]);

    $response = $this->postJson('/book/search', [
        'branch_id' => $branch->id,
        'check_in' => now()->addDays(7)->toDateString(),
        'check_out' => now()->addDays(9)->toDateString(),
        'adults' => 1,
        'children' => 0,
    ]);

    $response->assertOk()
        ->assertJsonFragment(['slug' => 'deluxe-suite'])
        ->assertJsonFragment([
            'public_url' => route('booking.room-type', [
                'branch' => $branch->slug,
                'room_type' => 'deluxe-suite',
            ]),
        ]);
});
