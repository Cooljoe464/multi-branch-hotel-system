<?php

use App\Models\Branch;
use App\Models\Branding;
use App\Models\User;
use App\Services\PublicApiKeyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

it('updates platform branding personalization fields and shares them via Inertia', function (): void {
    $permission = Permission::firstOrCreate(['name' => 'branches.manage', 'guard_name' => 'web']);
    $role = Role::firstOrCreate(['name' => 'Global Admin', 'guard_name' => 'web']);
    $role->givePermissionTo($permission);
    $branch = Branch::factory()->create();
    $user = User::factory()->create(['branch_id' => $branch->id]);
    $user->assignRole($role);
    $user->branches()->attach($branch->id, ['is_default' => true]);

    $this->actingAs($user)
        ->put('/settings/branding', [
            'app_name' => 'Grand Horizon',
            'primary_color' => '#1e293b',
            'secondary_color' => '#475569',
            'accent_color' => '#0ea5e9',
            'welcome_message' => 'Welcome to Grand Horizon',
            'footer_text' => '© 2026 Grand Horizon',
            'enabled_modules' => ['spa', 'concierge'],
        ])
        ->assertRedirect();

    $branding = Branding::instance()->fresh();
    expect($branding->app_name)->toBe('Grand Horizon')
        ->and($branding->primary_color)->toBe('#1e293b')
        ->and($branding->accent_color)->toBe('#0ea5e9')
        ->and($branding->enabled_modules)->toBe(['spa', 'concierge']);
});

it('merges branch theme overrides over platform branding in public API', function (): void {
    $branding = Branding::instance();
    $branding->update([
        'app_name' => 'Horizon Group',
        'primary_color' => '#111111',
        'accent_color' => '#222222',
        'welcome_message' => 'Default welcome',
        'enabled_modules' => ['spa', 'loyalty'],
    ]);

    $branch = Branch::factory()->create([
        'name' => 'Horizon Beach Resort',
        'currency_code' => 'USD',
        'currency_symbol' => '$',
        'theme' => [
            'primary_color' => '#0055aa',
            'welcome_message' => 'Welcome to the Beach Resort',
        ],
    ]);

    ['secret' => $secret] = app(PublicApiKeyService::class)->issue($branch, [
        'type' => 'secret',
        'environment' => 'test',
        'scopes' => ['availability.view'],
    ]);

    $this->withHeaders(['X-API-Key' => $secret])
        ->getJson("/public/v1/properties/{$branch->id}/branding")
        ->assertOk()
        ->assertJsonPath('data.app_name', 'Horizon Group')
        ->assertJsonPath('data.property_name', 'Horizon Beach Resort')
        ->assertJsonPath('data.primary_color', '#0055aa')
        ->assertJsonPath('data.accent_color', '#222222')
        ->assertJsonPath('data.welcome_message', 'Welcome to the Beach Resort')
        ->assertJsonPath('data.enabled_modules', ['spa', 'loyalty']);
});
