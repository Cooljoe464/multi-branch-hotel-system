<?php

use App\Models\Branch;
use App\Models\SitemapSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->branch = Branch::factory()->create();
    $this->admin = $this->makeAdminUser($this->branch);
});

test('global admins can open the sitemap settings page', function () {
    $this->actingAs($this->admin)
        ->get('/settings/sitemap')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/Sitemap')
            ->has('settings.entries')
            ->has('changefreqs')
        );
});

test('the sitemap can be configured per page', function () {
    $this->actingAs($this->admin)
        ->put('/settings/sitemap', [
            'is_enabled' => true,
            'entries' => [
                'home' => ['enabled' => true, 'priority' => '1.0', 'changefreq' => 'daily'],
                'marketing.pricing' => ['enabled' => false, 'priority' => '0.5', 'changefreq' => 'monthly'],
            ],
            'extra_urls' => [
                ['url' => 'https://example.com/promo', 'priority' => '0.6', 'changefreq' => 'weekly'],
            ],
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $settings = SitemapSetting::instance();

    expect($settings->is_enabled)->toBeTrue()
        ->and($settings->resolvedEntries()['home'])->toMatchArray([
            'enabled' => true,
            'priority' => '1.0',
            'changefreq' => 'daily',
        ])
        ->and($settings->resolvedEntries()['marketing.pricing']['enabled'])->toBeFalse()
        ->and($settings->extra_urls)->toHaveCount(1);
});

test('the sitemap only contains enabled pages', function () {
    SitemapSetting::instance()->update([
        'is_enabled' => true,
        'entries' => [
            'home' => ['enabled' => true, 'priority' => '1.0', 'changefreq' => 'weekly'],
            'marketing.pricing' => ['enabled' => false, 'priority' => '0.9', 'changefreq' => 'monthly'],
            'marketing.contact' => ['enabled' => true, 'priority' => '0.8', 'changefreq' => 'monthly'],
        ],
        'extra_urls' => [],
    ]);

    $response = $this->get('/sitemap.xml')->assertOk();

    expect($response->getContent())
        ->toContain('<loc>'.route('home').'</loc>')
        ->toContain('<loc>'.route('marketing.contact').'</loc>')
        ->not->toContain('<loc>'.route('marketing.pricing').'</loc>');
});

test('a disabled sitemap returns not found and is omitted from robots', function () {
    SitemapSetting::instance()->update(['is_enabled' => false]);

    $this->get('/sitemap.xml')->assertNotFound();

    $this->get('/robots.txt')
        ->assertOk()
        ->assertDontSee('Sitemap:');
});
