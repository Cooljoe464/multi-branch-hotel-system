<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\MenuItem;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\TabletOrder;
use App\Models\TabletSession;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TabletBranchIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $branchA;

    protected Branch $branchB;

    protected User $user;

    protected TabletSession $sessionB;

    protected TabletOrder $orderB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $this->branchA = Branch::factory()->create();
        $this->branchB = Branch::factory()->create();

        $this->user = User::factory()->create(['branch_id' => $this->branchA->id]);
        $this->user->givePermissionTo(['rooms.manage', 'rooms.view']);
        $this->user->branches()->attach($this->branchA->id);

        $roomTypeB = RoomType::factory()->create(['branch_id' => $this->branchB->id]);
        $roomB = Room::factory()->create([
            'branch_id' => $this->branchB->id,
            'room_type_id' => $roomTypeB->id,
        ]);
        $reservationB = Reservation::factory()->forBranch($this->branchB->id)->create([
            'room_id' => $roomB->id,
            'room_type_id' => $roomTypeB->id,
        ]);

        $this->sessionB = TabletSession::factory()->create([
            'branch_id' => $this->branchB->id,
            'room_id' => $roomB->id,
            'reservation_id' => $reservationB->id,
            'confirmation_number' => $reservationB->confirmation_number,
        ]);

        $this->orderB = TabletOrder::factory()->create([
            'branch_id' => $this->branchB->id,
            'tablet_session_id' => $this->sessionB->id,
            'reservation_id' => $reservationB->id,
        ]);
    }

    public function test_cannot_create_an_order_on_another_branch_session(): void
    {
        $menuItem = MenuItem::factory()->create(['branch_id' => $this->branchB->id]);

        $this->actingAs($this->user)
            ->post('/tablet/orders', [
                'session_id' => $this->sessionB->id,
                'items' => [['menu_item_id' => $menuItem->id, 'quantity' => 1]],
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('tablet_orders', 1);
    }

    public function test_cannot_view_another_branch_order(): void
    {
        $this->actingAs($this->user)
            ->get("/tablet/orders/{$this->orderB->id}")
            ->assertForbidden();
    }

    public function test_cannot_track_another_branch_order(): void
    {
        $this->actingAs($this->user)
            ->get("/tablet/orders/{$this->orderB->id}/track")
            ->assertForbidden();
    }

    public function test_cannot_cancel_another_branch_order(): void
    {
        $this->actingAs($this->user)
            ->post("/tablet/orders/{$this->orderB->id}/cancel")
            ->assertForbidden();

        $this->assertDatabaseHas('tablet_orders', [
            'id' => $this->orderB->id,
            'status' => 'pending',
        ]);
    }

    public function test_cannot_pair_a_tablet_at_another_branch(): void
    {
        $this->actingAs($this->user)
            ->post('/tablet/pair', [
                'room_id' => $this->sessionB->room_id,
                'reservation_id' => $this->sessionB->reservation_id,
            ])
            ->assertForbidden();
    }

    public function test_cannot_pair_a_room_with_a_reservation_from_another_branch(): void
    {
        $roomTypeA = RoomType::factory()->create(['branch_id' => $this->branchA->id]);
        $roomA = Room::factory()->create([
            'branch_id' => $this->branchA->id,
            'room_type_id' => $roomTypeA->id,
        ]);

        $this->actingAs($this->user)
            ->post('/tablet/pair', [
                'room_id' => $roomA->id,
                'reservation_id' => $this->sessionB->reservation_id,
            ])
            ->assertStatus(422);

        $this->assertDatabaseMissing('tablet_sessions', [
            'room_id' => $roomA->id,
        ]);
    }

    public function test_cannot_unpair_another_branch_room(): void
    {
        $this->actingAs($this->user)
            ->post('/tablet/unpair', ['room_id' => $this->sessionB->room_id])
            ->assertForbidden();

        $this->assertDatabaseHas('tablet_sessions', [
            'id' => $this->sessionB->id,
            'wiped_at' => null,
        ]);
    }

    public function test_cannot_wipe_another_branch_session(): void
    {
        $this->actingAs($this->user)
            ->post('/tablet/wipe', ['tablet_session_id' => $this->sessionB->id])
            ->assertForbidden();

        $this->assertDatabaseHas('tablet_sessions', [
            'id' => $this->sessionB->id,
            'wiped_at' => null,
        ]);
    }
}
