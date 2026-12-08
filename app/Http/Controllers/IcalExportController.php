<?php

namespace App\Http\Controllers;

use App\Models\Room;
use App\Services\IcalService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class IcalExportController extends Controller
{
    /**
     * Public per-room iCal export consumed by OTAs (Airbnb, Booking.com, ...).
     * Each room has its own secret token, rotatable from the Calendar Sync admin area.
     *
     * Optional ?channel={feed id}: the per-channel link given to one OTA. Blocks imported from that
     * channel are left out so it is never sent its own bookings back. An unknown id (e.g. the feed was
     * removed) falls back to the full calendar, so dates are never under-blocked.
     */
    public function feed(Request $request, Room $room, string $token): Response
    {
        $expected = (string) $room->ical_export_token;

        if ($expected === '' || ! hash_equals($expected, $token)) {
            abort(404);
        }

        $room->loadMissing('roomType');

        $roomTypeName = $room->roomType?->name;
        $name = trim(($roomTypeName ?? 'Property').' - '.($room->city ?? 'Property'));

        $channel = $request->query('channel');
        $forFeedId = null;
        if (is_string($channel) && ctype_digit($channel) && $channel !== '') {
            $forFeedId = $room->icalFeeds()->whereKey((int) $channel)->value('id');
            $forFeedId = is_string($forFeedId) ? $forFeedId : null;
        }

        return response(IcalService::calendar(IcalService::generateForRoom($room, $forFeedId), $name), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="hms-'.$room->id.'.ics"',
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
