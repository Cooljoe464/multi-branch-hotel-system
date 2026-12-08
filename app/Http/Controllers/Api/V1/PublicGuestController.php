<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Models\Branch;
use App\Models\Branding;
use App\Models\Folio;
use App\Models\PublicPaymentIntent;
use App\Models\Reservation;
use App\Models\SpaAppointment;
use App\Models\SpaService;
use App\Models\Transaction;
use App\Models\UpsellOffer;
use App\Services\AvailabilityService;
use App\Services\MobileKeyService;
use App\Services\SpaBookingService;
use App\Services\UpsellService;
use App\Services\WebhookDispatcher;
use App\Services\WifiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use LogicException;

/**
 * Guest-facing API endpoints for native iOS/Android hotel apps:
 * folio inspection, self-check-out, and spa/service booking.
 */
class PublicGuestController extends Controller
{
    public function branding(Request $request, int $propertyId): JsonResponse
    {
        $branch = $this->branch($request);
        abort_unless($branch->id === $propertyId, 404);

        $branding = Branding::instance();
        $branchTheme = is_array($branch->theme) ? $branch->theme : [];

        return response()->json([
            'data' => [
                'property_id' => $branch->id,
                'property_name' => $branch->name,
                'app_name' => $branding->app_name,
                'logo_url' => $branchTheme['logo_url'] ?? $branding->logo_url,
                'primary_color' => $branchTheme['primary_color'] ?? $branding->primary_color,
                'secondary_color' => $branchTheme['secondary_color'] ?? $branding->secondary_color,
                'accent_color' => $branchTheme['accent_color'] ?? $branding->accent_color,
                'welcome_message' => $branchTheme['welcome_message'] ?? $branding->welcome_message,
                'footer_text' => $branding->footer_text,
                'enabled_modules' => $branding->enabled_modules ?? Branding::AVAILABLE_MODULES,
                'currency_code' => $branch->currency_code ?: $branding->currency_code,
                'currency_symbol' => $branch->currency_symbol ?: $branding->currency_symbol,
            ],
        ]);
    }

    public function folio(Request $request, string $confirmationNumber): JsonResponse
    {
        $branch = $this->branch($request);
        $reservation = $this->resolveAuthorizedReservation($request, $branch, $confirmationNumber);

        $folio = Folio::query()
            ->where('reservation_id', $reservation->id)
            ->with('transactions')
            ->first();

        $balance = $folio instanceof Folio ? (int) $folio->outstanding_balance : 0;

        return response()->json([
            'data' => [
                'confirmation_number' => $reservation->confirmation_number,
                'reservation_status' => $reservation->status,
                'eligible_for_self_checkout' => $reservation->status === 'checked_in' && $balance <= 0,
                'currency_code' => $branch->currency_code,
                'outstanding_balance_minor' => $balance,
                'folio_number' => $folio?->folio_number,
                'transactions' => $folio instanceof Folio
                    ? $folio->transactions->map(fn (Transaction $tx): array => [
                        'id' => $tx->id,
                        'type' => $tx->type,
                        'category' => $tx->category,
                        'description' => $tx->description,
                        'amount_minor' => $tx->amount,
                        'created_at' => $tx->created_at?->toIso8601String(),
                    ])->values()->all()
                    : [],
            ],
        ]);
    }

