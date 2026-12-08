<?php

use App\Models\DemoRequest;
use App\Models\MarketingSetting;
use App\Models\Plan;
use App\Notifications\DemoRequestReceived;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

test('the landing page renders the marketing site', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('marketing/Home')
            ->where('seo.title', config('marketing.seo.home.title'))
            ->has('home.pillars', 8)
            ->has('home.deep_dives', 4)
            ->has('marketing.nav', 4)
            ->has('marketing.brand.wordmark_light_url')
        );
});

test('the pricing page exposes the launch catalog and annual prices', function () {
    MarketingSetting::instance()->update(['annual_discount_percent' => 15]);

    $this->get(route('marketing.pricing'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('marketing/Pricing')
            ->has('plans', 4)
            ->where('plans.0.key', 'starter')
            ->where('plans.0.monthly_price_minor', 3_900_000)
            ->where('plans.0.annual_price_minor', 39_780_000)
            ->where('plans.0.annual_monthly_equivalent_minor', 3_315_000)
            ->where('plans.3.key', 'enterprise')
            ->where('plans.3.enterprise', true)
        );
});

test('annual pricing follows the configured discount', function () {
    MarketingSetting::instance()->update(['annual_discount_percent' => 20]);

    $this->get(route('marketing.pricing'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('plans.1.key', 'growth')
            ->where('plans.1.monthly_price_minor', 9_900_000)
            ->where('plans.1.annual_price_minor', 95_040_000)
            ->where('plans.1.annual_monthly_equivalent_minor', 7_920_000)
        );
});

test('the marketing plan catalog matches the seeded billing catalog', function () {
    $this->seed(PlanSeeder::class);

    $plans = Plan::query()->with('entitlements')->get()->keyBy('key');

    foreach (config('marketing.plans') as $definition) {
        $plan = $plans->get($definition['key']);

        expect($plan)->not->toBeNull()
            ->and($plan->name)->toBe($definition['name'])
            ->and($plan->monthly_price_minor)->toBe($definition['monthly_price_minor'])
            ->and($plan->currency)->toBe($definition['currency']);

        $entitlements = $plan->entitlements->pluck('value', 'entitlement_key');

        foreach ($definition['features'] as $feature) {
            expect($entitlements->has($feature))->toBeTrue();
        }

        foreach ($definition['limits'] as $limit => $value) {
            expect((int) $entitlements->get($limit))->toBe($value);
        }
    }
});

test('the security page renders the trust content', function () {
    $this->get(route('marketing.security'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('marketing/Security')
            ->has('security.pillars', 6)
            ->has('security.practices', 6)
            ->has('security.resilience', 3)
        );
});

test('the contact page renders the demo form', function () {
    $this->get(route('marketing.contact'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('marketing/Contact')
            ->has('plans', 4)
        );
});

test('the legal pages render', function (string $route, string $component) {
    $this->get(route($route))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component($component)
            ->has('legal.last_updated')
        );
})->with([
    ['marketing.legal.privacy', 'marketing/legal/Privacy'],
    ['marketing.legal.terms', 'marketing/legal/Terms'],
    ['marketing.legal.dpa', 'marketing/legal/Dpa'],
]);

test('the sitemap lists every public page', function () {
    $response = $this->get(route('sitemap'));

    $response->assertOk();
    $response->assertHeader('Content-Type', 'application/xml; charset=UTF-8');

    foreach ([
        route('home'),
        route('marketing.pricing'),
        route('marketing.security'),
        route('marketing.contact'),
        route('marketing.legal.privacy'),
        route('marketing.legal.terms'),
        route('marketing.legal.dpa'),
    ] as $url) {
        $response->assertSee('<loc>'.e($url).'</loc>', false);
    }
});

test('robots points crawlers at the sitemap and away from the app', function () {
    $response = $this->get(route('robots'));

    $response->assertOk();
    $response->assertSee('Sitemap: '.route('sitemap'), false);
    $response->assertSee('Disallow: /dashboard', false);
});

test('a demo request is stored and the sales team is notified', function () {
    Notification::fake();
    Http::fake(['api.cloudflare.com/*' => Http::response(['success' => true])]);

    MarketingSetting::instance()->update([
        'demo_notification_email' => 'leads@hospitalityos.ng',
    ]);

    $response = $this->post(route('marketing.demo.store'), [
        'name' => 'Ada Obi',
        'email' => 'ada@example.com',
        'phone' => '+234 800 000 0000',
        'company' => 'Marina Hotels',
        'properties_count' => 3,
        'rooms_count' => 240,
        'billing_interval' => 'annual',
        'message' => 'We run three properties in Lagos.',
        'consent' => '1',
        'website' => '',
        'started_at' => (int) round(microtime(true) * 1000) - 5000,
        'turnstile_token' => 'valid-token',
    ]);

    $response->assertRedirect(route('marketing.contact'));
    $response->assertInertiaFlash('demo_submitted', true);

    $demo = DemoRequest::query()->sole();

    expect($demo->name)->toBe('Ada Obi')
        ->and($demo->company)->toBe('Marina Hotels')
        ->and($demo->billing_interval)->toBe('annual')
        ->and($demo->status)->toBe(DemoRequest::STATUS_NEW)
        ->and($demo->consent)->toBeTrue();

    Notification::assertSentOnDemand(DemoRequestReceived::class);
});

test('a demo request needs consent and a real form interaction', function () {
    $response = $this->post(route('marketing.demo.store'), [
        'name' => 'Ada Obi',
        'email' => 'ada@example.com',
        'company' => 'Marina Hotels',
        'billing_interval' => 'monthly',
        'website' => '',
        'started_at' => (int) round(microtime(true) * 1000),
        'turnstile_token' => 'valid-token',
    ]);

    $response->assertSessionHasErrors(['consent', 'name']);
    expect(DemoRequest::query()->count())->toBe(0);
});

test('a filled honeypot is rejected', function () {
    Http::fake(['api.cloudflare.com/*' => Http::response(['success' => true])]);

    $response = $this->post(route('marketing.demo.store'), [
        'name' => 'Ada Obi',
        'email' => 'ada@example.com',
        'company' => 'Marina Hotels',
        'billing_interval' => 'monthly',
        'consent' => '1',
        'website' => 'https://spam.example.com',
        'started_at' => (int) round(microtime(true) * 1000) - 5000,
        'turnstile_token' => 'valid-token',
    ]);

    $response->assertSessionHasErrors('website');
    expect(DemoRequest::query()->count())->toBe(0);
});

test('seo uses the uploaded social image when one exists', function () {
    $settings = MarketingSetting::instance();
    $settings->update(['og_image_path' => 'marketing/social.png']);

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('seo.image', Storage::disk('public')->url('marketing/social.png'))
        );
});
