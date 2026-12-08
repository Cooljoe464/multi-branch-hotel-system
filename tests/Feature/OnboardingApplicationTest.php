<?php

use App\Models\ApprovalRequest;
use App\Models\OnboardingApplication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

test('a guest can request a self serve onboarding link', function () {
    Notification::fake();
    Http::fake(['api.cloudflare.com/*' => Http::response(['success' => true])]);

    $this->post(route('onboarding.apply.store'), [
        'email' => 'owner@example.com',
        'turnstile_token' => 'valid-token',
    ])->assertRedirect();

    $application = OnboardingApplication::query()->where('email', 'owner@example.com')->first();

    $this->assertNotNull($application);
    $this->assertSame('invited', $application->status);
    $this->assertNotEmpty($application->token_hash);
});

test('a guest cannot open the onboarding form for an unknown token', function () {
    $this->get(route('onboarding.apply.token', ['token' => 'unknown-token']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('onboarding/Status')->where('error', 'This invitation link is invalid or has expired.'));
});

test('a guest can open the onboarding form for a valid token and submit details', function () {
    Http::fake(['api.cloudflare.com/*' => Http::response(['success' => true])]);
    Storage::fake('r2');

    $token = (string) Str::uuid();
    $application = OnboardingApplication::create([
        'email' => 'owner@example.com',
        'token_hash' => hash('sha256', $token),
        'token_expires_at' => Carbon::now()->addDays(14),
        'status' => OnboardingApplication::STATUS_INVITED,
    ]);

    $this->get(route('onboarding.apply.token', ['token' => $token]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('onboarding/Status')->where('error', null));

    $this->post(route('onboarding.apply.token.submit', ['token' => $token]), [
        'details' => [
            'name' => 'Ada Lovelace',
            'legal_name' => 'Analytical Engines Ltd',
            'business_type' => 'hotel',
            'address' => '1 Infinite Loop',
            'city' => 'London',
            'country' => 'GB',
            'timezone' => 'Europe/London',
            'currency_code' => 'GBP',
            'currency_symbol' => 'GBP',
            'tax_rate' => '20',
            'tax_label' => 'VAT',
            'locale' => 'en',
        ],
        'documents' => [
            'incorporation_certificate' => UploadedFile::fake()->create('incorporation.pdf', 1024, 'application/pdf'),
            'tax_identification_certificate' => UploadedFile::fake()->create('tax.pdf', 1024, 'application/pdf'),
            'proof_of_address' => UploadedFile::fake()->create('address.pdf', 1024, 'application/pdf'),
            'signatory_government_id' => UploadedFile::fake()->create('id.pdf', 1024, 'application/pdf'),
            'bank_verification' => UploadedFile::fake()->create('bank.pdf', 1024, 'application/pdf'),
        ],
        'turnstile_token' => 'valid-token',
    ])->assertRedirect();

    $application->refresh();

    $this->assertSame('submitted', $application->status);
    $this->assertNotNull($application->approval_request_id);

    $approval = ApprovalRequest::query()->first();

    $this->assertNotNull($approval);
    $this->assertSame('pending', $approval->status);
    $this->assertSame('tenant.onboarding.submission', $approval->action);
});