    public function selfCheckout(
        Request $request,
        string $confirmationNumber,
        AvailabilityService $availability,
        WebhookDispatcher $webhooks,
    ): JsonResponse {
        $branch = $this->branch($request);
        $reservation = $this->resolveAuthorizedReservation($request, $branch, $confirmationNumber);
        $reservation->load(['branch', 'room', 'folio']);

        if ($reservation->status === 'checked_out') {
            return response()->json([
                'data' => [
                    'confirmation_number' => $reservation->confirmation_number,
                    'status' => $reservation->status,
                    'checked_out_at' => $reservation->actual_check_out_at?->toIso8601String(),
                ],
            ]);
        }

        abort_unless($reservation->status === 'checked_in', 422, 'Only checked-in reservations can self-check-out.');

        $folio = $reservation->folio;
        $balance = $folio instanceof Folio ? (int) $folio->outstanding_balance : 0;
        abort_if($balance > 0, 422, 'Please settle your outstanding folio balance before checking out.');

        $this->revokeKeysBestEffort($reservation);

        $reservation->update([
            'status' => 'checked_out',
            'actual_check_out_at' => now(),
        ]);

        $availability->releaseFromDate($reservation->fresh() ?? $reservation, now()->toDateString());

        if ($reservation->room !== null) {
            $reservation->room->update(['status' => 'dirty']);
        }

        $webhooks->dispatch('reservation.checked_out', [
            'reservation_id' => $reservation->id,
            'confirmation_number' => $reservation->confirmation_number,
            'source' => 'guest_api',
        ], $branch->id);

        return response()->json([
            'data' => [
                'confirmation_number' => $reservation->confirmation_number,
                'status' => 'checked_out',
                'checked_out_at' => $reservation->actual_check_out_at?->toIso8601String(),
            ],
        ]);
    }

