<?php

namespace App\Http\Controllers;

use App\Exceptions\AvailabilityException;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomTypeInventory;
use App\Services\TapeChartService;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TapeChartController extends Controller
{
    use Concerns\EnsuresBranchAccess;

    public function index(Request $request): Response
    {
        return Inertia::render('tape-chart/Index', $this->tapeChartProps($request));
    }

    /**
     * Fresh rate quote for moving a reservation to another room type, so
     * the front end can render the rate-change confirmation before saving.
     */
    public function quote(Request $request, Reservation $reservation): Response
    {
        $reservation->load(['branch', 'roomType']);

        abort_unless($request->user() !== null, 401);

        $room = Room::findOrFail($request->integer('room_id'));

        $quote = (new TapeChartService)->quote($reservation, $room);

        return Inertia::render('tape-chart/Index', array_merge($this->tapeChartProps($request), [
            'quote' => $quote,
        ]));
    }

    public function move(Request $request, Reservation $reservation): RedirectResponse
    {
        $reservation->load(['branch', 'room', 'roomType']);

        $this->ensureBranchAccess($reservation->branch);

        if ($request->filled('version') && (int) $request->input('version') !== (int) $reservation->version) {
            return back()->withErrors(['version' => 'This reservation was changed by another user. Refresh the chart and try again.']);
        }

        $request->validate([
            'room_id' => 'required|exists:rooms,id',
            'version' => 'nullable|integer|min:1',
            'confirm_rate_change' => 'nullable|boolean',
            'expected_total_minor' => 'nullable|integer|min:0',
            'reason' => 'nullable|string|max:255',
        ]);

        $room = Room::findOrFail($request->integer('room_id'));

        try {
            $moved = (new TapeChartService)->move(
                $reservation,
                $room,
                $request->user(),
                $request->header('X-Idempotency-Key'),
                [
                    'confirm_rate_change' => $request->boolean('confirm_rate_change'),
                    'expected_total_minor' => $request->integer('expected_total_minor'),
                    'reason' => $request->string('reason')->value(),
                ],
            );
        } catch (AvailabilityException $e) {
            if ($e->availabilityCode === 'KEY_REISSUE_FAILED') {
                abort(502, $e->getMessage());
            }

            return back()->withErrors(['room_id' => $e->getMessage()]);
        }

        $movedReservation = $moved instanceof Reservation ? $moved : $reservation->fresh();

        return back()->with('toast', [
            'type' => 'success',
            'message' => 'Reservation '.$movedReservation->confirmation_number.' assigned to room '.$room->number.'.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function tapeChartProps(Request $request): array
    {
        $user = $request->user();
        abort_unless($user !== null, 401);

        $branchId = (int) $user->branch_id;

        $days = max(7, min(30, (int) $request->query('days', 14)));
        $startDate = is_string($request->query('start_date')) ? Carbon::parse($request->query('start_date')) : now()->startOfDay();
        $endDate = $startDate->copy()->addDays($days - 1);

        $rooms = Room::forBranch($branchId)
            ->with(['roomType', 'currentReservation'])
            ->where('is_active', true);

        if ($request->filled('floor')) {
            $rooms->where('floor', (string) $request->input('floor'));
        }

        if ($request->filled('wing')) {
            $rooms->where('wing', (string) $request->input('wing'));
        }

        $roomTypeId = $request->filled('room_type_id') ? (int) $request->input('room_type_id') : null;

        if ($roomTypeId !== null) {
            $rooms->where('room_type_id', $roomTypeId);
        }

        $rooms = $rooms
            ->orderBy('floor')
            ->orderBy('number')
            ->get();

        $reservations = Reservation::forBranch($branchId)
            ->whereIn('status', ['pending', 'confirmed', 'reserved', 'checked_in'])
            ->where('check_in_date', '<=', $endDate->format('Y-m-d'))
            ->where('check_out_date', '>', $startDate->format('Y-m-d'))
            ->with(['room', 'roomType'])
            ->get();

        $dates = [];
        $current = $startDate->copy();
        while ($current->lte($endDate)) {
            $dates[] = $current->format('Y-m-d');
            $current = $current->copy()->addDay();
        }

        $chartData = $this->buildChartData($rooms, $reservations, $dates);

        return [
            'rooms' => $rooms,
            'reservations' => $reservations,
            'unassignedReservations' => $this->buildUnassignedReservations($reservations, $startDate, $endDate),
            'availability' => $this->buildAvailability($branchId, $dates),
            'chartData' => $chartData,
            'dates' => $dates,
            'startDate' => $startDate->format('Y-m-d'),
            'endDate' => $endDate->format('Y-m-d'),
            'days' => $days,
        ];
    }

    /**
     * @param  Collection<int, Room>  $rooms
     * @param  Collection<int, Reservation>  $reservations
     * @param  list<string>  $dates
     * @return list<array<string, mixed>>
     */
    private function buildChartData(Collection $rooms, Collection $reservations, array $dates): array
    {
        $byRoomAndDate = [];

        foreach ($reservations as $reservation) {
            foreach ($this->nights($reservation) as $night) {
                if (isset($byRoomAndDate[$reservation->room_id][$night])) {
                    continue;
                }

                $byRoomAndDate[$reservation->room_id][$night] = $reservation;
            }
        }

        $chart = [];

        foreach ($rooms as $room) {
            $roomData = [
                'id' => $room->id,
                'number' => $room->number,
                'floor' => $room->floor,
                'wing' => $room->wing,
                'status' => $room->status,
                'room_type' => [
                    'id' => $room->roomType->id,
                    'name' => $room->roomType->name,
                    'code' => $room->roomType->code,
                ],
                'cells' => [],
            ];

            foreach ($dates as $date) {
                $reservation = $byRoomAndDate[$room->id][$date] ?? null;
                $carbonDate = Carbon::parse($date);

                $roomData['cells'][] = [
                    'date' => $date,
                    'status' => $room->status,
                    'is_check_in' => $reservation !== null && $carbonDate->isSameDay($reservation->check_in_date),
                    'is_check_out' => $reservation !== null && $carbonDate->copy()->addDay()->isSameDay($reservation->check_out_date),
                    'nights' => $reservation !== null ? (int) $reservation->nights : 0,
                    'reservation' => $reservation !== null ? [
                        'id' => $reservation->id,
                        'confirmation_number' => $reservation->confirmation_number,
                        'guest_name' => $reservation->guest_name,
                        'status' => $reservation->status,
                        'check_in_date' => $reservation->check_in_date->format('Y-m-d'),
                        'check_out_date' => $reservation->check_out_date->format('Y-m-d'),
                    ] : null,
                ];
            }

            $chart[] = $roomData;
        }

        return $chart;
    }

    /**
     * @param  Collection<int, Reservation>  $reservations
     * @return list<array<string, mixed>>
     */
    private function buildUnassignedReservations(Collection $reservations, CarbonInterface $startDate, CarbonInterface $endDate): array
    {
        $unassigned = [];

        foreach ($reservations as $reservation) {
            if ($reservation->room_id !== null) {
                continue;
            }

            if (! $reservation->check_in_date->lte($endDate) || ! $reservation->check_out_date->gt($startDate)) {
                continue;
            }

            $unassigned[] = [
                'id' => $reservation->id,
                'confirmation_number' => $reservation->confirmation_number,
                'guest_name' => $reservation->guest_name,
                'status' => $reservation->status,
                'check_in_date' => $reservation->check_in_date->toDateString(),
                'check_out_date' => $reservation->check_out_date->toDateString(),
                'nights' => (int) $reservation->check_in_date->diffInDays($reservation->check_out_date),
                'room_type' => [
                    'id' => $reservation->roomType?->id ?? 0,
                    'name' => $reservation->roomType?->name ?? '',
                    'code' => $reservation->roomType?->code ?? '',
                ],
            ];
        }

        return $unassigned;
    }

    /**
     * @param  list<string>  $dates
     * @return array<string, array<string, mixed>>
     */
    private function buildAvailability(int $branchId, array $dates): array
    {
        $rowsByDate = RoomTypeInventory::query()
            ->where('branch_id', $branchId)
            ->whereIn('stay_date', $dates)
            ->get()
            ->groupBy(fn (RoomTypeInventory $row) => $row->stay_date->toDateString());

        $availability = [];

        foreach ($dates as $date) {
            $rows = $rowsByDate[$date] ?? collect();

            $availability[$date] = [
                'date' => $date,
                'available' => (int) $rows->sum(fn (RoomTypeInventory $row) => $row->sellable()),
                'total_rooms' => (int) $rows->sum(fn (RoomTypeInventory $row) => $row->total_rooms),
                'sold' => (int) $rows->sum(fn (RoomTypeInventory $row) => $row->sold),
                'blocked' => (int) $rows->sum(fn (RoomTypeInventory $row) => $row->blocked),
                'held' => (int) $rows->sum(fn (RoomTypeInventory $row) => $row->held),
            ];
        }

        return $availability;
    }

    /**
     * @param  Collection<int, Reservation>  $reservations
     * @return list<string>
     */
    private function nights(Reservation $reservation): array
    {
        $nights = [];
        $start = $reservation->check_in_date->copy()->startOfDay();
        $end = $reservation->check_out_date->copy()->startOfDay();

        for ($day = $start->copy(); $day->lt($end);) {
            $nights[] = $day->toDateString();
            $day = $day->copy()->addDay();
        }

        return $nights;
    }
}
