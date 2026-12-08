<?php

use App\Models\Branch;
use App\Models\Guest;
use App\Models\GuestIdentityDocument;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use App\Services\IdentityService;
use App\Support\TenantDatabaseContext;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    Storage::fake('r2');

    $this->branchA = Branch::factory()->create();
    $this->branchB = Branch::factory()->create();

    $this->staffA = User::factory()->create(['branch_id' => $this->branchA->id]);
    $this->staffA->givePermissionTo(['guests.view', 'guests.view_pii', 'guests.update', 'guests.merge', 'crm.view', 'crm.manage', 'privacy.view']);
    $this->staffA->branches()->attach($this->branchA->id);

    $this->foreignGuest = Guest::factory()->forBranch($this->branchB)->create(['email' => 'shared@example.com']);
    $this->foreignDocument = (new IdentityService)->capture($this->foreignGuest, 'passport', 'B99887766', null);
});

it('hides another tenant\'s guest profile', function () {
    $this->actingAs($this->staffA)
        ->get(route('guests.profile', $this->foreignGuest))
        ->assertNotFound();
});

it('refuses to reveal or download another tenant\'s identity document', function (string $routeName) {
    $this->actingAs($this->staffA)
        ->get(route($routeName, $this->foreignDocument))
        ->assertNotFound();
})->with(['identity.reveal', 'identity.download']);

it('reveals an identity number to staff of the owning tenant', function () {
    $guest = Guest::factory()->forBranch($this->branchA)->create();
    $document = (new IdentityService)->capture($guest, 'nin', '12345678901', null);

    $this->actingAs($this->staffA)
        ->get(route('identity.reveal', $document))
        ->assertOk()
        ->assertJson(['number' => '12345678901']);
});

it('refuses to attach an identity document to another tenant\'s guest', function () {
    $this->actingAs($this->staffA)
        ->post(route('identity.store', $this->foreignGuest), ['doc_type' => 'passport', 'doc_number' => 'X1'])
        ->assertNotFound();

    expect(GuestIdentityDocument::where('guest_id', $this->foreignGuest->id)->count())->toBe(1);
});

it('refuses to merge another tenant\'s guest', function () {
    $ownGuest = Guest::factory()->forBranch($this->branchA)->create();

    $this->actingAs($this->staffA)
        ->post(route('guests.merges.store'), [
            'surviving_guest_id' => $ownGuest->id,
            'retired_guest_id' => $this->foreignGuest->id,
        ])
        ->assertNotFound();

    expect($this->foreignGuest->fresh()->master_guest_id)->toBeNull();
});

it('suggests merge candidates only from the guest\'s own tenant', function () {
    $twin = ['first_name' => 'Ada', 'last_name' => 'Obi', 'phone' => '+2348000000001', 'date_of_birth' => '1990-01-01'];
    $ownGuest = Guest::factory()->forBranch($this->branchA)->create($twin);
    $ownTwin = Guest::factory()->forBranch($this->branchA)->create($twin);
    Guest::factory()->forBranch($this->branchB)->create($twin);

    $this->actingAs($this->staffA)
        ->getJson(route('guests.merges.suggest', $ownGuest))
        ->assertOk()
        ->assertJsonCount(1, 'candidates')
        ->assertJsonPath('candidates.0.id', $ownTwin->id);
});

it('rejects loyalty enrolment of another tenant\'s guest', function () {
    $this->actingAs($this->staffA)
        ->post(route('crm.enroll', $this->branchA), ['guest_id' => $this->foreignGuest->id])
        ->assertSessionHasErrors('guest_id');

    expect($this->foreignGuest->loyaltyAccount()->exists())->toBeFalse();
});

it('refuses loyalty pages of a property the user does not work at', function () {
    $sameTenantBranch = Branch::factory()->create(['tenant_id' => $this->branchA->tenant_id]);

    $this->actingAs($this->staffA)
        ->get(route('crm.index', $sameTenantBranch))
        ->assertForbidden();
});

it('rejects a DSAR intake for another tenant\'s guest', function () {
    $this->actingAs($this->staffA)
        ->post(route('dsar.store', $this->branchA), ['guest_id' => $this->foreignGuest->id, 'kind' => 'access'])
        ->assertSessionHasErrors('guest_id');
});

it('does not export another tenant\'s guest or an unrelated anonymised guest', function () {
    Guest::factory()->forBranch($this->branchA)->create(['email' => 'abc@deleted.local']);

    $this->actingAs($this->staffA)
        ->get(route('admin.guest.export', ['email' => 'shared@example.com']))
        ->assertNotFound();
});

