<?php

use App\Models\ApprovalRequest;
use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

uses(RefreshDatabase::class);

function onboardingBranchOwner(TestCase $test): User
{
    $test->seed(RoleSeeder::class);

    $branch = Branch::factory()->create();
    $user = User::factory()->create();
    $user->branches()->attach($branch->id, ['is_default' => true]);

    return $user;
}

test('guests cannot open the detailed onboarding screen', function () {
    $this->get(route('onboarding.show'))->assertRedirect();
});

test('a branch owner can open the detailed onboarding screen', function () {
    $user = onboardingBranchOwner($this);

    $this->actingAs($user)
        ->get(route('onboarding.show'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('onboarding/Details'));
});

test('onboarding submission fails human verification without creating an application', function () {
    Http::fake(['api.cloudflare.com/*' => Http::response(['success' => false])]);
    $user = onboardingBranchOwner($this);
    $branch = $user->branches()->first();

    expect($branch)->not->toBeNull();

    $this->actingAs($user)
        ->post(route('onboarding.store'), [
            'details' => [
                'name' => 'Sunset Suites',
                'legal_name' => 'Sunset Hospitality Limited',
                'business_type' => 'hotel',
                'address' => '12 Marina Road',
                'city' => 'Lagos',
                'country' => 'NG',
            ],
            'documents' => [],
            'turnstile_token' => 'invalid-token',
        ])
        ->assertSessionHasErrors('turnstile_token');

    expect(ApprovalRequest::query()->count())->toBe(0);
});

test('onboarding submission stores documents and opens a pending application', function () {
    Http::fake(['api.cloudflare.com/*' => Http::response(['success' => true])]);
    Storage::fake('r2');
    $user = onboardingBranchOwner($this);
    $branch = $user->branches()->first();

    expect($branch)->not->toBeNull();

    $response = $this->actingAs($user)
        ->post(route('onboarding.store'), [
            'details' => [
                'name' => 'Sunset Suites',
                'legal_name' => 'Sunset Hospitality Limited',
                'business_type' => 'hotel',
                'address' => '12 Marina Road',
                'city' => 'Lagos',
                'country' => 'NG',
            ],
            'documents' => [
                UploadedFile::fake()->create('incorporation.pdf', 1024, 'application/pdf'),
            ],
            'turnstile_token' => 'valid-token',
        ]);

    $response->assertRedirect(route('onboarding.show'));

    $tenant = Tenant::query()->first();

    expect($tenant)->not->toBeNull()
        ->and($tenant->status)->toBe('pending');

    $approval = ApprovalRequest::query()->first();

    expect($approval)->not->toBeNull()
        ->and($approval->status)->toBe('pending')
        ->and($approval->action)->toBe('tenant.onboarding.submission');
});
