<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use Illuminate\Database\Seeder;

/**
 * Deterministic activity for marketing screenshots.
 *
 * Unlike the general seeders, this one avoids faker and rand(): every
 * reservation is derived from a fixed table and a fixed offset from today, so
 * captured screenshots look identical from one run to the next. Safe to
 * re-run because every write is firstOrCreate keyed by confirmation number.
 */
class DemoActivitySeeder extends Seeder
{
    /**
     * @var list<array{guest: string, email: string, status: string, offset: int, nights: int, source: string}>
     */
    private const STAYS = [
        ['guest' => 'Adaeze Okafor', 'email' => 'adaeze.okafor@example.com', 'status' => 'checked_in', 'offset' => -2, 'nights' => 4, 'source' => 'direct'],
        ['guest' => 'Chidi Balogun', 'email' => 'chidi.balogun@example.com', 'status' => 'checked_in', 'offset' => -1, 'nights' => 3, 'source' => 'booking.com'],
        ['guest' => 'Ngozi Eze', 'email' => 'ngozi.eze@example.com', 'status' => 'checked_in', 'offset' => -3, 'nights' => 5, 'source' => 'expedia'],
        ['guest' => 'Tunde Adeyemi', 'email' => 'tunde.adeyemi@example.com', 'status' => 'confirmed', 'offset' => 1, 'nights' => 2, 'source' => 'direct'],
        ['guest' => 'Amaka Nwosu', 'email' => 'amaka.nwosu@example.com', 'status' => 'confirmed', 'offset' => 2, 'nights' => 3, 'source' => 'phone'],
        ['guest' => 'Ibrahim Musa', 'email' => 'ibrahim.musa@example.com', 'status' => 'confirmed', 'offset' => 3, 'nights' => 1, 'source' => 'walk_in'],
        ['guest' => 'Folake Adebayo', 'email' => 'folake.adebayo@example.com', 'status' => 'checked_out', 'offset' => -5, 'nights' => 2, 'source' => 'booking.com'],
        ['guest' => 'Emeka Obi', 'email' => 'emeka.obi@example.com', 'status' => 'checked_out', 'offset' => -7, 'nights' => 3, 'source' => 'direct'],
        ['guest' => 'Halima Bello', 'email' => 'halima.bello@example.com', 'status' => 'confirmed', 'offset' => 5, 'nights' => 4, 'source' => 'expedia'],
        ['guest' => 'Segun Adeleke', 'email' => 'segun.adeleke@example.com', 'status' => 'checked_in', 'offset' => 0, 'nights' => 2, 'source' => 'walk_in'],
        ['guest' => 'Ifeoma Chukwu', 'email' => 'ifeoma.chukwu@example.com', 'status' => 'confirmed', 'offset' => 7, 'nights' => 3, 'source' => 'direct'],
        ['guest' => 'Yusuf Danjuma', 'email' => 'yusuf.danjuma@example.com', 'status' => 'checked_out', 'offset' => -10, 'nights' => 1, 'source' => 'phone'],
    ];

    public function run(): void
    {
        $branches = Branch::whereIn('code', ['DEMO-LOS', 'DEMO-ABV'])->get();

        foreach ($branches as $branch) {
            $rooms = Room::where('branch_id', $branch->id)->orderBy('number')->get();
            $types = RoomType::where('branch_id', $branch->id)->get()->keyBy('id');

            if ($rooms->isEmpty() || $types->isEmpty()) {
                continue;
            }

            foreach (self::STAYS as $index => $stay) {
                $room = $rooms[($index * 5 + $branch->id) % $rooms->count()];
                $type = $types->get($room->room_type_id) ?? $types->first();
                $nights = $stay['nights'];
                $checkIn = now()->addDays($stay['offset'])->toDateString();
                $checkOut = now()->addDays($stay['offset'] + $nights)->toDateString();
                $rate = (int) $type->base_rate;
                $total = $rate * $nights;

                Reservation::firstOrCreate(
                    [
                        'branch_id' => $branch->id,
                        'confirmation_number' => sprintf('%s-%03d', $branch->code, $index + 1),
                    ],
                    [
                        'room_id' => $room->id,
                        'room_type_id' => $type->id,
                        'status' => $stay['status'],
                        'source' => $stay['source'],
                        'guest_name' => $stay['guest'],
                        'guest_email' => $stay['email'],
                        'guest_phone' => '+234 800 000 '.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT),
                        'adults' => 2,
                        'children' => 0,
                        'check_in_date' => $checkIn,
                        'check_out_date' => $checkOut,
                        'actual_check_in_at' => in_array($stay['status'], ['checked_in', 'checked_out'], true)
                            ? now()->addDays($stay['offset'])->setTime(14, 0)
                            : null,
                        'actual_check_out_at' => $stay['status'] === 'checked_out'
                            ? now()->addDays($stay['offset'] + $nights)->setTime(11, 0)
                            : null,
                        'room_rate' => $rate,
                        'total_amount' => $total,
                        'amount_paid' => match ($stay['status']) {
                            'checked_out' => $total,
                            'checked_in' => (int) round($total / 2),
                            default => 0,
                        },
                        'currency_code' => 'NGN',
                        'payment_status' => match ($stay['status']) {
                            'checked_out' => 'paid',
                            'checked_in' => 'partial',
                            default => 'pending',
                        },
                        'is_group_booking' => false,
                    ],
                );
            }
        }
    }
}