it('creates the tenant\'s own guest instead of reusing another tenant\'s profile', function () {
    $admin = $this->makeAdminUser($this->branchA);
    $roomType = RoomType::factory()->create(['branch_id' => $this->branchA->id]);
    Room::factory()->create(['branch_id' => $this->branchA->id, 'room_type_id' => $roomType->id, 'status' => 'available']);

    $this->actingAs($admin)->post(route('reservations.store'), [
        'branch_id' => $this->branchA->id,
        'room_type_id' => $roomType->id,
        'guest_name' => 'Shared Person',
        'guest_email' => 'shared@example.com',
        'adults' => 1,
        'children' => 0,
        'check_in_date' => now()->addDay()->toDateString(),
        'check_out_date' => now()->addDays(2)->toDateString(),
    ])->assertSessionHasNoErrors()->assertRedirect();

    $reservation = Reservation::where('branch_id', $this->branchA->id)->sole();

    expect($reservation->guest_id)->not->toBe($this->foreignGuest->id)
        ->and($reservation->guest->tenant_id)->toBe($this->branchA->tenant_id);
});

it('refuses a reservation pointing at another tenant\'s guest', function () {
    $admin = $this->makeAdminUser($this->branchA);
    $roomType = RoomType::factory()->create(['branch_id' => $this->branchA->id]);

    $this->actingAs($admin)->post(route('reservations.store'), [
        'branch_id' => $this->branchA->id,
        'room_type_id' => $roomType->id,
        'guest_id' => $this->foreignGuest->id,
        'guest_name' => 'Shared Person',
        'adults' => 1,
        'children' => 0,
        'check_in_date' => now()->addDay()->toDateString(),
        'check_out_date' => now()->addDays(2)->toDateString(),
    ])->assertNotFound();

    expect(Reservation::count())->toBe(0);
});

it('stops the database linking a row to another tenant\'s guest', function () {
    expect(fn () => Reservation::factory()->forBranch($this->branchA->id)->create(['guest_id' => $this->foreignGuest->id]))
        ->toThrow(QueryException::class, 'belongs to another tenant');
});

it('stops the database moving a guest to another tenant', function () {
    expect(fn () => $this->foreignGuest->forceFill(['tenant_id' => $this->branchA->tenant_id])->save())
        ->toThrow(QueryException::class, 'cannot change owner');
});

it('gives child rows the tenant of their guest', function () {
    expect($this->foreignDocument->fresh()->getAttribute('tenant_id'))->toBe($this->branchB->tenant_id);
});

it('hides another tenant\'s guests under row-level security', function () {
    $visible = app(TenantDatabaseContext::class)->run(
        null,
        $this->branchA->tenant_id,
        fn (): array => withRlsRuntimeRole(fn (): array => [
            Guest::whereKey($this->foreignGuest->id)->exists(),
            GuestIdentityDocument::whereKey($this->foreignDocument->id)->exists(),
        ]),
        actorType: 'test',
    );

    expect($visible)->toBe([false, false]);
});

it('splits a guest shared by two tenants into one profile per tenant when migrating', function () {
    $migrationPath = database_path('migrations');
    $guestMigration = require $migrationPath.'/2026_11_23_164151_isolate_guest_data_per_tenant.php';
    $consumerMigration = require $migrationPath.'/2026_11_23_165420_stop_api_consumer_ids_matching_user_rls_policies.php';
    $retentionMigration = require $migrationPath.'/2026_11_23_165704_scope_retention_policies_to_tenants.php';
    $retentionMigration->down();
    $consumerMigration->down();
    $guestMigration->down();

    $sharedGuestId = DB::table('guests')->insertGetId([
        'first_name' => 'Shared', 'last_name' => 'Traveller', 'email' => 'traveller@example.com',
        'vip_status' => 'none', 'total_stays' => 0, 'total_nights' => 0, 'total_spent' => 0,
        'currency_code' => 'NGN', 'preferred_language' => 'en', 'preferred_currency' => 'NGN',
    ]);
    $stayAtA = Reservation::factory()->forBranch($this->branchA->id)->create(['guest_id' => $sharedGuestId]);
    $stayAtB = Reservation::factory()->forBranch($this->branchB->id)->create(['guest_id' => $sharedGuestId]);
    $documentId = DB::table('guest_identity_documents')->insertGetId([
        'guest_id' => $sharedGuestId, 'doc_type' => 'passport', 'ocr_status' => 'manual',
    ]);

    $guestMigration->up();
    $consumerMigration->up();
    $retentionMigration->up();

    $ownerTenantId = min($this->branchA->tenant_id, $this->branchB->tenant_id);
    $otherTenantId = max($this->branchA->tenant_id, $this->branchB->tenant_id);
    $copy = Guest::forTenant($otherTenantId)->forEmail('traveller@example.com')->sole();

    expect(Guest::find($sharedGuestId)->tenant_id)->toBe($ownerTenantId)
        ->and($copy->id)->not->toBe($sharedGuestId)
        ->and($copy->full_name)->toBe('Shared Traveller')
        ->and([$stayAtA->fresh()->guest_id, $stayAtB->fresh()->guest_id])->toContain($sharedGuestId, $copy->id)
        ->and(Reservation::where('tenant_id', $otherTenantId)->value('guest_id'))->toBe($copy->id)
        ->and(DB::table('guest_identity_documents')->where('id', $documentId)->value('tenant_id'))->toBe($ownerTenantId);
});
