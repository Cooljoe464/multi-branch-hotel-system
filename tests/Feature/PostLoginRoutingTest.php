<?php

use App\Models\Branch;
use App\Models\Plan;
use App\Models\PlanVersion;
use App\Models\PlanVersionFeature;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Navigation\NavigationBuilder;
use Database\Seeders\DevTestAccountsSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('routes every dev quick-login account to an accessible 200 home page without stale intended hijacking', function (string $email, string $expectedPath): void {
    $this->seed(DevTestAccountsSeeder::class);
    config(['auth.dev_bypass.enabled' => true]);

    $response = $this->withSession(['url.intended' => '/platform/security/audit'])
        ->post('/dev/quick-login', ['email' => $email]);

    $response->assertRedirect($expectedPath);

    $this->get($expectedPath)->assertOk();
})->with([
    'Global Admin' => ['test.platform@hotel.com', '/platform/subscriptions'],
    'Catalog Manager' => ['test.catalog@hotel.com', '/platform'],
    'Property Owner' => ['test.owner@hotel.com', '/dashboard'],
    'Branch GM' => ['test.gm@hotel.com', '/dashboard'],
    'Cashier' => ['test.cashier@hotel.com', '/pos'],
    'Front Desk' => ['test.frontdesk@hotel.com', '/front-desk'],
    'Auditor' => ['test.auditor@hotel.com', '/audit/flags'],
    'Housekeeper' => ['test.housekeeper@hotel.com', '/housekeeping'],
    'Kitchen Staff' => ['test.kitchen@hotel.com', '/kds'],
]);

it('routes all additional property and branch roles to their designated 200 home page without permission clashes', function (string $roleName, string $expectedPathTemplate): void {
    $this->seed(RoleSeeder::class);
    $branch = Branch::factory()->create();

    $user = User::factory()->create([
        'branch_id' => $branch->id,
        'email_verified_at' => now(),
    ]);
    $user->branches()->sync([$branch->id]);
    $user->assignRole($roleName);

    $expectedPath = str_replace('{branch}', (string) $branch->id, $expectedPathTemplate);
    $home = app(NavigationBuilder::class)->homeFor($user);

    expect($home)->toBe($expectedPath);

    $this->actingAs($user)
        ->get($home)
        ->assertOk();
})->with([
    'Regional Manager' => ['Regional Manager', '/analytics/portfolio'],
    'Revenue Manager' => ['Revenue Manager', '/yield-rules'],
    'Corporate Accountant' => ['Corporate Accountant', '/branches/{branch}/accounting'],
    'Central Reservation Agent' => ['Central Reservation Agent', '/crs'],
    'Tenant Support Agent' => ['Tenant Support Agent', '/dashboard'],
    'IT Support' => ['IT Support', '/developers'],
    'Night Auditor' => ['Night Auditor', '/audit/flags'],
    'Housekeeping Supervisor' => ['Housekeeping Supervisor', '/housekeeping'],
    'Maintenance Engineer' => ['Maintenance Engineer', '/maintenance'],
    'POS Staff' => ['POS Staff', '/pos'],
    'Laundry Attendant' => ['Laundry Attendant', '/laundry'],
]);

it('falls back to folios for cashier when pos.sales is not entitled on the tenant plan', function (): void {
    $this->seed(RoleSeeder::class);
    $branch = Branch::factory()->create();

    $plan = Plan::factory()->create(['is_active' => true]);
    $version = PlanVersion::create([
        'plan_id' => $plan->id,
        'version' => 1,
        'key' => $plan->key,
        'name' => $plan->name,
        'sort_order' => 10,
        'monthly_price_minor' => 1_000_000,
        'currency' => 'NGN',
        'status' => PlanVersion::STATUS_PUBLISHED,
        'published_at' => now(),
    ]);
    PlanVersionFeature::create([
        'plan_version_id' => $version->id,
        'entitlement_key' => 'folios.view',
        'value_type' => 'boolean',
        'value' => 'true',
        'sort_order' => 0,
    ]);

    Subscription::factory()->create([
        'tenant_id' => $branch->tenant_id,
        'plan_id' => $plan->id,
        'plan_version_id' => $version->id,
        'status' => Subscription::STATUS_ACTIVE,
    ]);

    $cashier = User::factory()->create([
        'branch_id' => $branch->id,
        'email_verified_at' => now(),
    ]);
    $cashier->branches()->sync([$branch->id]);
    $cashier->assignRole('Cashier');

    $home = app(NavigationBuilder::class)->homeFor($cashier);

    expect($home)->toBe('/folios');

    $this->actingAs($cashier)
        ->get($home)
        ->assertOk();
});
