<?php

use App\Models\Branch;
use App\Models\MarketingSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->branch = Branch::factory()->create();
    $this->admin = $this->makeAdminUser($this->branch);
});

test('global admins can open the seo settings page', function () {
    $this->actingAs($this->admin)
        ->get('/settings/seo')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/Seo')
            ->has('settings.seo_robots')
            ->has('robotsOptions')
        );
});

test('global admins can update seo settings', function () {
    $this->actingAs($this->admin)
        ->put('/settings/seo', [
            'seo_title' => 'HospitalityOS',
            'seo_description' => 'The operating system for multi-property hotels.',
            'seo_keywords' => 'hotel software, pms, channel manager',
            'seo_robots' => 'index,follow',
            'google_site_verification' => 'verification-token-123',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $settings = MarketingSetting::instance();

    expect($settings->seo_title)->toBe('HospitalityOS')
        ->and($settings->seo_description)->toBe('The operating system for multi-property hotels.')
        ->and($settings->seo_keywords)->toBe('hotel software, pms, channel manager')
        ->and($settings->seo_robots)->toBe('index,follow')
        ->and($settings->google_site_verification)->toBe('verification-token-123');
});

test('the meta description is capped at a sensible length', function () {
    $this->actingAs($this->admin)
        ->put('/settings/seo', [
            'seo_description' => str_repeat('a', 400),
            'seo_robots' => 'index,follow',
        ])
        ->assertSessionHasErrors('seo_description');
});

test('the public marketing site uses the configured seo defaults', function () {
    MarketingSetting::instance()->update([
        'seo_title' => 'StayOS',
        'seo_description' => 'Dynamic description from settings.',
        'seo_robots' => 'noindex,nofollow',
        'google_site_verification' => 'verify-me',
    ]);

    $this->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('seo.description', 'Dynamic description from settings.')
            ->where('seo.robots', 'noindex,nofollow')
            ->where('seo.verification', 'verify-me')
        );
});
