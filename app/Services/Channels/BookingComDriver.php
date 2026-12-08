<?php

namespace App\Services\Channels;

use App\Contracts\ChannelDriver;
use App\Models\Branch;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Direct Booking.com Connectivity XML/REST Driver.
 *
 * Architecture-ready first-party adapter for hotels connecting directly to
 * Booking.com's Connectivity API without an external channel manager.
 * Requires certified Booking.com Connectivity Partner credentials in production.
 */
class BookingComDriver implements ChannelDriver
{
    public const DEFAULT_ENDPOINT = 'https://supply-xml.booking.com/hotels/xml';

    public function name(): string
    {
        return 'booking_com';
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{ok: bool, external_ref: string|null, error: string|null}
     */
    public function pushAri(string $idempotencyKey, array $payload): array
    {
        $endpointValue = config('services.booking_com.endpoint', self::DEFAULT_ENDPOINT);
        $endpoint = is_string($endpointValue) && $endpointValue !== '' ? $endpointValue : self::DEFAULT_ENDPOINT;
        $username = config('services.booking_com.username', 'test-bcom-user');
        $password = config('services.booking_com.password', 'test-bcom-pass');

        try {
            $response = Http::withBasicAuth(
                is_string($username) ? $username : '',
                is_string($password) ? $password : '',
            )
                ->withHeaders([
                    'Content-Type' => 'application/xml',
                    'X-Idempotency-Key' => $idempotencyKey,
                ])
                ->timeout(15)
                ->withBody($this->buildAvailNotifXml($idempotencyKey, $payload), 'application/xml')
                ->post("{$endpoint}/availability");

            if ($response->successful()) {
                return [
                    'ok' => true,
                    'external_ref' => 'bcom-'.$idempotencyKey,
                    'error' => null,
                ];
            }

            return [
                'ok' => false,
                'external_ref' => null,
                'error' => 'Booking.com returned HTTP '.$response->status(),
            ];
        } catch (\Throwable $e) {
            Log::warning('BookingComDriver pushAri failed: '.$e->getMessage(), ['key' => $idempotencyKey]);

            return ['ok' => false, 'external_ref' => null, 'error' => $e->getMessage()];
        }
    }

    /**
     * @return list<array{stay_date: string, channel_room_code: string, sellable: int, rate_minor: int|null}>
     */
    public function fetchInventory(Branch $branch, string $from, string $to): array
    {
        $endpointValue = config('services.booking_com.endpoint', self::DEFAULT_ENDPOINT);
        $endpoint = is_string($endpointValue) && $endpointValue !== '' ? $endpointValue : self::DEFAULT_ENDPOINT;
        $username = config('services.booking_com.username', 'test-bcom-user');
        $password = config('services.booking_com.password', 'test-bcom-pass');

        try {
            $response = Http::withBasicAuth(
                is_string($username) ? $username : '',
                is_string($password) ? $password : '',
            )
                ->timeout(15)
                ->get("{$endpoint}/roomrates", [
                    'hotel_id' => $branch->code,
                    'from' => $from,
                    'to' => $to,
                ]);

            if ($response->successful()) {
                $items = $response->json('inventory') ?? [];

                return $this->normalizeInventory($items);
            }
        } catch (\Throwable $e) {
            Log::warning('BookingComDriver fetchInventory failed: '.$e->getMessage());
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function buildAvailNotifXml(string $idempotencyKey, array $payload): string
    {
        $rawHotel = $payload['hotel_code'] ?? 'HOTEL';
        $rawRoom = $payload['channel_room_code'] ?? 'STD';
        $rawDate = $payload['stay_date'] ?? now()->toDateString();
        $rawSellable = $payload['sellable'] ?? 0;

        $hotelCode = htmlspecialchars(is_string($rawHotel) ? $rawHotel : 'HOTEL', ENT_XML1);
        $roomCode = htmlspecialchars(is_string($rawRoom) ? $rawRoom : 'STD', ENT_XML1);
        $stayDate = htmlspecialchars(is_string($rawDate) ? $rawDate : now()->toDateString(), ENT_XML1);
        $sellable = is_int($rawSellable) ? $rawSellable : (is_numeric($rawSellable) ? (int) $rawSellable : 0);
        $echoToken = htmlspecialchars($idempotencyKey, ENT_XML1);

        return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<OTA_HotelAvailNotifRQ EchoToken="{$echoToken}" Version="1.0">
  <AvailStatusMessages HotelCode="{$hotelCode}">
    <AvailStatusMessage BookingLimit="{$sellable}">
      <StatusApplicationControl Start="{$stayDate}" End="{$stayDate}" InvTypeCode="{$roomCode}"/>
    </AvailStatusMessage>
  </AvailStatusMessages>
</OTA_HotelAvailNotifRQ>
XML;
    }

    /**
     * @return list<array{stay_date: string, channel_room_code: string, sellable: int, rate_minor: int|null}>
     */
    private function normalizeInventory(mixed $items): array
    {
        if (! is_array($items)) {
            return [];
        }

        $result = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $stayDate = $item['stay_date'] ?? null;
            $roomCode = $item['channel_room_code'] ?? null;
            $sellable = $item['sellable'] ?? null;
            $rateMinor = $item['rate_minor'] ?? null;

            if (! is_string($stayDate) || ! is_string($roomCode) || ! is_int($sellable)) {
                continue;
            }

            $result[] = [
                'stay_date' => $stayDate,
                'channel_room_code' => $roomCode,
                'sellable' => $sellable,
                'rate_minor' => is_int($rateMinor) ? $rateMinor : null,
            ];
        }

        return $result;
    }
}
