<?php

namespace Tests\Feature;

use App\Exceptions\AvailabilityException;
use App\Models\Branch;
use App\Models\MenuItem;
use App\Models\User;
use App\Services\MenuItemStockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MenuItemTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $branch;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->branch = Branch::factory()->create();
        $this->user = $this->makeAdminUser($this->branch);
    }

    public function test_can_list_menu_items(): void
    {
        MenuItem::factory()->count(3)->forBranch($this->branch->id)->create();
        $response = $this->actingAs($this->user)->get('/menu-items');
        $response->assertStatus(200);
    }

    public function test_can_create_menu_item(): void
    {
        $response = $this->actingAs($this->user)->post('/menu-items', [
            'category' => 'food',
            'name' => 'Grilled Chicken',
            'price' => 4500,
            'quantity' => 50,
        ]);
        $response->assertRedirect();
        $this->assertDatabaseHas('menu_items', ['name' => 'Grilled Chicken', 'branch_id' => $this->branch->id, 'quantity' => 50]);
    }

    public function test_can_create_menu_item_with_stock_quantity(): void
    {
        $response = $this->actingAs($this->user)->post('/menu-items', [
            'category' => 'food',
            'name' => 'Grilled Chicken',
            'price' => 4500,
            'quantity' => 12,
            'low_stock_threshold' => 3,
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('menu_items', [
            'name' => 'Grilled Chicken',
            'branch_id' => $this->branch->id,
            'quantity' => 12,
            'low_stock_threshold' => 3,
            'is_available' => true,
        ]);
    }

    public function test_can_update_menu_item(): void
    {
        $item = MenuItem::factory()->forBranch($this->branch->id)->create();
        $response = $this->actingAs($this->user)->put("/menu-items/{$item->id}", ['name' => 'Updated', 'price' => 5000]);
        $response->assertRedirect();
        $this->assertDatabaseHas('menu_items', ['id' => $item->id, 'name' => 'Updated', 'price' => 5000]);
    }

    public function test_updates_menu_item_stock_quantity_and_syncs_availability(): void
    {
        $item = MenuItem::factory()->forBranch($this->branch->id)->create([
            'quantity' => 10,
            'is_available' => true,
        ]);

        $response = $this->actingAs($this->user)->put("/menu-items/{$item->id}", ['quantity' => 0]);

        $response->assertRedirect();
        $this->assertDatabaseHas('menu_items', ['id' => $item->id, 'quantity' => 0, 'is_available' => false]);
    }

    public function test_can_delete_menu_item(): void
    {
        $item = MenuItem::factory()->forBranch($this->branch->id)->create();
        $response = $this->actingAs($this->user)->delete("/menu-items/{$item->id}");
        $response->assertRedirect();
        $this->assertSoftDeleted('menu_items', ['id' => $item->id]);
    }

    public function test_cannot_create_with_invalid_category(): void
    {
        $response = $this->actingAs($this->user)->post('/menu-items', ['category' => 'invalid', 'name' => 'Test', 'price' => 1000]);
        $response->assertSessionHasErrors('category');
    }

    public function test_stock_status_is_available_when_above_threshold(): void
    {
        $item = MenuItem::factory()->forBranch($this->branch->id)->create([
            'quantity' => 10,
            'low_stock_threshold' => 5,
            'is_available' => true,
        ]);

        expect($item->stockStatus())->toBe('available');
    }

    public function test_stock_status_is_almost_empty_when_at_or_below_threshold(): void
    {
        $item = MenuItem::factory()->forBranch($this->branch->id)->create([
            'quantity' => 5,
            'low_stock_threshold' => 5,
            'is_available' => true,
        ]);

        expect($item->stockStatus())->toBe('almost_empty');
    }

    public function test_stock_status_is_out_of_stock_when_quantity_is_zero(): void
    {
        $item = MenuItem::factory()->forBranch($this->branch->id)->create([
            'quantity' => 0,
            'low_stock_threshold' => 5,
            'is_available' => false,
        ]);

        expect($item->stockStatus())->toBe('out_of_stock');
    }

    public function test_stock_service_decrements_and_blocks_stock_out(): void
    {
        $item = MenuItem::factory()->forBranch($this->branch->id)->create([
            'quantity' => 2,
            'is_available' => true,
        ]);
        $service = new MenuItemStockService;

        $service->decrement($item, 2);

        expect($item->fresh()->quantity)->toBe(0);
        expect($item->fresh()->is_available)->toBeFalse();

        $this->expectException(AvailabilityException::class);
        $service->decrement($item, 1);
    }

    public function test_stock_service_restock_restores_availability(): void
    {
        $item = MenuItem::factory()->forBranch($this->branch->id)->create([
            'quantity' => 0,
            'is_available' => false,
        ]);
        $service = new MenuItemStockService;

        $service->restock($item, 5);

        expect($item->fresh()->quantity)->toBe(5);
        expect($item->fresh()->is_available)->toBeTrue();
    }
}