    public function spaServices(Request $request): JsonResponse
    {
        $branch = $this->branch($request);

        $services = SpaService::query()
            ->where('branch_id', $branch->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(fn (SpaService $service): array => [
                'id' => $service->id,
                'name' => $service->name,
                'category' => $service->category,
                'duration_minutes' => $service->duration_minutes,
                'price_minor' => $service->price_minor,
                'currency_code' => $branch->currency_code,
            ])
            ->all();

        return response()->json(['data' => $services]);
    }

    public function spaAppointments(Request $request, string $confirmationNumber): JsonResponse
    {
        $branch = $this->branch($request);
        $reservation = $this->resolveAuthorizedReservation($request, $branch, $confirmationNumber);

        $appointments = SpaAppointment::query()
            ->where('branch_id', $branch->id)
            ->where('reservation_id', $reservation->id)
            ->with('service:id,name,category')
            ->orderBy('scheduled_at')
            ->get()
            ->map(fn (SpaAppointment $appointment): array => [
                'id' => $appointment->id,
                'spa_service_id' => $appointment->spa_service_id,
                'service_name' => $appointment->service->name,
                'scheduled_at' => $appointment->scheduled_at->toIso8601String(),
                'duration_minutes' => $appointment->duration_minutes,
                'price_minor' => $appointment->price_minor,
                'status' => $appointment->status,
                'notes' => $appointment->notes,
            ])
            ->all();

        return response()->json(['data' => $appointments]);
    }

    public function bookSpaAppointment(
        Request $request,
        string $confirmationNumber,
        SpaBookingService $spaBooking,
    ): JsonResponse {
        $branch = $this->branch($request);
        $reservation = $this->resolveAuthorizedReservation($request, $branch, $confirmationNumber);

        /** @var array{spa_service_id: int, scheduled_at: string, spa_therapist_id?: int|null, notes?: string|null} $validated */
        $validated = $request->validate([
            'spa_service_id' => ['required', 'integer', 'min:1'],
            'scheduled_at' => ['required', 'date', 'after:now'],
            'spa_therapist_id' => ['nullable', 'integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $service = SpaService::query()
            ->where('branch_id', $branch->id)
            ->where('is_active', true)
            ->whereKey($validated['spa_service_id'])
            ->firstOrFail();

        $appointment = $spaBooking->book($branch, [
            'spa_service_id' => $service->id,
            'reservation_id' => $reservation->id,
            'guest_id' => $reservation->guest_id,
            'guest_name' => $reservation->guest_name ?? 'Guest',
            'scheduled_at' => $validated['scheduled_at'],
            'spa_therapist_id' => $validated['spa_therapist_id'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ]);

        return response()->json([
            'data' => [
                'id' => $appointment->id,
                'spa_service_id' => $appointment->spa_service_id,
                'scheduled_at' => $appointment->scheduled_at->toIso8601String(),
                'duration_minutes' => $appointment->duration_minutes,
                'price_minor' => $appointment->price_minor,
                'status' => $appointment->status,
            ],
        ], 201);
    }

    public function cancelSpaAppointment(
        Request $request,
        string $confirmationNumber,
        int $appointmentId,
        SpaBookingService $spaBooking,
    ): JsonResponse {
        $branch = $this->branch($request);
        $reservation = $this->resolveAuthorizedReservation($request, $branch, $confirmationNumber);

        $appointment = SpaAppointment::query()
            ->where('branch_id', $branch->id)
            ->where('reservation_id', $reservation->id)
            ->whereKey($appointmentId)
            ->firstOrFail();

        try {
            $cancelled = $spaBooking->cancel($appointment);
        } catch (LogicException $exception) {
            abort(422, $exception->getMessage());
        }

        return response()->json([
            'data' => [
                'id' => $cancelled->id,
                'status' => $cancelled->status,
            ],
        ]);
    }

    public function upsells(Request $request, string $confirmationNumber, UpsellService $upsells): JsonResponse
    {
        $branch = $this->branch($request);
        $reservation = $this->resolveAuthorizedReservation($request, $branch, $confirmationNumber);

        return response()->json([
            'data' => $upsells->quote($branch, $reservation),
        ]);
    }

    public function acceptUpsell(Request $request, string $confirmationNumber, UpsellService $upsells): JsonResponse
    {
        $branch = $this->branch($request);
        $reservation = $this->resolveAuthorizedReservation($request, $branch, $confirmationNumber);

        /** @var array{upsell_offer_id: int} $validated */
        $validated = $request->validate([
            'upsell_offer_id' => ['required', 'integer', 'min:1'],
        ]);

        $offer = UpsellOffer::forBranch($branch->id)
            ->active()
            ->whereKey($validated['upsell_offer_id'])
            ->firstOrFail();

        $headerKey = $request->header('X-Idempotency-Key');
        $idempotencyKey = is_string($headerKey) && $headerKey !== ''
            ? $headerKey
            : 'guest-upsell-'.$reservation->id.'-'.$offer->id;
        $acceptance = $upsells->accept(
            $reservation,
            $offer,
            null,
            $idempotencyKey,
        );

        return response()->json([
            'data' => [
                'id' => $acceptance->id,
                'upsell_offer_id' => $acceptance->upsell_offer_id,
                'fee_minor' => $acceptance->fee_minor,
            ],
        ], 201);
    }

    private function branch(Request $request): Branch
    {
        $branch = $request->attributes->get('branch');
        abort_unless($branch instanceof Branch, 404);

        return $branch;
    }

    private function resolveAuthorizedReservation(Request $request, Branch $branch, string $confirmationNumber): Reservation
    {
        $reservation = Reservation::query()
            ->where('branch_id', $branch->id)
            ->where('confirmation_number', $confirmationNumber)
            ->firstOrFail();

        /** @var ApiKey|null $apiKey */
        $apiKey = $request->attributes->get('public_api_key');
        $token = $request->header('X-Booking-Token');

        abort_unless(
            $apiKey instanceof ApiKey && is_string($token) && $token !== '',
            403,
            'A booking access token is required.',
        );

        $intent = PublicPaymentIntent::query()
            ->where('branch_id', $branch->id)
            ->where('api_key_id', $apiKey->id)
            ->where('reservation_id', $reservation->id)
            ->first();

        abort_unless(
            $intent instanceof PublicPaymentIntent
            && hash_equals($intent->access_token_hash, hash('sha256', $token)),
            403,
        );

        return $reservation;
    }

    private function revokeKeysBestEffort(Reservation $reservation): void
    {
        $services = [
            MobileKeyService::class => 'revokeForReservation',
            WifiService::class => 'revokeForReservation',
        ];

        foreach ($services as $serviceClass => $method) {
            try {
                app($serviceClass)->{$method}($reservation);
            } catch (\Throwable $e) {
                Log::warning("Guest API self-checkout {$serviceClass} revocation failed", ['error' => $e->getMessage()]);
            }
        }
    }
}
