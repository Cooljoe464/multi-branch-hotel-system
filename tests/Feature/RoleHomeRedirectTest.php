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

test('each role lands on its own home page after login', function (string $role, string $home) {
    $user = User::factory()->create(['branch_id' => $this->branch->id]);
    $user->assignRole($role);
    $user->branches()->syncWithoutDetaching([$this->branch->id]);

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect($home);
})->with([
    'front desk' => ['Front Desk', '/front-desk'],
    'cashier' => ['Cashier', '/pos'],
    'housekeeper' => ['Housekeeper', '/housekeeping'],
    'kitchen staff' => ['Kitchen Staff', '/kds'],
    'laundry attendant' => ['Laundry Attendant', '/laundry'],
    'auditor' => ['Auditor', '/audit/flags'],
    'branch gm' => ['Branch GM', '/dashboard'],
    'property owner' => ['Property Owner', '/dashboard'],
]);

test('an intended url still wins over the role home page', function () {
    $user = User::factory()->create(['branch_id' => $this->branch->id]);
    $user->assignRole('Housekeeper');
    $user->branches()->syncWithoutDetaching([$this->branch->id]);

    $this->get('/maintenance')->assertRedirect(route('login'));

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect('/maintenance');
});
