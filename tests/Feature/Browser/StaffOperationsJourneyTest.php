<?php

use App\Models\Branch;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->branch = Branch::factory()->create();
});

it('loads the login page', function () {
    visit('/login')
        ->assertSee('Log in')
        ->assertPathIs('/login');
});

it('logs in as front desk staff and reaches the front desk dashboard', function () {
    $user = User::factory()->create([
        'branch_id' => $this->branch->id,
        'email' => 'frontdesk@test.com',
        'password' => 'password',
    ]);
    $user->assignRole('Front Desk');
    $user->branches()->syncWithoutDetaching([$this->branch->id]);

    $page = visit('/login');

    loginThroughBrowser($page, $user)
        ->assertPathIs('/front-desk')
        ->assertSee('Front Desk Dashboard');
});

it('shows validation errors on invalid login', function () {
    visit('/login')
        ->type('email', 'nonexistent@example.com')
        ->type('password', 'wrongpassword')
        ->press('Log in')
        ->assertSee('These credentials do not match our records.')
        ->assertPathIs('/login');
});

it('navigates to reservations from dashboard', function () {
    $user = User::factory()->create([
        'branch_id' => $this->branch->id,
        'email' => 'gm@test.com',
        'password' => 'password',
    ]);
    $user->assignRole('Branch GM');
    $user->branches()->syncWithoutDetaching([$this->branch->id]);

    $this->actingAs($user)->get('/reservations')->assertOk();
});

it('navigates to tape chart from dashboard', function () {
    $user = User::factory()->create([
        'branch_id' => $this->branch->id,
        'email' => 'gm-tape@test.com',
        'password' => 'password',
    ]);
    $user->assignRole('Branch GM');
    $user->branches()->syncWithoutDetaching([$this->branch->id]);

    $this->actingAs($user)->get('/tape-chart')->assertOk();
});

it('AC-041 logs out and purges the offline session boundary', function () {
    $user = User::factory()->create([
        'branch_id' => $this->branch->id,
        'email' => 'logout@test.com',
        'password' => 'password',
    ]);
    $user->assignRole('Front Desk');
    $user->branches()->syncWithoutDetaching([$this->branch->id]);

    $page = visit('/login');

    $page = loginThroughBrowser($page, $user);

    $page->script("localStorage.setItem('pos_offline_1', JSON.stringify([{offline_nonce: 'queued-1'}]))");
    $page->assertScript("localStorage.getItem('pos_offline_1') !== null");
    $page->click('[aria-haspopup="menu"]')
        ->click('[data-test="logout-button"]')
        ->assertDontSee('Dashboard')
        ->assertSee('Log in');

    $page->assertScript("localStorage.getItem('pos_offline_1') === null");
});
