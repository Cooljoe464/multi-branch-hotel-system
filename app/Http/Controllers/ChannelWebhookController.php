<?php

namespace App\Http\Controllers;

use App\Exceptions\AvailabilityException;
use App\Models\ChannelProviderModel;
use App\Services\ChannelService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChannelWebhookController extends Controller
{
    /**
     * Inbound OTA booking webhook. Authenticated by HMAC
     * (X-Channel-Signature over the raw body with the provider secret),
     * idempotent on the channel booking id.
     */
    public function store(Request $request, ChannelProviderModel $channelProvider): JsonResponse
    {
        $service = new ChannelService;

        $signature = $request->header('X-Channel-Signature');
        $signature = is_string($signature) ? $signature : null;

        if (! $service->verifySignature($channelProvider, $request->getContent(), $signature)) {
            return response()->json(['message' => 'Invalid signature.', 'code' => 'CHANNEL_SIGNATURE_INVALID'], 401);
        }

        $decoded = json_decode($request->getContent(), true);

        if (! is_array($decoded)) {
            return response()->json(['message' => 'Invalid payload.', 'code' => 'CHANNEL_BOOKING_INVALID'], 422);
        }

        // JSON objects decode with string keys; normalize so downstream
        // code works on array<string, mixed>.
        $payload = [];
        foreach ($decoded as $key => $value) {
            if (is_string($key)) {
                $payload[$key] = $value;
            }
        }

        try {
            $reservation = $service->handleInbound($channelProvider, $payload);
        } catch (AvailabilityException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'code' => $e->availabilityCode,
                'unavailable_dates' => $e->unavailableDates,
            ], $e->availabilityCode === 'OVERBOOK_FORBIDDEN' ? 403 : 422);
        }

        return response()->json([
            'reservation_id' => $reservation->id,
            'confirmation_number' => $reservation->confirmation_number,
        ], 201);
    }

    /**
     * Inbound direct first-party OTA reservation webhook for Booking.com,
     * Expedia, or Airbnb. Normalizes provider-specific payloads into the
     * canonical ChannelService::handleInbound() contract after HMAC check.
     */
    public function storeDirect(Request $request, string $driver, ChannelProviderModel $channelProvider): JsonResponse
    {
        abort_unless(in_array($driver, ['booking_com', 'expedia', 'airbnb'], true), 404);

        $service = new ChannelService;
        $signature = $request->header('X-Channel-Signature');
        $signature = is_string($signature) ? $signature : null;

        if (! $service->verifySignature($channelProvider, $request->getContent(), $signature)) {
            return response()->json(['message' => 'Invalid signature.', 'code' => 'CHANNEL_SIGNATURE_INVALID'], 401);
        }

        $decoded = json_decode($request->getContent(), true);
        if (! is_array($decoded)) {
            return response()->json(['message' => 'Invalid payload.', 'code' => 'CHANNEL_BOOKING_INVALID'], 422);
        }

        $raw = [];
        foreach ($decoded as $key => $value) {
            if (is_string($key)) {
                $raw[$key] = $value;
            }
        }

        $payload = $this->normalizeDirectOtaPayload($driver, $raw);

        try {
            $reservation = $service->handleInbound($channelProvider, $payload);
        } catch (AvailabilityException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'code' => $e->availabilityCode,
                'unavailable_dates' => $e->unavailableDates,
            ], $e->availabilityCode === 'OVERBOOK_FORBIDDEN' ? 403 : 422);
        }

        return response()->json([
            'driver' => $driver,
            'reservation_id' => $reservation->id,
            'confirmation_number' => $reservation->confirmation_number,
        ], 201);
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function normalizeDirectOtaPayload(string $driver, array $raw): array
    {
        if (isset($raw['channel_booking_id'], $raw['channel_room_code'], $raw['channel_rate_code'])) {
            return $raw;
        }

        return match ($driver) {
            'booking_com' => [
                'channel_booking_id' => $raw['res_id'] ?? $raw['booking_id'] ?? $raw['channel_booking_id'] ?? null,
                'channel_room_code' => $raw['room_id'] ?? $raw['inv_type_code'] ?? $raw['channel_room_code'] ?? null,
                'channel_rate_code' => $raw['rate_id'] ?? $raw['rate_plan_code'] ?? $raw['channel_rate_code'] ?? 'BAR',
                'check_in' => $raw['arrival_date'] ?? $raw['check_in'] ?? null,
                'check_out' => $raw['departure_date'] ?? $raw['check_out'] ?? null,
                'guest_name' => $raw['guest_name'] ?? 'Booking.com Guest',
                'guest_email' => $raw['guest_email'] ?? null,
                'total_minor' => $raw['total_minor'] ?? 0,
            ],
            'expedia' => [
                'channel_booking_id' => $raw['bookingId'] ?? $raw['reservationId'] ?? $raw['channel_booking_id'] ?? null,
                'channel_room_code' => $raw['roomTypeId'] ?? $raw['roomCode'] ?? $raw['channel_room_code'] ?? null,
                'channel_rate_code' => $raw['ratePlanId'] ?? $raw['rateCode'] ?? $raw['channel_rate_code'] ?? 'BAR',
                'check_in' => $raw['checkInDate'] ?? $raw['check_in'] ?? null,
                'check_out' => $raw['checkOutDate'] ?? $raw['check_out'] ?? null,
                'guest_name' => $raw['primaryGuestName'] ?? $raw['guest_name'] ?? 'Expedia Guest',
                'guest_email' => $raw['guest_email'] ?? null,
                'total_minor' => $raw['totalAmountMinor'] ?? $raw['total_minor'] ?? 0,
            ],
            'airbnb' => [
                'channel_booking_id' => $raw['reservation_id'] ?? $raw['confirmation_code'] ?? $raw['channel_booking_id'] ?? null,
                'channel_room_code' => $raw['listing_id'] ?? $raw['channel_room_code'] ?? null,
                'channel_rate_code' => $raw['rate_plan_id'] ?? $raw['channel_rate_code'] ?? 'BAR',
                'check_in' => $raw['start_date'] ?? $raw['check_in'] ?? null,
                'check_out' => $raw['end_date'] ?? $raw['check_out'] ?? null,
                'guest_name' => $raw['guest_first_name'] ?? $raw['guest_name'] ?? 'Airbnb Guest',
                'guest_email' => $raw['guest_email'] ?? null,
                'total_minor' => $raw['expected_payout_amount_minor'] ?? $raw['total_minor'] ?? 0,
            ],
            default => $raw,
        };
    }
}
