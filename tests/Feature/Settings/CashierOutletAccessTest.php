<?php

use App\Models\Branch;
use App\Models\Outlet;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->branch = Branch::factory()->create();
    $this->manager = User::factory()->create(['branch_id' => $this->branch->id]);
    $this->manager->assignRole('Branch GM');
    $this->manager->branches()->syncWithoutDetaching([$this->branch->id]);

    $this->cashier = User::factory()->create(['branch_id' => $this->branch->id]);
    $this->cashier->assignRole('Cashier');
    $this->cashier->branches()->syncWithoutDetaching([$this->branch->id]);
});

test('outlet manager can assign and clear cashier pos outlets', function () {
    $outletA = Outlet::factory()->create(['branch_id' => $this->branch->id, 'is_active' => true]);
    $outletB = Outlet::factory()->create(['branch_id' => $this->branch->id, 'is_active' => true]);

    $this->actingAs($this->manager)
        ->put(route('settings.cashier-outlets.update', $this->cashier), [
            'outlet_ids' => [$outletA->id, $outletB->id],
        ])
        ->assertRedirect(route('settings.cashier-outlets.index'))
        ->assertSessionHasNoErrors();

    expect($this->cashier->fresh()->posOutlets->pluck('id')->all())
        ->toEqualCanonicalizing([$outletA->id, $outletB->id]);

    // Clearing all outlets (empty array) succeeds
    $this->actingAs($this->manager)
        ->put(route('settings.cashier-outlets.update', $this->cashier), [
            'outlet_ids' => [],
        ])
        ->assertRedirect(route('settings.cashier-outlets.index'))
        ->assertSessionHasNoErrors();

    expect($this->cashier->fresh()->posOutlets)->toHaveCount(0);
});

test('cannot assign outlets from another branch to a cashier', function () {
    $otherBranch = Branch::factory()->create();
    $foreignOutlet = Outlet::factory()->create(['branch_id' => $otherBranch->id, 'is_active' => true]);

    $this->actingAs($this->manager)
        ->put(route('settings.cashier-outlets.update', $this->cashier), [
            'outlet_ids' => [$foreignOutlet->id],
        ])
        ->assertSessionHasErrors('outlet_ids.0');
});
