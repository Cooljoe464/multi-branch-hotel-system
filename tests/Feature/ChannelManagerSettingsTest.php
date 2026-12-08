<?php

use App\Models\Branch;
use App\Models\ChannelProviderModel;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);

    $this->branch = Branch::factory()->create();
    $this->otherBranch = Branch::factory()->create();

    $this->owner = User::factory()->create([
        'branch_id' => $this->branch->id,
        'email_verified_at' => now(),
    ]);
    $this->owner->assignRole('Property Owner');
    $this->owner->branches()->syncWithoutDetaching([$this->branch->id]);
});

test('channel managers can open the channel manager settings page', function () {
    ChannelProviderModel::factory()->forBranch($this->branch->id)->create([
        'provider' => 'booking_com',
        'settings' => ['driver' => 'log'],
    ]);

    $this->actingAs($this->owner)
        ->get('/settings/channel-manager')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/ChannelManager')
            ->has('providers', 1)
            ->has('drivers')
        );
});

test('a channel provider can be created', function () {
    $this->actingAs($this->owner)
        ->post('/settings/channel-manager', [
            'provider' => 'expedia',
            'driver' => 'log',
            'property_id_external' => 'EXT-123',
            'api_key' => 'secret-key',
            'api_secret' => 'secret-value',
            'is_active' => true,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $provider = ChannelProviderModel::query()->where('provider', 'expedia')->firstOrFail();

    expect($provider->branch_id)->toBe($this->branch->id)
        ->and($provider->property_id_external)->toBe('EXT-123')
        ->and($provider->api_key)->toBe('secret-key')
        ->and($provider->is_active)->toBeTrue()
        ->and($provider->settings['driver'])->toBe('log');
});

test('updating a provider keeps stored credentials when the fields are blank', function () {
    $provider = ChannelProviderModel::factory()->forBranch($this->branch->id)->create([
        'provider' => 'booking_com',
        'api_key' => 'stored-key',
        'api_secret' => 'stored-secret',
        'settings' => ['driver' => 'log'],
    ]);

    $this->actingAs($this->owner)
        ->put("/settings/channel-manager/{$provider->id}", [
            'provider' => 'booking_com',
            'driver' => 'booking_com',
            'property_id_external' => 'NEW-ID',
            'api_key' => '',
            'api_secret' => '',
            'is_active' => false,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $provider->refresh();

    expect($provider->api_key)->toBe('stored-key')
        ->and($provider->api_secret)->toBe('stored-secret')
        ->and($provider->property_id_external)->toBe('NEW-ID')
        ->and($provider->is_active)->toBeFalse()
        ->and($provider->settings['driver'])->toBe('booking_com');
});

test('a provider from another property cannot be edited', function () {
    $provider = ChannelProviderModel::factory()->forBranch($this->otherBranch->id)->create([
        'provider' => 'airbnb',
    ]);

    $this->actingAs($this->owner)
        ->put("/settings/channel-manager/{$provider->id}", [
            'provider' => 'airbnb',
            'driver' => 'log',
            'is_active' => true,
        ])
        ->assertForbidden();
});

test('a channel provider can be removed', function () {
    $provider = ChannelProviderModel::factory()->forBranch($this->branch->id)->create();

    $this->actingAs($this->owner)
        ->delete("/settings/channel-manager/{$provider->id}")
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($provider->fresh()->trashed())->toBeTrue();
});
