<?php

use App\Models\EdgeAgent;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(RefreshDatabase::class);

function platformIntegrationsHead(TestCase $test): User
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

test('forbids a user without platform access from the platform integrations surface', function () {
    $this->actingAs(User::factory()->create())->get('/platform/integrations')->assertForbidden();
});

test('allows a platform head to open the platform integrations surface', function () {
    $this->actingAs(platformIntegrationsHead($this))->get('/platform/integrations')->assertOk();
});

test('lists the edge agent fleet across tenants', function () {
    $this->actingAs(platformIntegrationsHead($this));

    $first = EdgeAgent::factory()->create();
    $second = EdgeAgent::factory()->create();

    $this->get('/platform/integrations')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('platform/Integrations')
            ->has('agents', 2)
            ->where('current_version', config()->string('edge.current_version')),
        );
});
