<?php

use App\Models\Branch;
use App\Models\ChannelProviderModel;
use App\Services\Channels\AirbnbDriver;
use App\Services\Channels\BookingComDriver;
use App\Services\Channels\ExpediaDriver;
use App\Services\ChannelService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

it('resolves direct first-party OTA drivers via ChannelService', function (): void {
    $service = app(ChannelService::class);

    $bookingProvider = new ChannelProviderModel(['settings' => ['driver' => 'booking_com']]);
    $expediaProvider = new ChannelProviderModel(['settings' => ['driver' => 'expedia']]);
    $airbnbProvider = new ChannelProviderModel(['settings' => ['driver' => 'airbnb']]);

    expect($service->driverFor($bookingProvider, 'booking_com'))->toBeInstanceOf(BookingComDriver::class)
        ->and($service->driverFor($expediaProvider, 'expedia'))->toBeInstanceOf(ExpediaDriver::class)
        ->and($service->driverFor($airbnbProvider, 'airbnb'))->toBeInstanceOf(AirbnbDriver::class);
});

it('pushes ARI and fetches inventory for Booking.com, Expedia, and Airbnb drivers', function (): void {
    Http::preventStrayRequests();
    Http::fake([
        'https://supply-xml.booking.com/hotels/xml/availability' => Http::response('<OK/>', 200),
        'https://supply-xml.booking.com/hotels/xml/roomrates*' => Http::response([
            'inventory' => [
                ['stay_date' => '2026-12-01', 'channel_room_code' => 'DLX', 'sellable' => 4, 'rate_minor' => 25000],
            ],
        ], 200),
        'https://services.expediapartnercentral.com/eqc/ar*' => Http::response([
            'requestId' => 'eqc-req-1',
            'inventory' => [
                ['stay_date' => '2026-12-01', 'channel_room_code' => 'SUITE', 'sellable' => 2, 'rate_minor' => 45000],
            ],
        ], 200),
        'https://api.airbnb.com/v2/calendar_operations' => Http::response([
            'operation_id' => 'abnb-op-1',
        ], 200),
        'https://api.airbnb.com/v2/calendars*' => Http::response([
            'calendar' => [
                ['stay_date' => '2026-12-01', 'channel_room_code' => 'VILLA-1', 'sellable' => 1, 'rate_minor' => 80000],
            ],
        ], 200),
    ]);

    $branch = Branch::factory()->create(['code' => 'PROP-100']);

    $bcom = new BookingComDriver;
    $bcomPush = $bcom->pushAri('key-bcom-1', ['hotel_code' => 'PROP-100', 'channel_room_code' => 'DLX', 'sellable' => 4]);
    $bcomInv = $bcom->fetchInventory($branch, '2026-12-01', '2026-12-02');
    expect($bcomPush['ok'])->toBeTrue()
        ->and($bcomPush['external_ref'])->toBe('bcom-key-bcom-1')
        ->and($bcomInv)->toHaveCount(1)
        ->and($bcomInv[0]['channel_room_code'])->toBe('DLX');

    $expedia = new ExpediaDriver;
    $expPush = $expedia->pushAri('key-exp-1', ['hotel_code' => 'PROP-100', 'channel_room_code' => 'SUITE', 'sellable' => 2]);
    $expInv = $expedia->fetchInventory($branch, '2026-12-01', '2026-12-02');
    expect($expPush['ok'])->toBeTrue()
        ->and($expPush['external_ref'])->toBe('eqc-req-1')
        ->and($expInv)->toHaveCount(1)
        ->and($expInv[0]['channel_room_code'])->toBe('SUITE');

    $airbnb = new AirbnbDriver;
    $abnbPush = $airbnb->pushAri('key-abnb-1', ['listing_id' => 'VILLA-1', 'sellable' => 1]);
    $abnbInv = $airbnb->fetchInventory($branch, '2026-12-01', '2026-12-02');
    expect($abnbPush['ok'])->toBeTrue()
        ->and($abnbPush['external_ref'])->toBe('abnb-op-1')
        ->and($abnbInv)->toHaveCount(1)
        ->and($abnbInv[0]['channel_room_code'])->toBe('VILLA-1');
});
