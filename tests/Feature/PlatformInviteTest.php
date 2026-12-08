<?php

use App\Models\Branch;
use App\Models\Invite;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

uses(RefreshDatabase::class);

function platformInviteManager(TestCase $test, array $roles = []): User
{
    $test->seed(RoleSeeder::class);
    $user = User::factory()->create(['is_global_admin' => false]);
    foreach ($roles as $role) {
        $user->assignRole($role);
    }

    return $user;
}

test('a user without platform access cannot invite a property user', function () {
    $tenant = Tenant::factory()->create();
    $actor = User::factory()->create();

    $this->actingAs($actor)
        ->post(route('platform.tenants.invites.store', ['tenant' => $tenant->id]), [
            'email' => 'frontdesk@example.com',
            'role' => 'Front Desk',
            'expires_at' => now()->addDays(7)->toDateTimeString(),
        ])
        ->assertForbidden();

    $this->assertDatabaseCount('invites', 0);
});

test('a platform onboarding manager can create an invite', function () {
    Notification::fake();
    $tenant = Tenant::factory()->create();
    $manager = platformInviteManager($this, ['Onboarding / Success Manager']);

    $response = $this->actingAs($manager)
        ->post(route('platform.tenants.invites.store', ['tenant' => $tenant->id]), [
            'email' => 'frontdesk@example.com',
            'role' => 'Front Desk',
            'expires_at' => now()->addDays(7)->toDateTimeString(),
        ]);

    $response->assertRedirect();
    $invite = Invite::query()->where('email', 'frontdesk@example.com')->first();

    expect($invite)->not->toBeNull()
        ->and($invite->status)->toBe('pending');
});

test('a platform onboarding manager can list and revoke tenant invites', function () {
    $tenant = Tenant::factory()->create();
    $manager = platformInviteManager($this, ['Onboarding / Success Manager']);
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);
    $invite = Invite::factory()->create([
        'branch_id' => $branch->id,
        'status' => 'pending',
    ]);

    $this->actingAs($manager)
        ->get(route('platform.tenants.invites.index', ['tenant' => $tenant->id]))
        ->assertOk();

    $this->actingAs($manager)
        ->delete(route('platform.tenants.invites.destroy', ['tenant' => $tenant->id, 'invite' => $invite->id]))
        ->assertRedirect();

    expect($invite->fresh()->status)->toBe('revoked');
});
