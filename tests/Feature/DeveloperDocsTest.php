<?php

use App\Models\ApiConsumer;
use App\Models\Branch;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);

    $this->branch = Branch::factory()->create();

    $this->admin = User::factory()->create(['branch_id' => $this->branch->id, 'is_global_admin' => true]);
    $this->admin->assignRole('Global Admin');
    $this->admin->branches()->syncWithoutDetaching([$this->branch->id]);

    $this->frontDesk = User::factory()->create(['branch_id' => $this->branch->id]);
    $this->frontDesk->assignRole('Front Desk');
    $this->frontDesk->branches()->syncWithoutDetaching([$this->branch->id]);
});

it('renders the developer docs page with the assembled OpenAPI spec', function () {
    $this->withoutVite();

    $response = $this->actingAs($this->admin)->get('/developer/docs');

    $response->assertOk();
    $page = $response->inertiaPage();

    expect($page['component'])->toBe('developers/Docs');
    expect($page['props']['spec'])->toBeArray();
    expect($page['props']['spec']['openapi'])->toBe('3.1.0');
});

it('denies the developer docs page without the api.view permission', function () {
    $this->actingAs($this->frontDesk)->get('/developer/docs')->assertForbidden();
});

it('generates the TypeScript SDK client from the OpenAPI document', function () {
    $directory = sys_get_temp_dir().'/hospitalityos-sdk-test';

    if (File::exists($directory)) {
        File::deleteDirectory($directory);
    }
    File::makeDirectory($directory, 0755, true, true);

    $exit = Artisan::call('openapi:sdk', ['--dir' => $directory]);

    expect($exit)->toBe(0);
    expect(File::exists($directory.'/client.ts'))->toBeTrue();
    expect(File::exists($directory.'/package.json'))->toBeTrue();

    // Regression: generated SDK must not contain double-default commas ('= {},,')
    $generated = file_get_contents($directory.'/client.ts');
    expect($generated)->not->toContain('= {},,');
    // An operation without required params should have single default
    expect($generated)->toContain('    params: ApiConflictsIndexParams = {},');
    // package.json main/types should re-export from index
    $pkg = json_decode(file_get_contents($directory.'/package.json'), true);
    expect($pkg['main'])->toBe('./index.ts');
    expect($pkg['types'])->toBe('./index.ts');

    File::deleteDirectory($directory);
});

it('allows the tenant IT Support role to view docs and provision website reservation integration', function () {
    $this->withoutVite();

    $itSupport = User::factory()->create(['branch_id' => $this->branch->id]);
    $itSupport->assignRole('IT Support');
    $itSupport->branches()->syncWithoutDetaching([$this->branch->id]);

    $this->actingAs($itSupport)->get('/developer/docs')->assertOk();
    $this->actingAs($itSupport)->get('/developers')->assertOk();

    $response = $this->actingAs($itSupport)
        ->post('/developers/website-integration', [
            'branch_id' => $this->branch->id,
            'website_name' => 'Grand Hotel Web',
        ]);

    $response->assertRedirect('/developers')
        ->assertSessionHas('websiteIntegration');

    $consumer = ApiConsumer::query()->where('name', 'Grand Hotel Web')->first();
    expect($consumer)->not->toBeNull()
        ->and($consumer->branch_id)->toBe($this->branch->id)
        ->and($consumer->scopes)->toBe([
            'availability.view',
            'rate_plans.view',
            'reservations.create',
            'reservations.view',
            'reservations.cancel',
        ])
        ->and($consumer->tokens()->count())->toBe(1);
});
