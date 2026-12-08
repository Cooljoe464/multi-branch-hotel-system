<?php

namespace App\Support;

use App\Models\User;

class DevBypass
{
    /**
     * Determine whether the given user is allowed to bypass interactive
     * security gates (such as MFA) in local/testing environments.
     *
     * Always returns false outside local/testing environments.
     */
    public static function allows(?User $user): bool
    {
        if (! $user instanceof User) {
            return false;
        }

        if (! app()->environment(['local', 'testing'])) {
            return false;
        }

        if (! config()->boolean('auth.dev_bypass.enabled', false)) {
            return false;
        }

        $emails = config('auth.dev_bypass.emails', []);

        return is_array($emails) && in_array(strtolower($user->email), array_map('strtolower', $emails), true);
    }
}
