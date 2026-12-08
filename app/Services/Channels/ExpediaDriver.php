<?php

namespace App\Services\Channels;

use App\Contracts\ChannelDriver;
use App\Models\Branch;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Direct Expedia Partner Central (EQC AR) Driver.
 *
 * Architecture-ready first-party adapter for Expedia Group Connectivity
 * Availability & Rates (AR) JSON/REST API without an external channel manager.
 * Requires certified Expedia Connectivity Partner credentials in production.
 */
class ExpediaDriver implements ChannelDriver
{
    public const DEFAULT_ENDPOINT = 'https://services.expediapartnercentral.com/eqc/ar';

    public function name(): string
    {
        return 'expedia';
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{ok: bool, external_ref: string|null, error: string|null}
     */
    public function pushAri(string $idempotencyKey, array $payload): array
    {
        $endpointValue = config('services.expedia.endpoint', self::DEFAULT_ENDPOINT);
        $endpoint = is_string($endpointValue) && $endpointValue !== '' ? $endpointValue : self::DEFAULT_ENDPOINT;
        $username = config('services.expedia.username', 'test-eqc-user');
        $password = config('services.expedia.password', 'test-eqc-pass');

        try {
            $response = Http::withBasicAuth(
                is_string($username) ? $username : '',
                is_string($password) ? $password : '',
            )
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'X-Idempotency-Key' => $idempotencyKey,
                ])
                ->timeout(15)
                ->put($endpoint, [
                    'propertyId' => $payload['hotel_code'] ?? null,
                    'roomTypes' => $payload['room_types'] ?? [$payload],
                ]);

            if ($response->successful()) {
                $ref = $response->json('requestId') ?? 'exp-'.$idempotencyKey;

                return [
                    'ok' => true,
                    'external_ref' => is_string($ref) ? $ref : 'exp-'.$idempotencyKey,
                    'error' => null,
                ];
            }

            $error = $response->json('errors.0.message');

            return [
                'ok' => false,
                'external_ref' => null,
                'error' => is_string($error) ? $error : 'Expedia returned HTTP '.$response->status(),
            ];
        } catch (\Throwable $e) {
            Log::warning('ExpediaDriver pushAri failed: '.$e->getMessage(), ['key' => $idempotencyKey]);

            return ['ok' => false, 'external_ref' => null, 'error' => $e->getMessage()];
        }
    }

    /**
     * @return list<array{stay_date: string, channel_room_code: string, sellable: int, rate_minor: int|null}>
     */
    public function fetchInventory(Branch $branch, string $from, string $to): array
    {
        $endpointValue = config('services.expedia.endpoint', self::DEFAULT_ENDPOINT);
        $endpoint = is_string($endpointValue) && $endpointValue !== '' ? $endpointValue : self::DEFAULT_ENDPOINT;
        $username = config('services.expedia.username', 'test-eqc-user');
        $password = config('services.expedia.password', 'test-eqc-pass');

        try {
            $response = Http::withBasicAuth(
                is_string($username) ? $username : '',
                is_string($password) ? $password : '',
            )
                ->timeout(15)
                ->get($endpoint, [
                    'propertyId' => $branch->code,
                    'from' => $from,
                    'to' => $to,
                ]);

            if ($response->successful()) {
                $items = $response->json('inventory') ?? [];

                return $this->normalizeInventory($items);
            }
        } catch (\Throwable $e) {
            Log::warning('ExpediaDriver fetchInventory failed: '.$e->getMessage());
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
