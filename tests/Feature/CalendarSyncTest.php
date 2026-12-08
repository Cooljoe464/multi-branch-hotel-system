<?php

use App\Models\Branch;
use App\Models\IcalBlock;
use App\Models\IcalFeed;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\RoomTypeInventory;
use App\Services\IcalService;
use App\Services\IcalSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

function calendarSyncSetup(): array
{
    $branch = Branch::factory()->create();
    $roomType = RoomType::factory()->create(['branch_id' => $branch->id]);
    $room = Room::factory()->create([
        'branch_id' => $branch->id,
        'room_type_id' => $roomType->id,
        'status' => 'available',
    ]);

    return [$branch, $roomType, $room];
}

function icsContent(string $uid, string $summary, string $start, string $end): string
{
    return "BEGIN:VCALENDAR\r\n"
        ."VERSION:2.0\r\n"
        ."PRODID:-//Test//OTA//EN\r\n"
        ."BEGIN:VEVENT\r\n"
        ."UID:{$uid}\r\n"
        .'DTSTART;VALUE=DATE:'.str_replace('-', '', $start)."\r\n"
        .'DTEND;VALUE=DATE:'.str_replace('-', '', $end)."\r\n"
        ."SUMMARY:{$summary}\r\n"
        ."END:VEVENT\r\n"
        ."END:VCALENDAR\r\n";
}

it('serves a room iCal export for the room token', function () {
    [$branch, $roomType, $room] = calendarSyncSetup();

    $response = $this->get("/ical/rooms/{$room->id}/{$room->ical_export_token}.ics");

    $response->assertOk()
        ->assertHeader('Content-Type', 'text/calendar; charset=utf-8');

    $content = $response->getContent();
    expect($content)->toContain('BEGIN:VCALENDAR')
        ->and($content)->toContain('VERSION:2.0')
        ->and($content)->toContain('METHOD:PUBLISH');
});

it('rejects a wrong export token', function () {
    [$branch, $roomType, $room] = calendarSyncSetup();

    $response = $this->get('/ical/rooms/'.$room->id.'/wrong-token.ics');

    $response->assertNotFound();
});

it('exports confirmed reservations as events', function () {
    [$branch, $roomType, $room] = calendarSyncSetup();

    $checkIn = now()->addDays(5)->format('Y-m-d');
    $checkOut = now()->addDays(7)->format('Y-m-d');

    Reservation::factory()->create([
        'branch_id' => $branch->id,
        'room_id' => $room->id,
        'room_type_id' => $roomType->id,
        'check_in_date' => $checkIn,
        'check_out_date' => $checkOut,
        'status' => 'confirmed',
        'guest_name' => 'OTA Guest',
        'guest_email' => 'guest@example.com',
        'adults' => 2,
        'children' => 0,
    ]);

    $response = $this->get('/ical/rooms/'.$room->id.'/'.(string) $room->ical_export_token.'.ics');

    $response->assertOk();

    $content = $response->getContent();
    expect($content)->toContain('BEGIN:VEVENT')
        ->and($content)->toContain('Reserved - HospitalityOS');
});

it('imports an OTA iCal feed and blocks the booked dates', function () {
    [$branch, $roomType, $room] = calendarSyncSetup();

    $start = now()->addDays(20)->format('Y-m-d');
    $end = now()->addDays(22)->format('Y-m-d');

    RoomTypeInventory::create([
        'branch_id' => $branch->id,
        'room_type_id' => $roomType->id,
        'stay_date' => $start,
        'total_rooms' => 5,
        'sold' => 0,
        'blocked' => 0,
        'overbooking_limit' => 0,
    ]);

    $feed = IcalFeed::create([
        'room_id' => $room->id,
        'name' => 'Airbnb',
        'url' => 'https://example.com/ota.ics',
        'is_active' => true,
    ]);

    Http::fake([
        'https://example.com/ota.ics' => Http::response(icsContent('ota-uid-1', 'Wedding', $start, $end)),
    ]);

    $sync = new IcalSyncService;
    expect($sync->syncFeed($feed))->toBeTrue();

    expect($feed->fresh()->last_status)->toBe('ok')
        ->and(IcalBlock::query()->where('uid', 'ota-uid-1')->count())->toBe(1);

    $block = IcalBlock::query()->where('uid', 'ota-uid-1')->first();
    expect($block->room_id)->toBe($room->id)
        ->and($block->start_date->format('Y-m-d'))->toBe($start)
        ->and($block->end_date->format('Y-m-d'))->toBe($end);

    // The block reduces sellable inventory on the affected nights.
    $row = RoomTypeInventory::forRoomType($roomType->id)->where('stay_date', $start)->first();
    expect((int) $row->blocked)->toBe(1);
});

it('skips our own exported events echoed back by a channel', function () {
    [$branch, $roomType, $room] = calendarSyncSetup();

    $start = now()->addDays(20)->format('Y-m-d');
    $end = now()->addDays(21)->format('Y-m-d');

    $feed = IcalFeed::create([
        'room_id' => $room->id,
        'name' => 'Channel',
        'url' => 'https://example.com/channel.ics',
        'is_active' => true,
    ]);

    Http::fake([
        'https://example.com/channel.ics' => Http::response(
            icsContent('ota-own-uid', IcalService::SUMMARY_RESERVED, $start, $end)
        ),
    ]);

    $sync = new IcalSyncService;
    $sync->syncFeed($feed);

    expect($feed->fresh()->skipped_count)->toBe(1)
        ->and(IcalBlock::count())->toBe(0);
});
