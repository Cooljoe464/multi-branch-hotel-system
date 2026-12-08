<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Folio;
use App\Models\Reservation;
use App\Services\GuestCheckinToken;
use App\Services\GuestPortalUnlock;
use App\Services\IdentityService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class GuestPortalController extends Controller
{
    public function __construct(
        private readonly GuestCheckinToken $checkinToken,
        private readonly GuestPortalUnlock $unlock,
    ) {}

    public function index(): Response
    {
        return Inertia::render('guest/Index', [
            'defaultLocale' => Branch::active()->primary()->value('locale') ?? 'en',
        ]);
    }

    public function folio(string $confirmationNumber): Response
    {
        $reservation = Reservation::where('confirmation_number', $confirmationNumber)
            ->with(['branch', 'room', 'roomType', 'guest'])
            ->firstOrFail();

        $folio = Folio::whereHas('reservation', function ($q) use ($confirmationNumber) {
            $q->where('confirmation_number', $confirmationNumber);
        })
            ->with([
                'reservation.room',
                'reservation.roomType',
                'reservation.branch',
                'transactions',
            ])
            ->first();

        return Inertia::render('guest/Folio', [
            'folio' => $folio === null
                ? null
                : $folio->only(['id', 'folio_number', 'type', 'status', 'balance']),
            'reservation' => $this->reservationPayload($reservation),
            'guest' => $this->guestPayload($reservation),
            'transactions' => $folio === null
                ? collect()
                : $folio->transactions->sortByDesc('created_at')->values(),
        ]);
    }

    public function searchGuest(Request $request): Response
    {
        $request->validate([
            'email' => 'required|email',
            'confirmation' => 'required|string',
        ]);

        $confirmation = $request->string('confirmation')->value();
        $email = $request->string('email')->value();

        $reservation = Reservation::where('confirmation_number', $confirmation)
            ->where('guest_email', $email)
            ->with(['branch', 'room', 'roomType', 'guest'])
            ->first();

        if (! $reservation) {
            throw ValidationException::withMessages([
                'email' => 'No reservation found with this email and confirmation number.',
            ]);
        }

        // Prove ownership once; subsequent portal pages (ordering, payment,
        // check-in) are unlocked for the configured TTL.
        $this->unlock->unlock($request, $reservation);

        return Inertia::render('guest/Folio', [
            'folio' => null,
            'reservation' => $this->reservationPayload($reservation),
            'guest' => $this->guestPayload($reservation),
            'transactions' => collect(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function reservationPayload(Reservation $reservation): array
    {
        return [
            'confirmation_number' => $reservation->confirmation_number,
            'status' => $reservation->status,
            'check_in_date' => $reservation->check_in_date?->toDateString(),
            'check_out_date' => $reservation->check_out_date?->toDateString(),
            'actual_check_in_at' => $reservation->actual_check_in_at?->toIso8601String(),
            'actual_check_out_at' => $reservation->actual_check_out_at?->toIso8601String(),
            'guest_name' => $reservation->guest_name,
            'guest_email' => $reservation->guest_email,
            'guest_phone' => $reservation->guest_phone,
            'adults' => $reservation->adults,
            'children' => $reservation->children,
            'total_amount' => $reservation->total_amount,
            'amount_paid' => $reservation->amount_paid,
            'payment_status' => $reservation->payment_status,
            'room_rate' => $reservation->room_rate,
            'special_requests' => $reservation->special_requests,
            'created_at' => $reservation->created_at?->toIso8601String(),
            'nights' => $reservation->nights,
            'branch' => $reservation->branch?->only([
                'id', 'name', 'city', 'phone', 'email', 'currency_symbol',
            ]),
            'room' => $reservation->room?->only(['id', 'number']),
            'room_type' => $reservation->roomType?->only(['id', 'name']),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function guestPayload(Reservation $reservation): ?array
    {
        $guest = $reservation->guest;

        if ($guest === null) {
            return null;
        }

        return $guest->only([
            'first_name',
            'last_name',
            'email',
            'phone',
            'vip_status',
            'total_stays',
            'total_nights',
            'total_spent',
        ]);
    }

    /**
     * HMAC-signed self check-in token for a reservation. The subject binds the
     * confirmation number and expiry into the signature, so the link cannot be
     * forged without the application key and dies once expired.
     */
    public function checkinToken(Reservation $reservation): string
    {
        return $this->checkinToken->make($reservation);
    }

    public function checkinTokenValid(Reservation $reservation, ?string $token): bool
    {
        return $this->checkinToken->isValid($reservation, $token);
    }

    public function checkin(Request $request, string $confirmationNumber): Response
    {
        $reservation = Reservation::where('confirmation_number', $confirmationNumber)
            ->with(['branch', 'room', 'roomType', 'guest'])
            ->firstOrFail();

        if (! $this->checkinTokenValid($reservation, $this->checkinTokenFromRequest($request))) {
            abort(403, 'Invalid or expired check-in link.');
        }

        return Inertia::render('guest/Checkin', $this->checkinPayload($reservation));
    }

    public function checkinSubmit(Request $request, string $confirmationNumber): Response
    {
        $reservation = Reservation::where('confirmation_number', $confirmationNumber)
            ->with(['branch', 'room', 'roomType', 'guest'])
            ->firstOrFail();

        if (! $this->checkinTokenValid($reservation, $this->checkinTokenFromRequest($request))) {
            abort(403, 'Invalid or expired check-in link.');
        }

        $data = $request->validate([
            'eta' => ['nullable', 'date'],
            'vehicle' => ['nullable', 'string', 'max:64'],
            'signature' => ['nullable', 'string', 'max:255'],
            'id_type' => ['nullable', 'string', 'in:nin,passport,drivers'],
            'id_number' => ['nullable', 'string', 'max:64'],
            'id_scan' => ['nullable', 'file', 'mimes:jpeg,jpg,png,pdf', 'max:10240'],
        ]);

        if (! empty($data['id_type']) && $reservation->guest) {
            app(IdentityService::class)->capture(
                $reservation->guest,
                $data['id_type'],
                $data['id_number'] ?? null,
                $request->file('id_scan'),
            );
        }

        $reservation->update([
            'metadata' => array_merge($reservation->metadata ?? [], [
                'guest_self_checkin' => [
                    'eta' => $data['eta'] ?? null,
                    'vehicle' => $data['vehicle'] ?? null,
                    'signature' => $data['signature'] ?? null,
                    'id_type' => $data['id_type'] ?? null,
                    'submitted_at' => now()->toIso8601String(),
                ],
            ]),
        ]);

        return Inertia::render('guest/Checkin', $this->checkinPayload($reservation));
    }

    /**
     * @return array<string, mixed>
     */
    private function checkinPayload(Reservation $reservation): array
    {
        return [
            'branch' => $reservation->branch->only(['id', 'name', 'currency_code']),
            'room' => $reservation->room?->only(['id', 'number', 'status']),
            'roomType' => $reservation->roomType?->only(['id', 'name', 'code']),
            'reservation' => [
                'confirmation_number' => $reservation->confirmation_number,
                'status' => $reservation->status,
                'check_in_date' => $reservation->check_in_date?->toDateString(),
                'check_out_date' => $reservation->check_out_date?->toDateString(),
                'guest_name' => $reservation->guest_name,
                'guest_email' => $reservation->guest_email,
                'adults' => $reservation->adults,
                'children' => $reservation->children,
                'total_amount' => $reservation->total_amount,
            ],
            // The guest's own check-in form may pre-fill their identity, but
            // the scan/document is never echoed back.
            'guest' => $reservation->guest?->only([
                'id',
                'first_name',
                'last_name',
                'email',
                'phone',
                'id_type',
                'id_number',
            ]),
        ];
    }

    private function checkinTokenFromRequest(Request $request): ?string
    {
        $token = $request->input('token') ?? $request->query('token');

        return is_string($token) ? $token : null;
    }
}
