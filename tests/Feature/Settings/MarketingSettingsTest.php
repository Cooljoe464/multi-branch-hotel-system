<?php

use App\Models\MarketingSetting;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function globalAdmin(): User
{
    test()->seed(RoleSeeder::class);

    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->assignRole('Global Admin');

    return $user;
}

test('guests cannot open marketing settings', function () {
    $this->get('/settings/marketing')->assertRedirect(route('login'));
});

test('staff without the branch permission cannot open marketing settings', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);

    $this->actingAs($user)->get('/settings/marketing')->assertForbidden();
});

test('global admins can open the marketing settings page', function () {
    $this->actingAs(globalAdmin())
        ->get('/settings/marketing')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/Marketing')
            ->has('settings.annual_discount_percent')
            ->has('settings.sales_email')
        );
});

test('global admins can update marketing settings', function () {
    $this->actingAs(globalAdmin())
        ->put('/settings/marketing', [
            'tagline' => 'Hospitality, unified.',
            'sales_email' => 'sales@hospitalityos.ng',
            'sales_phone' => '+234 800 111 2222',
            'whatsapp_number' => '+234 800 111 2222',
            'demo_notification_email' => 'leads@hospitalityos.ng',
            'support_hours' => 'Mon–Sat, 8am–8pm WAT',
            'legal_entity_name' => 'HospitalityOS Limited',
            'office_address' => '12 Marina Road, Lagos',
            'social_links' => ['linkedin' => 'https://linkedin.com/company/hospitalityos'],
            'ga4_measurement_id' => 'G-ABC1234567',
            'annual_discount_percent' => 20,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $settings = MarketingSetting::instance();

    expect($settings->tagline)->toBe('Hospitality, unified.')
        ->and($settings->sales_email)->toBe('sales@hospitalityos.ng')
        ->and($settings->demo_notification_email)->toBe('leads@hospitalityos.ng')
        ->and($settings->annual_discount_percent)->toBe(20)
        ->and($settings->social_links)->toMatchArray([
            'linkedin' => 'https://linkedin.com/company/hospitalityos',
        ]);
});

test('the analytics id must look like a GA4 measurement id', function () {
    $this->actingAs(globalAdmin())
        ->put('/settings/marketing', [
            'ga4_measurement_id' => 'UA-1234',
            'annual_discount_percent' => 15,
        ])
        ->assertSessionHasErrors('ga4_measurement_id');
});

test('wordmarks are stored on the public disk', function () {
    Storage::fake('public');

    $this->actingAs(globalAdmin())
        ->put('/settings/marketing', [
            'annual_discount_percent' => 15,
            'wordmark_light' => UploadedFile::fake()->image('wordmark.png', 320, 64),
            'wordmark_dark' => UploadedFile::fake()->create('wordmark-dark.svg', 8, 'image/svg+xml'),
            'og_image' => UploadedFile::fake()->image('social.png', 1200, 630),
        ])
        ->assertSessionHasNoErrors();

    $settings = MarketingSetting::instance();

    expect($settings->wordmark_light_path)->not->toBeNull()
        ->and($settings->wordmark_dark_path)->not->toBeNull()
        ->and($settings->og_image_path)->not->toBeNull();

    Storage::disk('public')->assertExists($settings->wordmark_light_path);
    Storage::disk('public')->assertExists($settings->wordmark_dark_path);
    Storage::disk('public')->assertExists($settings->og_image_path);
});

test('a wordmark can be removed', function () {
    Storage::fake('public');

    $settings = MarketingSetting::instance();
    $settings->update(['wordmark_light_path' => 'marketing/light.png']);
    Storage::disk('public')->put('marketing/light.png', 'x');

    $this->actingAs(globalAdmin())
        ->delete('/settings/marketing/wordmark/light')
        ->assertRedirect();

    expect($settings->fresh()->wordmark_light_path)->toBeNull();
    Storage::disk('public')->assertMissing('marketing/light.png');
});

test('the marketing settings page exposes the default annual discount', function () {
    $settings = MarketingSetting::instance();

    expect($settings->annual_discount_percent)
        ->toBe((int) config('marketing.annual_discount_percent'));
});
