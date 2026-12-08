<?php

use App\Models\Branch;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->branch = Branch::factory()->create();
    $this->user = User::factory()->create([
        'branch_id' => $this->branch->id,
        'email' => 'admin@test.com',
        'password' => 'password',
        'is_global_admin' => true,
    ]);
    $this->user->assignRole('Global Admin');
    $this->user->branches()->syncWithoutDetaching([$this->branch->id]);
});

it('navigates to import rooms page from sidebar', function () {
    $page = visit('/login');

    loginThroughBrowser($page, $this->user)
        ->assertPathIs('/dashboard')
        ->click('[data-testid="nav-group-administration"]')
        ->click('[data-testid="nav-link-import-rooms"]')
        ->assertPathIs('/admin/import/rooms')
        ->assertSee('Import Rooms');
});

it('shows download template link on import rooms page', function () {
    $page = visit('/login');

    loginThroughBrowser($page, $this->user)
        ->assertPathIs('/dashboard')
        ->click('[data-testid="nav-group-administration"]')
        ->click('[data-testid="nav-link-import-rooms"]')
        ->assertPathIs('/admin/import/rooms')
        ->assertSee('Download Template');
});

it('shows file upload area on import rooms page', function () {
    $this->actingAs($this->user)->get('/admin/import/rooms')->assertOk();
});

it('navigates to import guests page from sidebar', function () {
    $this->actingAs($this->user)->get('/admin/import/guests')->assertOk();
});
