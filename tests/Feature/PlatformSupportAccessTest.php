<?php

use App\Models\SupportAccessSession;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Platform\PlatformMetricsService;
use App\Services\Platform\SupportAccessService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(RefreshDatabase::class);

function platformSupportLead(TestCase $test): User
{
    $test->seed(RoleSeeder::class);
    $user = User::factory()->create([
        'two_factor_confirmed_at' => now(),
        'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
    ]);
    $user->assignRole('Support Lead');

    return $user;
}

function platformSupportHead(TestCase $test): User
{
    $test->seed(RoleSeeder::class);
    $user = User::factory()->create([
        'is_global_admin' => true,
        'two_factor_confirmed_at' => now(),
        'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
    ]);
    $user->assignRole('Global Admin');

    return $user;
}

test('a support lead opens a time-boxed support access session and can revoke it', function () {
    $supportUser = platformSupportLead($this);
    $tenant = Tenant::factory()->create();

    $session = app(SupportAccessService::class)->open($supportUser, $tenant->id, 'read', 'Billing discrepancy');

    expect($session)->not->toBeNull()
        ->and($session->status)->toBe(SupportAccessSession::STATUS_ACTIVE)
        ->and($session->scope)->toBe('read')
        ->and(app(SupportAccessService::class)->activeFor($supportUser, $tenant->id)?->id)->toBe($session->id);

    app(SupportAccessService::class)->revoke($session);

    expect(app(SupportAccessService::class)->activeFor($supportUser, $tenant->id))->toBeNull();
});

test('an expired support access session is not active', function () {
    $supportUser = platformSupportLead($this);
    $tenant = Tenant::factory()->create();

    SupportAccessSession::create([
        'support_user_id' => $supportUser->id,
        'tenant_id' => $tenant->id,
        'scope' => 'read',
        'status' => SupportAccessSession::STATUS_ACTIVE,
        'expires_at' => now()->subHour(),
    ]);

    expect(app(SupportAccessService::class)->activeFor($supportUser, $tenant->id))->toBeNull();
});

test('a platform head can open support access through the console route', function () {
    $this->actingAs(platformSupportHead($this));
    $tenant = Tenant::factory()->create();

    $this->post("/platform/tenants/{$tenant->id}/support/access", [
        'scope' => 'read',
        'reason' => 'Billing dispute',
    ])->assertRedirect();

    expect(SupportAccessSession::query()->count())->toBe(1);
});

test('a platform head can revoke an open support access session', function () {
    $supportUser = platformSupportLead($this);
    $tenant = Tenant::factory()->create();
    $session = app(SupportAccessService::class)->open($supportUser, $tenant->id, 'read', 'Billing dispute');

    $this->actingAs(platformSupportHead($this))
        ->post("/platform/support/access/{$session->id}/revoke")
        ->assertRedirect();

    expect($session->fresh()->status)->toBe(SupportAccessSession::STATUS_REVOKED);
});

test('a user without support manage permission cannot open support access', function () {
    $this->seed(RoleSeeder::class);
    $tenant = Tenant::factory()->create();

    $this->actingAs(User::factory()->create())
        ->post("/platform/tenants/{$tenant->id}/support/access", [
            'scope' => 'read',
            'reason' => 'Billing dispute',
        ])->assertForbidden();

    expect(SupportAccessSession::query()->count())->toBe(0);
});

test('the platform ops metrics surface counts active support sessions', function () {
    $supportUser = platformSupportLead($this);
    $tenant = Tenant::factory()->create();
    $session = app(SupportAccessService::class)->open($supportUser, $tenant->id, 'read', 'Billing dispute');

    expect(app(PlatformMetricsService::class)->activeSupportSessions())->toBe(1);

    app(SupportAccessService::class)->revoke($session);

    expect(app(PlatformMetricsService::class)->activeSupportSessions())->toBe(0);
});
