<?php

use App\Models\Tenant;
use App\Models\User;
use App\Services\Platform\PlatformAuditLogger;
use App\Services\Platform\PlatformAuditService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(RefreshDatabase::class);

function platformSecurityHead(TestCase $test): User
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

test('a platform head can open the platform security audit surface', function () {
    $this->actingAs(platformSecurityHead($this))
        ->get('/platform/security/audit')
        ->assertOk();
});

test('a platform head lists audit events for a tenant', function () {
    $this->actingAs(platformSecurityHead($this));

    $actor = User::factory()->create();
    $tenant = Tenant::factory()->create();
    $event = app(PlatformAuditLogger::class)->record($actor, 'tenants', 'suspend', 'tenant', 1, $tenant->id, 'Compliance review');

    $events = app(PlatformAuditService::class)->events(tenantId: $tenant->id);

    expect($events)->toHaveCount(1)
        ->and($events->first()->id)->toBe($event->id)
        ->and($events->first()->action)->toBe('suspend');
});

test('a platform head can export the platform audit trail as csv', function () {
    $this->actingAs(platformSecurityHead($this));

    $this->get('/platform/security/audit/export')
        ->assertOk();
});

test('a user without platform security manage permission cannot export the audit trail', function () {
    $this->seed(RoleSeeder::class);
    $supportLead = User::factory()->create([
        'two_factor_confirmed_at' => now(),
        'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
    ]);
    $supportLead->assignRole('Support Lead');

    $this->actingAs($supportLead)->get('/platform/security/audit/export')->assertForbidden();
});

test('a platform head can filter audit events by area', function () {
    $this->actingAs(platformSecurityHead($this));

    app(PlatformAuditLogger::class)->record(User::factory()->create(), 'support', 'access.opened', 'support_access_session', 1, null, 'Support review');

    $events = app(PlatformAuditService::class)->events(area: 'billing');

    expect($events)->toHaveCount(0);
});
