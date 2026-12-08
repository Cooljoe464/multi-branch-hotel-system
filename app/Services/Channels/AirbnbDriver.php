<?php

namespace App\Services\Channels;

use App\Contracts\ChannelDriver;
use App\Models\Branch;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Direct Airbnb Homes Connectivity API Driver.
 *
 * Architecture-ready first-party adapter for Airbnb's REST Connectivity API
 * (listings & calendar availability/pricing) without an external channel manager.
 * Requires certified Airbnb Connectivity Partner OAuth credentials in production.
 */
class AirbnbDriver implements ChannelDriver
{
    public const DEFAULT_ENDPOINT = 'https://api.airbnb.com/v2';

    public function name(): string
    {
        return 'airbnb';
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{ok: bool, external_ref: string|null, error: string|null}
     */
    public function pushAri(string $idempotencyKey, array $payload): array
    {
        $endpointValue = config('services.airbnb.endpoint', self::DEFAULT_ENDPOINT);
        $endpoint = is_string($endpointValue) && $endpointValue !== '' ? $endpointValue : self::DEFAULT_ENDPOINT;
        $apiKeyValue = config('services.airbnb.api_key', 'test-airbnb-key');
        $apiKey = is_string($apiKeyValue) ? $apiKeyValue : '';
        $rawListing = $payload['listing_id'] ?? $payload['channel_room_code'] ?? 'listing';
        $listingId = is_string($rawListing) ? $rawListing : 'listing';

        try {
            $response = Http::withHeaders([
                'X-Airbnb-API-Key' => $apiKey,
                'X-Idempotency-Key' => $idempotencyKey,
                'Content-Type' => 'application/json',
            ])
                ->timeout(15)
                ->put("{$endpoint}/calendar_operations", [
                    'listing_id' => $listingId,
                    'operations' => $payload['operations'] ?? [$payload],
                ]);

            if ($response->successful()) {
                $ref = $response->json('operation_id') ?? 'abnb-'.$idempotencyKey;

                return [
                    'ok' => true,
                    'external_ref' => is_string($ref) ? $ref : 'abnb-'.$idempotencyKey,
                    'error' => null,
                ];
            }

            $error = $response->json('error_message');

            return [
                'ok' => false,
                'external_ref' => null,
                'error' => is_string($error) ? $error : 'Airbnb returned HTTP '.$response->status(),
            ];
        } catch (\Throwable $e) {
            Log::warning('AirbnbDriver pushAri failed: '.$e->getMessage(), ['key' => $idempotencyKey]);

            return ['ok' => false, 'external_ref' => null, 'error' => $e->getMessage()];
        }
    }

    /**
     * @return list<array{stay_date: string, channel_room_code: string, sellable: int, rate_minor: int|null}>
     */
    public function fetchInventory(Branch $branch, string $from, string $to): array
    {
        $endpointValue = config('services.airbnb.endpoint', self::DEFAULT_ENDPOINT);
        $endpoint = is_string($endpointValue) && $endpointValue !== '' ? $endpointValue : self::DEFAULT_ENDPOINT;
        $apiKeyValue = config('services.airbnb.api_key', 'test-airbnb-key');
        $apiKey = is_string($apiKeyValue) ? $apiKeyValue : '';

        try {
            $response = Http::withHeaders([
                'X-Airbnb-API-Key' => $apiKey,
            ])
                ->timeout(15)
                ->get("{$endpoint}/calendars", [
                    'property_code' => $branch->code,
                    'start_date' => $from,
                    'end_date' => $to,
                ]);

            if ($response->successful()) {
                $items = $response->json('calendar') ?? [];

                return $this->normalizeInventory($items);
            }
        } catch (\Throwable $e) {
            Log::warning('AirbnbDriver fetchInventory failed: '.$e->getMessage());
        }

        return [];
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
