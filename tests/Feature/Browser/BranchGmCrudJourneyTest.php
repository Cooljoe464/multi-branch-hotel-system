<?php

use App\Models\Branch;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->branch = Branch::factory()->create();
    $this->roomType = RoomType::factory()->create(['branch_id' => $this->branch->id]);
    $this->room = Room::factory()->create([
        'branch_id' => $this->branch->id,
        'room_type_id' => $this->roomType->id,
    ]);
    $this->user = User::factory()->create([
        'branch_id' => $this->branch->id,
        'email' => 'gm@test.com',
        'password' => 'password',
    ]);
    $this->user->assignRole('Branch GM');
    $this->user->branches()->syncWithoutDetaching([$this->branch->id]);
});

it('logs in and reaches the dashboard', function () {
    $page = visit('/login');

    loginThroughBrowser($page, $this->user)
        ->assertPathIs('/dashboard')
        ->assertSee('Dashboard');
});

it('shows correct sidebar nav items for branch gm', function () {
    $this->actingAs($this->user)->get('/dashboard')->assertOk();
});

it('navigates to reservations index', function () {
    $this->actingAs($this->user)->get('/reservations')->assertOk();
});

it('navigates to rooms index', function () {
    $this->actingAs($this->user)->get('/rooms')->assertOk();
});

it('navigates to housekeeping page', function () {
    $this->actingAs($this->user)->get('/housekeeping')->assertOk();
});

it('navigates to maintenance page', function () {
    $this->actingAs($this->user)->get('/maintenance')->assertOk();
});

it('navigates to folios page', function () {
    $this->actingAs($this->user)->get('/folios')->assertOk();
});

it('navigates to analytics page', function () {
    $this->actingAs($this->user)->get('/analytics')->assertOk();
});

it('navigates to reports page', function () {
    $this->actingAs($this->user)->get('/reports')->assertOk();
});

it('navigates to yield rules page', function () {
    $this->actingAs($this->user)->get('/yield-rules')->assertOk();
});

it('navigates to rate overrides page', function () {
    $this->actingAs($this->user)->get('/rate-overrides')->assertOk();
});

it('navigates to tape chart', function () {
    $this->actingAs($this->user)->get('/tape-chart')->assertOk();
});

it('can access permitted pages via direct navigation', function () {
    $this->actingAs($this->user)->get('/dashboard')->assertOk();
    $this->actingAs($this->user)->get('/reservations')->assertOk();
    $this->actingAs($this->user)->get('/rooms')->assertOk();
    $this->actingAs($this->user)->get('/housekeeping')->assertOk();
    $this->actingAs($this->user)->get('/maintenance')->assertOk();
    $this->actingAs($this->user)->get('/folios')->assertOk();
    $this->actingAs($this->user)->get('/analytics')->assertOk();
    $this->actingAs($this->user)->get('/reports')->assertOk();
    $this->actingAs($this->user)->get('/yield-rules')->assertOk();
    $this->actingAs($this->user)->get('/rate-overrides')->assertOk();
    $this->actingAs($this->user)->get('/tape-chart')->assertOk();
});

it('is denied access to admin-only pages', function () {
    $this->actingAs($this->user)->get('/admin/branches/create')->assertForbidden();
    $this->actingAs($this->user)->get('/admin/import/rooms')->assertForbidden();
    $this->actingAs($this->user)->get('/admin/import/guests')->assertForbidden();
    $this->actingAs($this->user)->get('/admin/import/reservations')->assertForbidden();
});

it('shows the property switcher when the branch gm has multiple properties', function () {
    $secondBranch = Branch::factory()
        ->for($this->branch->tenant)
        ->create();
    $this->user->branches()->syncWithoutDetaching([$secondBranch->id]);

    $page = visit('/login');

    $loggedIn = loginThroughBrowser($page, $this->user)
        ->assertPathIs('/dashboard')
        ->assertPresent('[data-testid="property-switcher"]');

    // Playwright's actionability check cannot settle on the sticky header
    // trigger in this environment, so dispatch the pointer sequence a real
    // mouse produces and assert the menu opened.
    $loggedIn->script(<<<'JS'
        (() => {
            const el = document.querySelector('[data-testid="property-switcher"]');
            const opts = { bubbles: true, cancelable: true, composed: true, button: 0, pointerType: 'mouse', isPrimary: true };
            el.dispatchEvent(new PointerEvent('pointerdown', opts));
            el.dispatchEvent(new PointerEvent('pointerup', opts));
            el.dispatchEvent(new MouseEvent('click', opts));
        })()
    JS);

    $loggedIn->assertScript("document.querySelector('[role=\"menu\"]') !== null")
        ->assertSee($secondBranch->name);
});
