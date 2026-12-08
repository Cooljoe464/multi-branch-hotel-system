<?php

use App\Models\Branch;
use App\Models\User;
use App\Services\Platform\SupportAccessService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function platformAccessAuditTenantAdmin(Branch $branch): User
{
    $user = User::factory()->create(['branch_id' => $branch->id]);
    $user->assignRole('Global Admin');
    $user->branches()->syncWithoutDetaching([$branch->id]);

    return $user;
}

function platformAccessAuditSupportUser(): User
{
    $user = User::factory()->create([
        'two_factor_confirmed_at' => now(),
        'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
    ]);
    $user->assignRole('Support Lead');

    return $user;
}

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

test('platform support access is recorded in the tenant activity trail', function () {
    $branch = Branch::factory()->create();
    $support = platformAccessAuditSupportUser();

    app(SupportAccessService::class)->open($support, $branch->tenant_id, 'read', 'Billing discrepancy');

    $this->actingAs(platformAccessAuditTenantAdmin($branch))
        ->get('/audit/platform-access')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('audit/PlatformAccess')
            ->has('events', 1)
            ->where('events.0.event', 'opened')
            ->where('events.0.properties.scope', 'read')
            ->where('events.0.properties.support_user_email', $support->email)
            ->where('events.0.properties.reason', 'Billing discrepancy')
        );
});

test('a tenant never sees another tenant platform access events', function () {
    $branchA = Branch::factory()->create();
    $branchB = Branch::factory()->create();
    $support = platformAccessAuditSupportUser();

    app(SupportAccessService::class)->open($support, $branchA->tenant_id, 'read', 'Tenant A review');
    app(SupportAccessService::class)->open($support, $branchB->tenant_id, 'read', 'Tenant B review');

    $this->actingAs(platformAccessAuditTenantAdmin($branchA))
        ->get('/audit/platform-access')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('events', 1)
            ->where('events.0.properties.reason', 'Tenant A review')
        );
});

test('revoking support access is also recorded for the tenant', function () {
    $branch = Branch::factory()->create();
    $support = platformAccessAuditSupportUser();
    $session = app(SupportAccessService::class)->open($support, $branch->tenant_id, 'read', 'Billing discrepancy');

    app(SupportAccessService::class)->revoke($session);

    $this->actingAs(platformAccessAuditTenantAdmin($branch))
        ->get('/audit/platform-access')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('events', 2)
            ->where('events.0.event', 'revoked')
        );
});

test('a user without audit permission cannot open the platform access log', function () {
    $branch = Branch::factory()->create();
    $user = User::factory()->create(['branch_id' => $branch->id]);
    $user->branches()->syncWithoutDetaching([$branch->id]);

    $this->actingAs($user)->get('/audit/platform-access')->assertForbidden();
});
