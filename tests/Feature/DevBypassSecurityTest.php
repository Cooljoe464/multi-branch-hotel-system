<?php

use App\Http\Middleware\EnforceMfa;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Support\DevBypass;
use Database\Seeders\DevTestAccountsSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

uses(RefreshDatabase::class);

it('seeds all role test accounts in local or testing environment', function (): void {
    $this->seed(DevTestAccountsSeeder::class);

    expect(User::query()->where('email', 'test.platform@hotel.com')->first())
        ->not->toBeNull()
        ->is_global_admin->toBeTrue();

    expect(User::query()->where('email', 'test.owner@hotel.com')->first()?->hasRole('Property Owner'))->toBeTrue();
    expect(User::query()->where('email', 'test.gm@hotel.com')->first()?->hasRole('Branch GM'))->toBeTrue();
    expect(User::query()->where('email', 'test.cashier@hotel.com')->first()?->hasRole('Cashier'))->toBeTrue();
});

it('allows mfa bypass for allowlisted test accounts in testing/local but blocks in production', function (): void {
    $this->seed(DevTestAccountsSeeder::class);
    config(['auth.dev_bypass.enabled' => true]);

    $testPlatform = User::query()->where('email', 'test.platform@hotel.com')->firstOrFail();
    $normalUser = User::factory()->create(['is_global_admin' => true]);

    expect(DevBypass::allows($testPlatform))->toBeTrue()
        ->and(DevBypass::allows($normalUser))->toBeFalse();

    // Simulate production environment: bypass must always be denied
    app()->detectEnvironment(fn (): string => 'production');

    expect(DevBypass::allows($testPlatform))->toBeFalse();
});

it('lets test platform owner perform mfa-protected actions in local/testing when bypass is enabled', function (): void {
    $this->seed(DevTestAccountsSeeder::class);
    config(['auth.dev_bypass.enabled' => true]);

    $testPlatform = User::query()->where('email', 'test.platform@hotel.com')->firstOrFail();
    $tenant = Tenant::factory()->create();
    $plan = Plan::factory()->create(['is_active' => true]);

    $this->actingAs($testPlatform)
        ->post("/platform/tenants/{$tenant->id}/plan", [
            'plan_id' => $plan->id,
            'reason' => 'Local dev test',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(Subscription::query()->where('tenant_id', $tenant->id)->value('plan_id'))->toBe($plan->id);
});

it('still enforces mfa for non-allowlisted users and in production even for test accounts', function (): void {
    $this->seed(RoleSeeder::class);
    $this->seed(DevTestAccountsSeeder::class);
    config(['auth.dev_bypass.enabled' => true]);

    $tenant = Tenant::factory()->create();
    $plan = Plan::factory()->create(['is_active' => true]);

    $normalAdmin = User::factory()->create(['is_global_admin' => true]);
    $normalAdmin->assignRole('Global Admin');

    $this->actingAs($normalAdmin)
        ->post("/platform/tenants/{$tenant->id}/plan", [
            'plan_id' => $plan->id,
            'reason' => 'Should require MFA',
        ])
        ->assertRedirect(route('security.edit'));

    // Even test.platform@hotel.com must be redirected to security.edit in production
    $testPlatform = User::query()->where('email', 'test.platform@hotel.com')->firstOrFail();
    app()->detectEnvironment(fn (): string => 'production');

    $request = Request::create("/platform/tenants/{$tenant->id}/plan", 'POST');
    $request->setUserResolver(fn (): User => $testPlatform);

    $response = app(EnforceMfa::class)->handle(
        $request,
        fn (): Response => response('OK'),
    );

    expect($response->isRedirect(route('security.edit')))->toBeTrue();
});
