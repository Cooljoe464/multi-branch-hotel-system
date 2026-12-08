<?php

use App\Models\PlatformAuditEvent;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Platform\ApprovalService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(RefreshDatabase::class);

function platformTenantLifecycleHead(TestCase $test): User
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

function platformTenantLifecycleSecondApprover(): User
{
    $approver = User::factory()->create([
        'is_global_admin' => true,
        'two_factor_confirmed_at' => now(),
        'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
    ]);
    $approver->assignRole('Global Admin');

    return $approver;
}

test('forbids a user without platform access from the platform tenants surface', function () {
    $this->actingAs(User::factory()->create())->get('/platform/tenants')->assertForbidden();
});

test('allows a platform head to open the platform tenants surface', function () {
    $this->actingAs(platformTenantLifecycleHead($this))->get('/platform/tenants')->assertOk();
});

test('a platform head can suspend a tenant through the console', function () {
    $this->actingAs(platformTenantLifecycleHead($this));
    $tenant = Tenant::factory()->create();

    $this->post("/platform/tenants/{$tenant->id}/suspend", [
        'reason' => 'Compliance hold',
    ])->assertRedirect();

    expect($tenant->fresh()->status)->toBe(Tenant::STATUS_SUSPENDED)
        ->and(PlatformAuditEvent::query()->where('action', 'suspend')->exists())->toBeTrue();
});

test('a tenant suspension without an approved second approver is rejected', function () {
    $this->actingAs(platformTenantLifecycleHead($this));
    $tenant = Tenant::factory()->create();
    $approval = app(ApprovalService::class)->create(
        'platform.tenants.suspend',
        ['tenant_id' => $tenant->id, 'reason' => 'Compliance hold'],
        User::factory()->create(['is_global_admin' => true]),
    );

    $this->post("/platform/tenants/{$tenant->id}/suspend", [
        'reason' => 'Compliance hold',
        'approval_request_id' => $approval->id,
    ])->assertRedirect();

    expect($tenant->fresh()->status)->toBe(Tenant::STATUS_ACTIVE);
});

test('an approved second approver allows the tenant suspension to proceed', function () {
    $requester = platformTenantLifecycleHead($this);
    $approver = platformTenantLifecycleSecondApprover();
    $tenant = Tenant::factory()->create();
    $approval = app(ApprovalService::class)->create(
        'platform.tenants.suspend',
        ['tenant_id' => $tenant->id, 'reason' => 'Compliance hold'],
        $requester,
    );
    app(ApprovalService::class)->approve($approval, $approver);

    $this->actingAs($requester)
        ->post("/platform/tenants/{$tenant->id}/suspend", [
            'reason' => 'Compliance hold',
            'approval_request_id' => $approval->id,
        ])->assertRedirect();

    expect($tenant->fresh()->status)->toBe(Tenant::STATUS_SUSPENDED);
});

test('a tenant cancellation without an approved second approver is rejected', function () {
    $this->actingAs(platformTenantLifecycleHead($this));
    $tenant = Tenant::factory()->create();
    $approval = app(ApprovalService::class)->create(
        'platform.tenants.cancel',
        ['tenant_id' => $tenant->id, 'reason' => 'Non-payment'],
        User::factory()->create(['is_global_admin' => true]),
    );

    $this->post("/platform/tenants/{$tenant->id}/cancel", [
        'reason' => 'Non-payment',
        'approval_request_id' => $approval->id,
    ])->assertRedirect();

    expect($tenant->fresh()->status)->toBe(Tenant::STATUS_ACTIVE);
});
