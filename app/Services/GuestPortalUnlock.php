<?php

namespace App\Services;

use App\Models\Reservation;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Tracks the short-lived "portal unlocked" state for a reservation.
 *
 * Guest portal routes accept either a signed URL (the permanent mechanism) or
 * a session unlock established by proving ownership of the booking email.
 * The email path is transitional and is closed by config once guests have
 * moved to the signed links issued by the new code.
 */
class GuestPortalUnlock
{
    public const SESSION_KEY = 'guest_portal.unlock';

    public const INTENDED_KEY = 'guest_portal.intended';

    public function unlock(Request $request, Reservation $reservation): void
    {
        if (! $request->hasSession()) {
            return;
        }

        $ttl = (int) config('features.guest_portal.unlock_ttl_minutes', 120);
        $expiresAt = now()->addMinutes(max(1, $ttl))->timestamp;

        $unlocks = $request->session()->get(self::SESSION_KEY, []);

        if (! is_array($unlocks)) {
            $unlocks = [];
        }

        $unlocks[(string) $reservation->id] = $expiresAt;

        $request->session()->put(self::SESSION_KEY, $unlocks);
    }

    public function isUnlocked(Request $request, Reservation $reservation): bool
    {
        $unlocks = $request->session()->get(self::SESSION_KEY, []);

        if (! is_array($unlocks)) {
            return false;
        }

        $expiresAt = $unlocks[(string) $reservation->id] ?? null;

        return is_numeric($expiresAt) && now()->timestamp < (int) $expiresAt;
    }

    public function clear(Request $request, Reservation $reservation): void
    {
        if (! $request->hasSession()) {
            return;
        }

        $unlocks = $request->session()->get(self::SESSION_KEY, []);

        if (! is_array($unlocks)) {
            return;
        }

        unset($unlocks[(string) $reservation->id]);

        $request->session()->put(self::SESSION_KEY, $unlocks);
    }

    /**
     * Whether the transitional email+confirmation unlock path is still open.
     */
    public function emailUnlockWindowOpen(): bool
    {
        $until = config('features.guest_portal.email_unlock_until');

        if (! is_string($until) || $until === '') {
            return false;
        }

        try {
            return now()->lessThanOrEqualTo(Carbon::parse($until)->endOfDay());
        } catch (\Throwable) {
            return false;
        }
    }
}
