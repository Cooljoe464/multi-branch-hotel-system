<?php

namespace App\Http\Middleware;

use App\Models\Reservation;
use App\Services\GuestPortalLink;
use App\Services\GuestPortalUnlock;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gate for guest portal pages that expose a specific reservation.
 *
 * Access is granted by either:
 *  1. a signed URL issued by {@see GuestPortalLink}, or
 *  2. a session unlock established after proving the booking email during the
 *     transitional window configured in `features.guest_portal`.
 */
class GuestPortalAccess
{
    public function __construct(private readonly GuestPortalUnlock $unlock) {}

    /** @param Closure(Request): (Response) $next */
    public function handle(Request $request, Closure $next): Response
    {
        $confirmationNumber = (string) $request->route('confirmationNumber');
        abort_if($confirmationNumber === '', 404);

        if ($request->hasValidSignature()) {
            return $next($request);
        }

        $reservation = Reservation::query()
            ->where('confirmation_number', $confirmationNumber)
            ->first();

        if (! $reservation instanceof Reservation) {
            abort(404);
        }

        if ($this->unlock->isUnlocked($request, $reservation)) {
            return $next($request);
        }

        if ($this->unlock->emailUnlockWindowOpen()) {
            if ($request->expectsJson()) {
                abort(403, 'Please verify your booking email to open this page.');
            }

            $request->session()->put(GuestPortalUnlock::INTENDED_KEY, $request->fullUrl());

            return redirect()->route('guest.index', [
                'confirmation' => $confirmationNumber,
            ]);
        }

        abort(403, 'This link has expired. Contact the property for a new one.');
    }
}
