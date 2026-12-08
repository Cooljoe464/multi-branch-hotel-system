<?php

namespace App\Http\Controllers;

use App\Models\IcalBlock;
use App\Models\IcalFeed;
use App\Models\Room;
use App\Models\User;
use App\Services\IcalSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CalendarSyncController extends Controller
{
    public function __construct(
        private readonly IcalSyncService $sync,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user !== null, 401);

        $branchId = (int) $user->branch_id;

        $rooms = Room::query()
            ->where('branch_id', $branchId)
            ->with('roomType:id,name')
            ->orderBy('id')
            ->get();

        $feeds = IcalFeed::query()
            ->whereHas('room', fn ($query) => $query->where('branch_id', $branchId))
            ->with('room:branch_id,id,roomType:id,name')
            ->orderBy('name')
            ->get();

        $blocks = IcalBlock::query()
            ->whereHas('feed', fn ($query) => $query->whereHas('room', fn ($q) => $q->where('branch_id', $branchId)))
            ->with('feed:id,name,is_active')
            ->orderBy('start_date')
            ->limit(100)
            ->get();

        $conflicts = $this->sync->conflicts();

        return Inertia::render('calendar-sync/Index', [
            'rooms' => $rooms->map(fn (Room $room) => [
                'id' => $room->id,
                'label' => $room->roomType?->name.' #'.$room->number,
                'export_url' => $room->ical_export_token !== null ? $room->icalExportUrl() : null,
            ])->values(),
            'feeds' => $feeds->map(fn (IcalFeed $feed) => [
                'id' => $feed->id,
                // Paste this into the same channel's "import calendar" setting, so it never receives its own bookings back.
                'channel_export_url' => $feed->room?->icalExportUrlForChannel($feed),
                'room_id' => $feed->room_id,
                'room_label' => $this->roomLabel($feed->room),
                'name' => $feed->name,
                'url' => $feed->url,
                'is_active' => $feed->is_active,
                'last_synced_at' => $feed->last_synced_at?->toIso8601String(),
                'last_status' => $feed->last_status,
                'last_error' => $feed->last_error,
                'events_count' => $feed->events_count,
                'skipped_count' => $feed->skipped_count,
            ])->values(),
            'blocks' => $blocks->map(fn (IcalBlock $block) => [
                'id' => $block->id,
                'room_label' => $this->roomLabel($block->room),
                'feed_name' => $block->feed?->name,
                'summary' => $block->summary,
                'start_date' => $block->start_date->format('Y-m-d'),
                'end_date' => $block->end_date->format('Y-m-d'),
                'nights' => (int) $block->start_date->diffInDays($block->end_date),
            ])->values(),
            'conflicts' => $conflicts->values(),
        ]);
    }

    public function storeFeed(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user !== null, 401);

        /** @var array{room_id: int, name: string, url: string} $validated */
        $validated = $request->validate([
            'room_id' => ['required', 'integer', Rule::exists('rooms', 'id')],
            'name' => ['required', 'string', 'max:100'],
            'url' => ['required', 'string', 'max:2000'],
        ]);

        $room = $this->scopedRoom((int) $validated['room_id'], $user);

        $url = $this->normaliseUrl($validated['url']);

        $duplicate = IcalFeed::query()
            ->where('room_id', $room->id)
            ->where('url', $url)
            ->exists();
        if ($duplicate) {
            return back()->withErrors(['url' => 'This calendar URL is already connected to that room.']);
        }

        $feed = IcalFeed::create([
            'room_id' => $room->id,
            'name' => $validated['name'],
            'url' => $url,
            'is_active' => true,
        ]);

        return $this->sync->syncFeed($feed)
            ? $this->flashSuccess("Feed \"{$feed->name}\" added and synced ({$feed->events_count} event(s)).")
            : back()->with('error', "Feed \"{$feed->name}\" was added but the first sync failed: {$feed->last_error}");
    }

    public function updateFeed(Request $request, IcalFeed $feed): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user !== null, 401);

        $this->ensureFeedInBranch($feed, $user);

        /** @var array{name?: string, is_active?: bool} $validated */
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $activeChanged = array_key_exists('is_active', $validated) && (bool) $validated['is_active'] !== $feed->is_active;

        $feed->update($validated);

        if ($activeChanged) {
            $this->sync->refreshFeedAvailability($feed);

            return back()->with('success', $feed->is_active
                ? "\"{$feed->name}\" enabled. Its dates are blocked again."
                : "\"{$feed->name}\" paused. Its dates are no longer blocked.");
        }

        return back()->with('success', 'Feed updated.');
    }

    public function destroyFeed(IcalFeed $feed): RedirectResponse
    {
        $user = request()->user();
        abort_unless($user !== null, 401);

        $this->ensureFeedInBranch($feed, $user);

        $name = $feed->name;
        $this->sync->deleteFeed($feed);

        return $this->flashSuccess("Feed \"{$name}\" removed and its dates released.");
    }

    public function syncFeed(IcalFeed $feed): RedirectResponse
    {
        $user = request()->user();
        abort_unless($user !== null, 401);

        $this->ensureFeedInBranch($feed, $user);

        if (empty($feed->url)) {
            return back()->with('error', 'Only URL feeds can be re-synced. Upload a new file instead.');
        }

        return $this->sync->syncFeed($feed)
            ? $this->flashSuccess("\"{$feed->name}\" synced ({$feed->events_count} event(s)).")
            : back()->with('error', "\"{$feed->name}\" failed to sync: {$feed->last_error}");
    }

    public function syncAll(): RedirectResponse
    {
        $user = request()->user();
        abort_unless($user !== null, 401);

        $feeds = IcalFeed::query()
            ->whereNotNull('url')
            ->where('is_active', true)
            ->whereHas('room', fn ($query) => $query->where('branch_id', (int) $user->branch_id))
            ->get();

        if ($feeds->isEmpty()) {
            return back()->with('error', 'There are no active feed URLs to sync.');
        }

        $failed = $feeds->reject(fn (IcalFeed $feed) => $this->sync->syncFeed($feed))->count();

        return $failed === 0
            ? $this->flashSuccess("All {$feeds->count()} feed(s) synced.")
            : back()->with('error', "{$failed} of {$feeds->count()} feed(s) failed to sync. Check the status column.");
    }

    public function regenerateToken(Room $room): RedirectResponse
    {
        $user = request()->user();
        abort_unless($user !== null, 401);

        $this->scopedRoom($room->id, $user)->regenerateIcalExportToken();

        return $this->flashSuccess('New export URL generated. Update it on every channel that used the old one.');
    }

    private function scopedRoom(int $roomId, User $user): Room
    {
        $room = Room::findOrFail($roomId);

        if ($room->branch_id !== (int) $user->branch_id) {
            abort(403, 'Room does not belong to this property.');
        }

        return $room;
    }

    private function roomLabel(?Room $room): string
    {
        if ($room === null) {
            return 'Unknown room';
        }

        return ($room->roomType?->name ?? 'Property').' #'.$room->number;
    }

    private function ensureFeedInBranch(IcalFeed $feed, User $user): void
    {
        $room = $feed->room()->first();

        if ($room === null || $room->branch_id !== (int) $user->branch_id) {
            abort(403, 'Feed does not belong to this property.');
        }
    }

    private function normaliseUrl(string $url): string
    {
        $url = trim($url);

        // OTAs often share webcal:// links; they are plain https underneath.
        return (string) preg_replace('#^webcals?://#i', 'https://', $url);
    }
}
