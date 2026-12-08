<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WarehouseAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_tenant_staff_cannot_read_platform_warehouse_manifests(): void
    {
        $this->seed(RoleSeeder::class);

        $branch = Branch::factory()->create();
        $user = User::factory()->create(['branch_id' => $branch->id]);
        $user->givePermissionTo('analytics.view');
        $user->branches()->attach($branch->id);

        $this->actingAs($user)
            ->get('/analytics/warehouse')
            ->assertForbidden();
    }

    public function test_platform_staff_can_read_warehouse_manifests(): void
    {
        $branch = Branch::factory()->create();
        $user = $this->makeAdminUser($branch);

        $this->actingAs($user)
            ->get('/analytics/warehouse')
            ->assertOk();
    }
}
