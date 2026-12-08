<?php

namespace App\Services;

use App\Models\IcalBlock;
use App\Models\Reservation;
use App\Models\Room;
use Carbon\Carbon;
use InvalidArgumentException;

class IcalService
{
    private const PRODID = '-//HospitalityOS//CalendarSync//EN';

    private const UID_DOMAIN = 'hospitalityos.example.com';

    /** Summary of exported site reservations. Also used to recognise our own dates echoed back by a channel. */
    public const SUMMARY_RESERVED = 'Reserved - HospitalityOS';

    /** Summary of exported dates blocked by imported calendars. */
    public const SUMMARY_BLOCKED = 'Blocked - HospitalityOS';

    /** Imported events further out than this are ignored. */
    private const MAX_FUTURE_YEARS = 2;

    /**
     * Events for a room's public export: confirmed site reservations plus dates blocked by imported calendars,
     * so each OTA also sees blocks coming from the other channels. Contains no guest data.
     *
     * When $forFeedId is given (the per-channel export link), blocks imported from that same feed are left out,
     * so a channel is never sent its own bookings back.
     *
     * @return list<array{uid: string, start: Carbon, end: Carbon, summary: string}>
     */
    public static function generateForRoom(Room $room, ?string $forFeedId = null): array
    {
        $today = now()->startOfDay();

        $bookingEvents = Reservation::query()
            ->where('room_id', $room->id)
            ->whereIn('status', ['confirmed', 'checked_in'])
            ->whereDate('check_out_date', '>=', $today->format('Y-m-d'))
            ->get()
            ->map(fn (Reservation $reservation) => self::generateForReservation($reservation))
            ->all();

        $blockEvents = IcalBlock::query()
            ->where('room_id', $room->id)
            ->whereHas('feed', fn ($query) => $query->where('is_active', true))
            ->when($forFeedId !== null, fn ($query) => $query->where('ical_feed_id', '!=', $forFeedId))
            ->whereDate('end_date', '>=', $today->format('Y-m-d'))
            ->get()
            ->map(fn (IcalBlock $block) => [
                'uid' => 'block-'.$block->id.'@'.self::UID_DOMAIN,
                'start' => $block->start_date->copy()->startOfDay(),
                'end' => $block->end_date->copy()->startOfDay(),
                'summary' => self::SUMMARY_BLOCKED,
            ])
            ->all();

        return array_values(array_merge($bookingEvents, $blockEvents));
    }

    /**
     * @return array{uid: string, start: Carbon, end: Carbon, summary: string}
     */
    public static function generateForReservation(Reservation $reservation): array
    {
        $checkIn = Carbon::parse($reservation->check_in_date)->startOfDay();
        $checkOut = Carbon::parse($reservation->check_out_date)->startOfDay();

        if ($checkOut->lessThanOrEqualTo($checkIn)) {
            $checkOut = $checkIn->copy()->addDay();
        }

        return [
            'uid' => (string) $reservation->id.'@'.self::UID_DOMAIN,
            'start' => $checkIn,
            'end' => $checkOut,
            'summary' => self::SUMMARY_RESERVED,
        ];
    }

    /**
     * Whether an imported event is one of our own exported dates that a channel re-published
     * (some OTAs include imported calendars in their own export). Importing those would count
     * our own bookings twice and raise false double-booking conflicts.
     *
     * Only explicit markers are trusted: our UID domain or our exact summaries. An event that merely
     * has the same dates as a site booking is kept, because it may be a genuine double booking.
     *
     * @param  array{uid: string, summary: string|null}  $event
     */
    public static function isOwnEvent(array $event): bool
    {
        if (str_ends_with(strtolower($event['uid']), '@'.self::UID_DOMAIN)) {
            return true;
        }

        $summary = self::normaliseSummary($event['summary'] ?? '');

        return $summary !== '' && in_array($summary, [
            self::normaliseSummary(self::SUMMARY_RESERVED),
            self::normaliseSummary(self::SUMMARY_BLOCKED),
        ], true);
    }

    /**
     * Lower-case, unify dashes and collapse whitespace so summaries match across channels.
     */
    private static function normaliseSummary(string $summary): string
    {
        $summary = str_replace(['–', '—', '‒', '−'], '-', mb_strtolower(trim($summary)));

        return (string) preg_replace('/\s+/', ' ', $summary);
    }

    /**
     * Render events as an RFC 5545 calendar using all-day (VALUE=DATE) events, as OTAs expect.
     *
     * @param  list<array{uid: string, start: Carbon, end: Carbon, summary: string}>  $events
     */
    public static function calendar(array $events, ?string $name = null): string
    {
        $stamp = now()->utc()->format('Ymd\THis\Z');

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:'.self::PRODID,
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
        ];

        if ($name !== null && $name !== '') {
            $lines[] = 'X-WR-CALNAME:'.self::escape($name);
        }

