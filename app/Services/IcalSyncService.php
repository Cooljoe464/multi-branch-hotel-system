<?php

namespace App\Services;

use App\Models\IcalBlock;
use App\Models\IcalFeed;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\RoomTypeInventory;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class IcalSyncService
{
    private const MAX_BYTES = 2 * 1024 * 1024;

    private const TIMEOUT_SECONDS = 15;

    /**
     * Fetch a URL feed and import its events. Never throws: the outcome is recorded on the feed.
     */
    public function syncFeed(IcalFeed $feed): bool
    {
        if (empty($feed->url)) {
            return false;
        }

        try {
            $events = IcalService::parse($this->fetch((string) $feed->url));
            $this->importEvents($feed, $events);

            return true;
        } catch (Throwable $e) {
            $feed->update([
                'last_synced_at' => now(),
                'last_status' => 'error',
                'last_error' => mb_substr($e->getMessage(), 0, 1000),
            ]);

            Log::warning('iCal feed sync failed', ['feed_id' => $feed->id, 'error' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * Replace a feed's blocks with the given events and recompute room availability for affected nights.
     * Our own exported dates echoed back by the channel are skipped (see IcalService::isOwnEvent()).
     *
     * @param  list<array{uid: string, summary: string|null, start: Carbon, end: Carbon}>  $events
     */
    public function importEvents(IcalFeed $feed, array $events): void
    {
        $room = $feed->room()->firstOrFail();

        $total = count($events);
        $events = array_values(array_filter($events, fn (array $event) => ! IcalService::isOwnEvent($event)));
        $skipped = $total - count($events);

        DB::transaction(function () use ($feed, $events, $room, $skipped) {
            $existing = $feed->blocks()->get(['id', 'uid', 'start_date', 'end_date']);
            [$rangeStart, $rangeEnd] = $this->rangeOf($existing->map(fn (IcalBlock $b) => [$b->start_date, $b->end_date]));

            $seenUids = [];
            foreach ($events as $event) {
                $seenUids[] = $event['uid'];

                IcalBlock::updateOrCreate(
                    ['ical_feed_id' => $feed->id, 'uid' => $event['uid']],
                    [
                        'room_id' => $room->id,
                        'summary' => $event['summary'],
                        'start_date' => $event['start']->format('Y-m-d'),
                        'end_date' => $event['end']->format('Y-m-d'),
                    ],
                );

                $rangeStart = $rangeStart === null || $event['start']->lessThan($rangeStart) ? $event['start']->copy() : $rangeStart;
                $rangeEnd = $rangeEnd === null || $event['end']->greaterThan($rangeEnd) ? $event['end']->copy() : $rangeEnd;
            }

            $feed->blocks()->whereNotIn('uid', $seenUids)->delete();

            $feed->update([
                'last_synced_at' => now(),
                'last_status' => 'ok',
                'last_error' => null,
                'events_count' => count($events),
                'skipped_count' => $skipped,
            ]);

            $this->recompute($room, $rangeStart, $rangeEnd);
        });
    }

    /**
     * Remove a feed and free the nights it was blocking.
     */
    public function deleteFeed(IcalFeed $feed): void
    {
        DB::transaction(function () use ($feed) {
            $room = $feed->room()->firstOrFail();
            [$start, $end] = $this->rangeOf($feed->blocks()->get(['start_date', 'end_date'])->map(fn (IcalBlock $b) => [$b->start_date, $b->end_date]));

            $feed->delete(); // blocks cascade

            $this->recompute($room, $start, $end);
        });
    }

    /**
     * Recompute blocked units for all of a feed's dates (used when a feed is activated/deactivated).
     */
    public function refreshFeedAvailability(IcalFeed $feed): void
    {
        $room = $feed->room()->firstOrFail();
        [$start, $end] = $this->rangeOf($feed->blocks()->get(['start_date', 'end_date'])->map(fn (IcalBlock $b) => [$b->start_date, $b->end_date]));

        $this->recompute($room, $start, $end);
    }

    /**
     * Upcoming nights where site bookings plus imported blocks exceed the room type's units (double bookings).
     *
     * @return Collection<int, array{room_type_id: int, date: non-falsy-string, total_rooms: int, sold: int, blocked: int}>
     */
    public function conflicts(): Collection
    {
        $rows = RoomTypeInventory::query()
            ->whereDate('stay_date', '>=', now()->format('Y-m-d'))
            ->whereRaw('sold + blocked > total_rooms')
            ->orderBy('stay_date')
            ->limit(200)
            ->get(['id', 'room_type_id', 'stay_date', 'total_rooms', 'sold', 'blocked']);

        if ($rows->isEmpty()) {
            return collect();
        }

        return $rows->map(fn (RoomTypeInventory $row) => [
            'room_type_id' => $row->room_type_id,
            'date' => $row->stay_date->format('Y-m-d'),
            'total_rooms' => (int) $row->total_rooms,
            'sold' => (int) $row->sold,
            'blocked' => (int) $row->blocked,
        ]);
    }

    /**
     * Fetch an .ics document from a feed URL.
     */
    private function fetch(string $url): string
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new InvalidArgumentException('Only http and https feed URLs are supported.');
        }

        // OTAs commonly publish webcal:// links; those are normalised before saving.
        $response = Http::timeout(self::TIMEOUT_SECONDS)
            ->withHeaders(['Accept' => 'text/calendar, text/plain;q=0.9, */*;q=0.5'])
            ->withOptions(['allow_redirects' => ['max' => 3, 'protocols' => ['http', 'https']]])
            ->get($url);

        if (! $response->successful()) {
            throw new RuntimeException("The calendar URL returned HTTP {$response->status()}.");
        }

        $body = $response->body();
        if (strlen($body) > self::MAX_BYTES) {
            throw new RuntimeException('The calendar is larger than 2 MB.');
        }

        return $body;
    }

    /**
     * @param  Collection<int, array{0: \Illuminate\Support\Carbon, 1: \Illuminate\Support\Carbon}>  $ranges
     * @return array{0: \Illuminate\Support\Carbon|null, 1: \Illuminate\Support\Carbon|null}
     */
    private function rangeOf(Collection $ranges): array
    {
        if ($ranges->isEmpty()) {
            return [null, null];
        }

        $start = null;
        $end = null;

        foreach ($ranges as $range) {
            if ($start === null || $range[0] < $start) {
                $start = $range[0];
            }

            if ($end === null || $range[1] > $end) {
                $end = $range[1];
            }
        }

        return [$start, $end];
    }

    /**
     * Recompute the blocked units of the room's room type for the affected nights.
     */
    private function recompute(Room $room, ?Carbon $start, ?Carbon $end): void
    {
        if ($start === null || $end === null || $end->lessThanOrEqualTo($start)) {
            return;
        }

        // Past nights don't matter; end is exclusive so the last blocked night is end - 1.
        $from = $start->copy()->max(now()->startOfDay());
        $to = $end->copy()->subDay();

        $roomType = $room->roomType;

        if ($roomType === null) {
            return;
        }

        $availability = new AvailabilityService;

        for ($date = $from->copy(); $date->lessThanOrEqualTo($to); $date = $date->copy()->addDay()) {
            $night = $date->toDateString();
            $target = IcalBlock::query()
                ->whereHas('room', fn ($query) => $query->where('room_type_id', $roomType->id))
                ->whereHas('feed', fn ($query) => $query->where('is_active', true))
                ->whereDate('start_date', '<=', $night)
                ->whereDate('end_date', '>', $night)
                ->count();

            $row = RoomTypeInventory::forRoomType($roomType->id)
                ->where('stay_date', $night)
                ->first();

            if ($row === null) {
                $row = RoomTypeInventory::create([
                    'branch_id' => $room->branch_id,
                    'room_type_id' => $roomType->id,
                    'stay_date' => $night,
                    'total_rooms' => $this->physicalRoomCount($room, $roomType),
                    'sold' => 0,
                    'blocked' => 0,
                    'overbooking_limit' => 0,
                ]);
            }

            $delta = $target - (int) $row->blocked;

            if ($delta !== 0) {
                $availability->addBlock($room->branch, $roomType, $night, $delta);
            }
        }
    }

    private function physicalRoomCount(Room $room, RoomType $roomType): int
    {
        return Room::query()
            ->where('branch_id', $room->branch_id)
            ->where('room_type_id', $roomType->id)
            ->where('is_active', true)
            ->count();
    }
}
