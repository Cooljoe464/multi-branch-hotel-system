<?php

use App\Models\Branch;
use App\Models\DoorLockGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->branch = Branch::factory()->create();
    $this->user = $this->makeAdminUser($this->branch);
});

it('shows an empty state before a gateway exists', function () {
    $this->actingAs($this->user)
        ->get('/settings/door-lock')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('settings/DoorLockGateway')
            ->where('gateway', null)
            ->has('providers'));
});

it('creates a gateway, keeps credentials out of the page and in the secret store', function () {
    $this->actingAs($this->user)->put('/settings/door-lock', [
        'provider' => 'ttlock',
        'api_base_url' => 'https://api.ttlock.example',
        'api_key' => 'key-123',
        'api_secret' => 'secret-456',
        'lock_id' => 'L-9',
        'manual_mode' => true,
    ])->assertRedirect();

    $gateway = DoorLockGateway::forBranch($this->branch->id)->sole();

    expect($gateway->apiKey())->toBe('key-123')
        ->and($gateway->apiSecret())->toBe('secret-456')
        ->and($gateway->api_key)->toBe('')
        ->and($gateway->settings['manual_mode'])->toBeTrue();

    $this->actingAs($this->user)
        ->get('/settings/door-lock')
        ->assertInertia(fn ($page) => $page
            ->where('gateway.has_api_key', true)
            ->missing('gateway.api_key'))
        ->assertDontSee('key-123');
});

it('keeps the stored key when the form is saved without a new one', function () {
    $payload = ['provider' => 'ttlock', 'api_base_url' => 'https://api.ttlock.example', 'api_key' => 'key-123'];

    $this->actingAs($this->user)->put('/settings/door-lock', $payload);
    $this->actingAs($this->user)->put('/settings/door-lock', ['provider' => 'ttlock', 'api_base_url' => 'https://api.ttlock.example']);

    expect(DoorLockGateway::forBranch($this->branch->id)->sole()->apiKey())->toBe('key-123');
});

it('rejects an unknown provider and a non-https URL', function () {
    $this->actingAs($this->user)->put('/settings/door-lock', [
        'provider' => 'nope',
        'api_base_url' => 'http://insecure.example',
    ])->assertSessionHasErrors(['provider', 'api_base_url']);
});

it('removes the gateway and lets it be configured again', function () {
    $payload = ['provider' => 'ttlock', 'api_base_url' => 'https://api.ttlock.example', 'api_key' => 'k'];
    $this->actingAs($this->user)->put('/settings/door-lock', $payload);
    $this->actingAs($this->user)->delete('/settings/door-lock')->assertRedirect();

    expect(DoorLockGateway::forBranch($this->branch->id)->count())->toBe(0);

    $this->actingAs($this->user)->put('/settings/door-lock', $payload)->assertRedirect();

    expect(DoorLockGateway::forBranch($this->branch->id)->count())->toBe(1);
});

it('configures fias with tcp URL, lock_sdk, and btlock settings', function () {
    $this->actingAs($this->user)->put('/settings/door-lock', [
        'provider' => 'fias',
        'api_base_url' => 'tcp://192.168.1.100:5010',
        'manual_mode' => false,
    ])->assertRedirect();

    expect(DoorLockGateway::forBranch($this->branch->id)->sole())
        ->provider->toBe('fias')
        ->api_base_url->toBe('tcp://192.168.1.100:5010');

    $this->actingAs($this->user)->put('/settings/door-lock', [
        'provider' => 'lock_sdk',
        'api_base_url' => 'http://127.0.0.1:8787',
        'hotel_id' => 'H-42',
        'card_sector' => 8,
        'card_type' => 'mifare_4k',
    ])->assertRedirect();

    $lockSdk = DoorLockGateway::forBranch($this->branch->id)->sole();
    expect($lockSdk->settings['hotel_id'])->toBe('H-42')
        ->and($lockSdk->settings['card_sector'])->toBe(8)
        ->and($lockSdk->settings['card_type'])->toBe('mifare_4k');

    $this->actingAs($this->user)->put('/settings/door-lock', [
        'provider' => 'btlock',
        'api_base_url' => 'http://127.0.0.1:8788',
        'building' => '02',
        'tower' => '03',
        'card_pass' => 'AABBCCDDEEFF',
    ])->assertRedirect();

    $btlock = DoorLockGateway::forBranch($this->branch->id)->sole();
    expect($btlock->settings['building'])->toBe('02')
        ->and($btlock->settings['tower'])->toBe('03')
        ->and($btlock->settings['card_pass'])->toBe('AABBCCDDEEFF');

    $this->actingAs($this->user)
        ->get('/settings/door-lock')
        ->assertInertia(fn ($page) => $page
            ->where('gateway.has_card_pass', true)
            ->missing('gateway.card_pass')
            ->where('providers.5.key', 'fias')
            ->where('providers.5.label', 'FIAS (TGLock / Adel / VingCard TCP)'));
});
