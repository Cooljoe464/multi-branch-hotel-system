<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Web Guest Portal
    |--------------------------------------------------------------------------
    |
    | When disabled, web-facing guest portal routes return 404 while the
    | /public/v1/* guest API endpoints remain active for native mobile apps.
    |
    */
    'web_guest_portal' => (bool) env('FEATURE_WEB_GUEST_PORTAL', true),

    /*
    |--------------------------------------------------------------------------
    | Guest Portal Access
    |--------------------------------------------------------------------------
    |
    | Signed links are always valid. The email + confirmation unlock path is a
    | transitional affordance for links already in guests' inboxes; it stops
    | working after `email_unlock_until`.
    |
    */
    'guest_portal' => [
        'email_unlock_until' => env('FEATURE_GUEST_EMAIL_UNLOCK_UNTIL', '2027-01-31'),
        'unlock_ttl_minutes' => (int) env('FEATURE_GUEST_UNLOCK_TTL', 120),
    ],
];
