<?php

namespace App\Events;

use App\Models\Reservation;
use App\Models\ReservationMove;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ReservationMoved implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public Reservation $reservation,
        public ?ReservationMove $move = null,
    ) {}

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('branch.'.$this->reservation->branch_id),
        ];
    }

    public function broadcastAs(): string
    {
        return 'reservation.moved';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        $reservation = $this->reservation->fresh();

        return [
            'id' => $reservation?->id,
            'reservation_id' => $reservation?->id,
            'confirmation_number' => $reservation?->confirmation_number,
            'guest_name' => $reservation?->guest_name,
            'status' => $reservation?->status,
            'room_id' => $reservation?->room_id,
            'room_type_id' => $reservation->room_type_id,
            'check_in_date' => $reservation?->check_in_date?->toDateString(),
            'check_out_date' => $reservation?->check_out_date?->toDateString(),
            'moved_at' => $reservation?->updated_at?->toISOString(),
        ];
    }
}
