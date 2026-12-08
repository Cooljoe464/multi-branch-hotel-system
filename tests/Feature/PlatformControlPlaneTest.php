<?php

use App\Models\ApprovalRequest;
use App\Models\Feature;
use App\Models\Module;
use App\Models\Tenant;
use App\Models\TenantEntitlementOverride;
use App\Models\User;
use App\Services\Feature\FeatureEntitlementResolver;
use App\Services\Platform\ApprovalService;
use App\Services\Platform\PlatformMetricsService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(RefreshDatabase::class);

function platformControlPlaneUser(TestCase $test, array $roles = [], bool $isGlobalAdmin = false): User
{
    $test->seed(RoleSeeder::class);
    $user = User::factory()->create(['is_global_admin' => $isGlobalAdmin]);
    foreach ($roles as $role) {
        $user->assignRole($role);
    }

    return $user;
}

test('forbids a user without platform access from the platform console', function () {
    $this->actingAs(User::factory()->create())->get('/platform')->assertForbidden();
});

test('allows a platform preset holder into the platform console', function () {
    $this->actingAs(platformControlPlaneUser($this, ['Catalog Manager']))->get('/platform')->assertOk();
});

test('denies the platform subscriptions surface to a user without platform access', function () {
    $this->actingAs(User::factory()->create())->get('/platform/subscriptions')->assertForbidden();
});

test('allows a platform head to open the platform subscriptions surface', function () {
    $this->actingAs(platformControlPlaneUser($this, ['Platform Head'], true))->get('/platform/subscriptions')->assertOk();
});

test('syncs the feature catalog from the code-backed manifest', function () {
    $this->artisan('features:sync')->assertExitCode(0);

    expect(Module::query()->where('key', 'pos')->exists())->toBeTrue()
        ->and(Feature::query()->where('key', 'pos.sales')->exists())->toBeTrue();
});

test('passes the feature catalog audit after a successful sync', function () {
    $this->artisan('features:sync')->assertExitCode(0);

    $this->artisan('features:audit')->assertExitCode(0);
});

test('fails the feature catalog audit when a sellable feature is not priceable', function () {
    $this->artisan('features:sync')->assertExitCode(0);

    Feature::query()->where('key', 'einvoice.mbs')->update(['is_priceable' => false]);

    $this->artisan('features:audit')->assertExitCode(1);
});

function platformControlPlaneFeature(string $key, string $type = Feature::TYPE_BOOLEAN, string $policy = Feature::POLICY_ADDON, bool $required = false, bool $priceable = true, bool $active = true): Feature
{
    $module = Module::create([
        'key' => 'catalog_'.str_replace('.', '_', $key),
        'name' => ucfirst(str_replace('.', ' ', $key)),
        'sort_order' => 1,
        'is_active' => true,
    ]);

    return Feature::create([
        'module_id' => $module->id,
        'key' => $key,
        'name' => $key,
        'feature_type' => $type,
        'monetization_policy' => $policy,
        'is_required' => $required,
        'is_priceable' => $priceable,
        'is_active' => $active,
    ]);
}

test('resolves a mandatory feature as allowed without a subscription', function () {
    $tenant = Tenant::factory()->create();
    platformControlPlaneFeature('einvoice.mbs', Feature::TYPE_BOOLEAN, Feature::POLICY_MANDATORY, true, false);

    $resolution = app(FeatureEntitlementResolver::class)->resolve($tenant->id, 'einvoice.mbs');

    expect($resolution['allowed'])->toBeTrue()
        ->and($resolution['source'])->toBe('mandatory');
});

test('denies an unknown feature and explains why', function () {
    $tenant = Tenant::factory()->create();

    $resolution = app(FeatureEntitlementResolver::class)->resolve($tenant->id, 'pos.unknown');

    expect($resolution['allowed'])->toBeFalse()
        ->and($resolution['reason'])->toBe('feature_unknown');
});

test('allows a granted override with the override source', function () {
    $tenant = Tenant::factory()->create();
    platformControlPlaneFeature('pos.sales');

    TenantEntitlementOverride::create([
        'tenant_id' => $tenant->id,
        'entitlement_key' => 'pos.sales',
        'value_type' => 'boolean',
        'value' => 'true',
        'reason' => 'Pilot extension',
        'expires_at' => now()->addMonth(),
    ]);

    $resolution = app(FeatureEntitlementResolver::class)->resolve($tenant->id, 'pos.sales');

    expect($resolution['allowed'])->toBeTrue()
        ->and($resolution['source'])->toBe('override');
});

test('denies a denied override', function () {
    $tenant = Tenant::factory()->create();
    platformControlPlaneFeature('pos.sales');

    TenantEntitlementOverride::create([
        'tenant_id' => $tenant->id,
        'entitlement_key' => 'pos.sales',
        'value_type' => 'boolean',
        'value' => 'false',
        'reason' => 'Pilot extension',
        'expires_at' => now()->addMonth(),
    ]);

    $resolution = app(FeatureEntitlementResolver::class)->resolve($tenant->id, 'pos.sales');

    expect($resolution['allowed'])->toBeFalse()
        ->and($resolution['reason'])->toBe('override_denied');
});

test('a requester cannot approve their own approval request', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create();
    $approval = app(ApprovalService::class)->create('platform.tenants.restrict', ['tenant_id' => $tenant->id], $user);

    app(ApprovalService::class)->approve($approval, $user);
})->throws(DomainException::class);

test('a second approver can approve a platform request', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create();
    $approver = User::factory()->create();
    $approval = app(ApprovalService::class)->create('platform.tenants.restrict', ['tenant_id' => $tenant->id], $user);

    app(ApprovalService::class)->approve($approval, $approver);

    expect($approval->fresh()->status)->toBe(ApprovalRequest::STATUS_APPROVED)
        ->and($approval->fresh()->decisions()->count())->toBe(1);
});

test('the platform ops metrics surface counts pending approvals', function () {
    $this->actingAs(platformControlPlaneUser($this, ['Platform Head'], true));

    expect(app(PlatformMetricsService::class)->pendingApprovals())->toBe(0);

    app(ApprovalService::class)->create(
        'platform.tenants.suspend',
        ['tenant_id' => Tenant::factory()->create()->id],
        User::factory()->create(),
    );

    expect(app(PlatformMetricsService::class)->pendingApprovals())->toBe(1);
});
