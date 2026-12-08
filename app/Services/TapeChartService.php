<?php

namespace App\Services;

use App\Events\ReservationMoved;
use App\Exceptions\AvailabilityException;
use App\Models\Reservation;
use App\Models\ReservationMove;
use App\Models\Room;
use App\Models\User;
use App\Support\BranchTime;
use Illuminate\Support\Facades\DB;

/**
 * Tape chart room allocation: assign unassigned arrivals to a physical
 * room and move active reservations between rooms.
 *
 * Pre-arrival writes are deliberately lighter than mid-stay moves. The
 * availability engine already owns the night holds, so allocation only
 * repoints nights and flips room state; mid-stay moves reuse the full
 * RoomMoveService transaction (door keys, tasks, events).
 */
class TapeChartService
{
    /**
     * @param  array<string, mixed>  $options  reason / confirm_rate_change / expected_total_minor
     */
    public function move(
        Reservation $reservation,
        Room $toRoom,
        ?User $movedBy = null,
        ?string $idempotencyKey = null,
        array $options = [],
    ): Reservation {
        return DB::transaction(function () use ($reservation, $toRoom, $movedBy, $idempotencyKey, $options): Reservation {
            if ($idempotencyKey !== null) {
                $replay = ReservationMove::where('reservation_id', $reservation->id)
                    ->where('idempotency_key', $idempotencyKey)
                    ->lockForUpdate()
                    ->first();

                if ($replay) {
                    return $reservation->fresh() ?? $reservation;
                }
            }

            $locked = Reservation::where('id', $reservation->id)->lockForUpdate()->firstOrFail();

            $this->assertMovable($locked);

            if ($toRoom->branch_id !== $locked->branch_id) {
                throw new AvailabilityException('ROOM_NOT_IN_BRANCH', 'The target room does not belong to this property.');
            }

            if ($toRoom->is_active !== true) {
                throw new AvailabilityException('ROOM_INACTIVE', "Room {$toRoom->number} is not active.");
            }

            $fromRoom = $locked->room_id !== null ? Room::where('id', $locked->room_id)->lockForUpdate()->first() : null;
            $target = Room::where('id', $toRoom->id)->lockForUpdate()->firstOrFail();

            if ($fromRoom && $target->id === $fromRoom->id) {
                throw new AvailabilityException('MOVE_SAME_ROOM', 'The guest is already in that room.');
            }

            if ($locked->room_type_id !== $target->room_type_id) {
                $this->assertRateChangeConfirmed($locked, $target, $options);
            }

            if ($fromRoom === null) {
                $this->assign($locked, $target);

                event(new ReservationMoved($locked->fresh() ?? $locked));

                return $locked->fresh() ?? $locked;
            }

            if ($locked->status === 'checked_in') {
                (new RoomMoveService)->move($locked, $target, $movedBy, $idempotencyKey, [
                    'reason' => isset($options['reason']) ? (string) $options['reason'] : null,
                ]);

                event(new ReservationMoved($locked->fresh() ?? $locked));

                return $locked->fresh() ?? $locked;
            }

            $this->movePreArrival($locked, $fromRoom, $target);

            event(new ReservationMoved($locked->fresh() ?? $locked));

            return $locked->fresh() ?? $locked;
        }, 3);
    }

    /**
     * Assign an unassigned arrival to a physical room. The availability
     * engine repoints the held nights onto the target room and enforces
     * the night conflicts; the room flips to reserved.
     */
    private function assign(Reservation $reservation, Room $toRoom): void
    {
        (new AvailabilityService)->setRoomForRemainingNights($reservation, $toRoom, BranchTime::today($reservation->branch));

        $reservation->saveWithVersion(['room_id' => $toRoom->id], (int) $reservation->version);

        $toRoom->update(['status' => 'reserved']);
    }

    /**
     * Pre-arrival move between two occupied-assignment rooms. Nights are
     * repointed by the availability engine; only room state flips, so no
     * door key or housekeeping task churn is introduced.
     */
    private function movePreArrival(Reservation $reservation, Room $fromRoom, Room $toRoom): void
    {
        (new AvailabilityService)->setRoomForRemainingNights($reservation, $toRoom, BranchTime::today($reservation->branch));

        $reservation->saveWithVersion(['room_id' => $toRoom->id], (int) $reservation->version);

        if ($fromRoom->status === 'occupied') {
            $fromRoom->update([
                'status' => 'dirty',
                'condition' => 'dirty',
                'condition_reason' => "Move of {$reservation->confirmation_number} to {$toRoom->number}.",
            ]);
        } else {
            $fromRoom->update(['status' => 'available']);
        }

        $toRoom->update(['status' => 'reserved']);
    }

    private function assertMovable(Reservation $reservation): void
    {
        if (! in_array($reservation->status, ['reserved', 'confirmed', 'checked_in'], true)) {
            throw new AvailabilityException('MOVE_STATE', 'Only active reservations can be moved.');
        }
    }

    /**
     * Fresh rate quote for moving a reservation to another room type. The
     * front end renders the rate-change confirmation dialog from this.
     *
     * @return array{room_type_id: int, total_minor: int, subtotal_minor: int, currency: string}
     */
    public function quote(Reservation $reservation, Room $toRoom): array
    {
        $branch = $reservation->branch;
        $roomType = $toRoom->roomType;

        if ($roomType === null) {
            throw new AvailabilityException('ROOM_TYPE_REQUIRED', 'The target room has no room type.');
        }

        $ratePlan = (new AvailabilityService)->defaultPlan($branch);

        if ($ratePlan === null) {
            throw new AvailabilityException('RATE_PLAN_REQUIRED', 'No active rate plan is configured for this property.');
        }

        $rateQuote = (new RateEngine)->price(
            $branch,
            $ratePlan,
            $roomType,
            $reservation->check_in_date->toDateString(),
            $reservation->check_out_date->toDateString(),
        );

        return [
            'room_type_id' => $roomType->id,
            'total_minor' => (int) $rateQuote['total_minor'],
            'subtotal_minor' => (int) $rateQuote['subtotal_minor'],
            'currency' => (string) $branch->currency_code,
        ];
    }

    /**
     * Moving to a different room type re-prices the stay; the front desk
     * must confirm the new total before the move is persisted.
     *
     * @param  array<string, mixed>  $options
     * @return array{room_type_id: int, total_minor: int, subtotal_minor: int, currency: string}
     */
    private function assertRateChangeConfirmed(Reservation $reservation, Room $toRoom, array $options): array
    {
        $quote = $this->quote($reservation, $toRoom);

        $expected = isset($options['expected_total_minor']) && $options['expected_total_minor'] !== null
            ? (int) $options['expected_total_minor']
            : (int) ($reservation->rate_snapshot['total_minor'] ?? 0);

        if (! ($options['confirm_rate_change'] ?? false) || $expected !== $quote['total_minor']) {
            throw new AvailabilityException('RATE_CHANGE_REQUIRED', 'Moving to a different room type requires confirming the new rate.', [
                'total_minor' => $quote['total_minor'],
            ]);
        }

        return $quote;
    }
}
