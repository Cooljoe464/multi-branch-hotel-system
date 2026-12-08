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

it('navigates to branch creation wizard from sidebar', function () {
    $page = visit('/login');

    loginThroughBrowser($page, $this->user)
        ->assertPathIs('/dashboard')
        ->click('[data-testid="nav-group-administration"]')
        ->click('[data-testid="nav-link-new-branch"]')
        ->assertPathIs('/admin/branches/create')
        ->assertSee('New Branch');
});

it('shows step 1 branch info form', function () {
    $page = visit('/login');

    loginThroughBrowser($page, $this->user)
        ->assertPathIs('/dashboard')
        ->click('[data-testid="nav-group-administration"]')
        ->click('[data-testid="nav-link-new-branch"]')
        ->assertPathIs('/admin/branches/create')
        ->assertSee('Branch Name')
        ->assertSee('Branch Code');
});

it('shows wizard step navigation', function () {
    $page = visit('/login');

    loginThroughBrowser($page, $this->user)
        ->assertPathIs('/dashboard')
        ->click('[data-testid="nav-group-administration"]')
        ->click('[data-testid="nav-link-new-branch"]')
        ->assertPathIs('/admin/branches/create')
        ->assertSee('Next')
        ->assertSee('Room Types');
});

it('shows import nav items in sidebar after login', function () {
    $page = visit('/login');

    loginThroughBrowser($page, $this->user)
        ->assertPathIs('/dashboard')
        ->click('[data-testid="nav-group-administration"]')
        ->assertSee('Import Rooms')
        ->assertSee('Import Guests')
        ->assertSee('Import Reservations');
});
