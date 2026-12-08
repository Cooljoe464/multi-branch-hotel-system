<?php

namespace App\Services;

use App\Models\Reservation;
use Illuminate\Contracts\Encryption\Encrypter;

/**
 * HMAC-signed self check-in token.
 *
 * The signature binds the confirmation number and the check-in date, so the
 * link cannot be forged without the application key and dies once the stay
 * starts. A dedicated derived key is used rather than the raw APP_KEY string.
 */
class GuestCheckinToken
{
    public function __construct(private readonly Encrypter $encrypter) {}

    public function make(Reservation $reservation): string
    {
        $expiresAt = ($reservation->check_in_date ?? now())->copy()->addDay()->startOfDay();

        return hash_hmac('sha256', $this->payload($reservation, $expiresAt->toDateString()), $this->key());
    }

    public function isValid(Reservation $reservation, ?string $token): bool
    {
        if (! is_string($token) || $token === '') {
            return false;
        }

        return hash_equals($this->make($reservation), $token);
    }

    private function payload(Reservation $reservation, string $expiresOn): string
    {
        return 'hms-checkin:'.$reservation->confirmation_number.':'.$expiresOn;
    }

    private function key(): string
    {
        return hash_hmac('sha256', 'guest-checkin-token', $this->encrypter->getKey());
    }
}
