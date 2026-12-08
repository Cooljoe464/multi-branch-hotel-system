<?php

namespace App\Services;

use App\Models\Reservation;
use Illuminate\Support\Facades\URL;

/**
 * Single source of guest portal URLs. Every link is signed so possession of a
 * confirmation number alone is never enough to reach guest data.
 */
class GuestPortalLink
{
    public const DEFAULT_TTL_DAYS = 30;

    public function folio(Reservation $reservation, int $days = self::DEFAULT_TTL_DAYS): string
    {
        return $this->signed('guest.folio', $reservation, $days, []);
    }

    public function order(Reservation $reservation, int $days = self::DEFAULT_TTL_DAYS): string
    {
        return $this->signed('guest.order.outlets', $reservation, $days, []);
    }

    public function checkin(Reservation $reservation, string $token, int $days = self::DEFAULT_TTL_DAYS): string
    {
        return $this->signed('guest.checkin', $reservation, $days, ['token' => $token]);
    }

    public function checkinSubmit(Reservation $reservation, string $token, int $days = self::DEFAULT_TTL_DAYS): string
    {
        return $this->signed('guest.checkin.submit', $reservation, $days, ['token' => $token]);
    }

    public function survey(Reservation $reservation, int $days = self::DEFAULT_TTL_DAYS): string
    {
        return $this->signed('surveys.show', $reservation, $days, []);
    }

    public function paymentCallback(Reservation $reservation, int $hours = 2): string
    {
        return URL::temporarySignedRoute(
            'guest.payment.callback',
            now()->addHours($hours),
            ['confirmationNumber' => $reservation->confirmation_number],
        );
    }

    /**
     * @param  array<string, string>  $extra
     */
    private function signed(string $route, Reservation $reservation, int $days, array $extra): string
    {
        return URL::temporarySignedRoute(
            $route,
            now()->addDays($days),
            ['confirmationNumber' => $reservation->confirmation_number, ...$extra],
        );
    }
}