        foreach ($events as $event) {
            $lines[] = 'BEGIN:VEVENT';
            $lines[] = 'UID:'.self::escape($event['uid']);
            $lines[] = 'DTSTAMP:'.$stamp;
            $lines[] = 'DTSTART;VALUE=DATE:'.$event['start']->format('Ymd');
            $lines[] = 'DTEND;VALUE=DATE:'.$event['end']->format('Ymd');
            $lines[] = 'SUMMARY:'.self::escape($event['summary']);
            $lines[] = 'STATUS:CONFIRMED';
            $lines[] = 'TRANSP:OPAQUE';
            $lines[] = 'END:VEVENT';
        }

        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map(self::fold(...), $lines))."\r\n";
    }

    /**
     * Parse an iCalendar document into all-day date ranges (end exclusive).
     * Skips cancelled, past, too-distant and malformed events.
     *
     * @return list<array{uid: string, summary: string|null, start: Carbon, end: Carbon}>
     *
     * @throws InvalidArgumentException when the content is not an iCalendar document
     */
    public static function parse(string $ics): array
    {
        $ics = preg_replace('/^\xEF\xBB\xBF/', '', $ics) ?? $ics;

        if (! str_contains(strtoupper($ics), 'BEGIN:VCALENDAR')) {
            throw new InvalidArgumentException('The file is not a valid iCalendar (.ics) document.');
        }

        // Unfold continuation lines (RFC 5545 §3.1).
        $unfolded = preg_replace("/\r?\n[ \t]/", '', $ics) ?? $ics;
        $lines = preg_split("/\r?\n/", $unfolded) ?: [];

        $today = now()->startOfDay();
        $horizon = $today->copy()->addYears(self::MAX_FUTURE_YEARS);

        $events = [];
        $current = null;

        foreach ($lines as $line) {
            $line = rtrim($line, "\r");
            $upper = strtoupper($line);

            if ($upper === 'BEGIN:VEVENT') {
                $current = [];

                continue;
            }

            if ($upper === 'END:VEVENT') {
                if (is_array($current)) {
                    $event = self::buildEvent($current);
                    if ($event !== null && $event['end']->greaterThan($today) && $event['start']->lessThan($horizon)) {
                        $events[] = $event;
                    }
                }
                $current = null;

                continue;
            }

            if (! is_array($current) || ! str_contains($line, ':')) {
                continue;
            }

            [$nameAndParams, $value] = explode(':', $line, 2);
            $parts = explode(';', $nameAndParams);
            $property = strtoupper(array_shift($parts));

            $params = [];
            foreach ($parts as $param) {
                if (str_contains($param, '=')) {
                    [$key, $paramValue] = explode('=', $param, 2);
                    $params[strtoupper($key)] = trim($paramValue, '"');
                }
            }

            $current[$property] = ['value' => $value, 'params' => $params];
        }

        return $events;
    }

    /**
     * @param  array<string, array{value: string, params: array<string, string>}>  $props
     * @return array{uid: string, summary: string|null, start: Carbon, end: Carbon}|null
     */
    private static function buildEvent(array $props): ?array
    {
        if (strtoupper(trim($props['STATUS']['value'] ?? '')) === 'CANCELLED') {
            return null;
        }

        $start = isset($props['DTSTART']) ? self::parseDate($props['DTSTART']['value'], $props['DTSTART']['params']) : null;
        if ($start === null) {
            return null;
        }

        $end = isset($props['DTEND']) ? self::parseDate($props['DTEND']['value'], $props['DTEND']['params']) : null;
        $end ??= $start->copy()->addDay();

        if ($end->lessThanOrEqualTo($start)) {
            // Same-day datetime events still occupy that night.
            $end = $start->copy()->addDay();
        }

        $summary = isset($props['SUMMARY']) ? self::unescape($props['SUMMARY']['value']) : null;
        $uid = trim($props['UID']['value'] ?? '');
        if ($uid === '') {
            // Stable fallback so re-syncs update instead of duplicating.
            $uid = 'generated-'.sha1($start->format('Ymd').'|'.$end->format('Ymd').'|'.($summary ?? ''));
        }

        return [
            'uid' => mb_substr($uid, 0, 255),
            'summary' => $summary !== null ? mb_substr($summary, 0, 255) : null,
            'start' => $start,
            'end' => $end,
        ];
    }

    /**
     * Parse DATE or DATE-TIME values to a calendar day (time component dropped).
     *
     * @param  array<string, string>  $params
     */
    private static function parseDate(string $value, array $params): ?Carbon
    {
        $value = trim($value);

        try {
            if (preg_match('/^(\d{8})$/', $value, $m)) {
                return Carbon::createFromFormat('Ymd', $m[1])?->startOfDay();
            }

            if (preg_match('/^(\d{8}T\d{6})(Z?)$/i', $value, $m)) {
                $tzId = $params['TZID'] ?? null;
                $timezone = $m[2] !== '' ? 'UTC' : $tzId;

                $date = Carbon::createFromFormat('Ymd\THis', strtoupper($m[1]), $timezone);

                $appTimezone = config('app.timezone');

                return $date?->setTimezone(is_string($appTimezone) ? $appTimezone : 'UTC')->startOfDay();
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }

    private static function escape(string $text): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\n"], ['\\\\', '\;', '\,', "\n", "\n"], $text);
    }

    private static function unescape(string $text): string
    {
        return trim(str_replace(['\\n', '\\N', '\\,', '\\;', '\\\\'], ["\n", "\n", ',', ';', '\\'], $text));
    }

    /**
     * Fold a content line at 75 octets (RFC 5545 §3.1) without splitting multibyte characters.
     */
    private static function fold(string $line): string
    {
        if (strlen($line) <= 75) {
            return $line;
        }

        $chunks = [];
        $current = '';
        $limit = 75;

        foreach (mb_str_split($line) as $char) {
            if (strlen($current) + strlen($char) > $limit) {
                $chunks[] = $current;
                $current = '';
                $limit = 74; // continuation lines start with a space
            }
            $current .= $char;
        }
        $chunks[] = $current;

        return implode("\r\n ", $chunks);
    }
}
