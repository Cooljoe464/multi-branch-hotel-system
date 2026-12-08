<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'paystack' => [
        'secret_key' => env('PAYSTACK_SECRET_KEY'),
        'public_key' => env('PAYSTACK_PUBLIC_KEY'),
    ],

    'flutterwave' => [
        'secret_key' => env('FLUTTERWAVE_SECRET_KEY'),
        'public_key' => env('FLUTTERWAVE_PUBLIC_KEY'),
        'webhook_hash' => env('FLUTTERWAVE_WEBHOOK_HASH'),
    ],

    'stripe' => [
        'secret_key' => env('STRIPE_SECRET_KEY'),
        'public_key' => env('STRIPE_PUBLIC_KEY'),
        'client_id' => env('STRIPE_CONNECT_CLIENT_ID'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        'connect_webhook_secret' => env('STRIPE_CONNECT_WEBHOOK_SECRET'),
        'application_fee_bps' => (int) env('STRIPE_PLATFORM_FEE_BPS', 0),
    ],

    'paypal' => [
        'client_id' => env('PAYPAL_CLIENT_ID'),
        'client_secret' => env('PAYPAL_CLIENT_SECRET'),
        'mode' => env('PAYPAL_MODE', 'sandbox'),
        'webhook_id' => env('PAYPAL_WEBHOOK_ID'),
        'platform_webhook_id' => env('PAYPAL_PLATFORM_WEBHOOK_ID'),
    ],

    'turnstile' => [
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret' => env('TURNSTILE_SECRET'),
    ],

    'firs' => [
        'endpoint' => env('FIRS_ENDPOINT'),
        'api_key' => env('FIRS_API_KEY'),
        'status_endpoint' => env('FIRS_STATUS_ENDPOINT'),
        'credit_note_endpoint' => env('FIRS_CREDIT_NOTE_ENDPOINT'),
        'reconcile_endpoint' => env('FIRS_RECONCILE_ENDPOINT'),
    ],

    'afri_invoice' => [
        'endpoint' => env('AFRI_INVOICE_ENDPOINT', 'https://api.afrinvoice.com/v1'),
        'api_key' => env('AFRI_INVOICE_API_KEY'),
        'service_id' => env('AFRI_INVOICE_SERVICE_ID'),
        'environment' => env('AFRI_INVOICE_ENV', 'sandbox'),
    ],

    'termii' => [
        'endpoint' => env('TERMII_ENDPOINT', 'https://api.ng.termii.com/api'),
        'api_key' => env('TERMII_API_KEY'),
        'sender_id' => env('TERMII_SENDER_ID', 'Hospitality'),
        'channel' => env('TERMII_CHANNEL', 'dnd'),
        'webhook_secret' => env('TERMII_WEBHOOK_SECRET'),
    ],

    // Identity OCR vendor (NIN/passport scans). Empty endpoint disables
    // vendor OCR and captures stay manual with ocr_pending status.
    // Overridable per platform through the SecretManager key ocr.api_key.
    'ocr' => [
        'endpoint' => env('OCR_ENDPOINT'),
        'key' => env('OCR_API_KEY'),
    ],

    // Accounting ledger OAuth apps. Per-branch client credentials live in
    // branch_secrets (xero.client_id, xero.client_secret, …) and win over
    // these environment-wide defaults.
    'xero' => [
        'client_id' => env('XERO_CLIENT_ID'),
        'client_secret' => env('XERO_CLIENT_SECRET'),
    ],

    'quickbooks' => [
        'client_id' => env('QUICKBOOKS_CLIENT_ID'),
        'client_secret' => env('QUICKBOOKS_CLIENT_SECRET'),
    ],

    'sage' => [
        'client_id' => env('SAGE_CLIENT_ID'),
        'client_secret' => env('SAGE_CLIENT_SECRET'),
    ],

    // PBX/telephony vendor adapter. 'null' is the vendor-less placeholder:
    // CDRs only arrive through the signed webhook until a real driver
    // (3CX, Asterisk, …) is registered in PbxDriverManager.
    'pbx' => [
        'driver' => env('PBX_DRIVER', 'null'),
    ],

    'whatsapp' => [
        'graph_version' => env('WHATSAPP_GRAPH_VERSION', 'v20.0'),
    ],

    // Concierge AI provider. 'openai' (also serving openrouter/google via
    // the OpenAI-compatible endpoint) or 'anthropic'; adding a vendor means
    // registering its adapter in ConciergeAiManager.
    'concierge_ai' => [
        'provider' => env('CONCIERGE_AI_PROVIDER', 'openai'),
        'providers' => [
            'openai' => [
                'base_url' => env('CONCIERGE_AI_OPENAI_BASE_URL', 'https://api.openai.com/v1'),
                'api_key' => env('CONCIERGE_AI_OPENAI_API_KEY'),
                'model' => env('CONCIERGE_AI_OPENAI_MODEL', 'gpt-4o-mini'),
            ],
            'anthropic' => [
                'base_url' => env('CONCIERGE_AI_ANTHROPIC_BASE_URL', 'https://api.anthropic.com'),
                'api_key' => env('CONCIERGE_AI_ANTHROPIC_API_KEY'),
                'model' => env('CONCIERGE_AI_ANTHROPIC_MODEL', 'claude-3-5-haiku-latest'),
            ],
            'openrouter' => [
                'base_url' => env('CONCIERGE_AI_OPENROUTER_BASE_URL', 'https://openrouter.ai/api/v1'),
                'api_key' => env('CONCIERGE_AI_OPENROUTER_API_KEY'),
                'model' => env('CONCIERGE_AI_OPENROUTER_MODEL', 'openai/gpt-4o-mini'),
            ],
            'google' => [
                'base_url' => env('CONCIERGE_AI_GOOGLE_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta/openai'),
                'api_key' => env('CONCIERGE_AI_GOOGLE_API_KEY'),
                'model' => env('CONCIERGE_AI_GOOGLE_MODEL', 'gemini-2.0-flash'),
            ],
        ],
    ],

    // Direct first-party OTA connectivity drivers (used when hotels connect
    // directly without a third-party channel manager).
    'booking_com' => [
        'endpoint' => env('BOOKING_COM_ENDPOINT', 'https://supply-xml.booking.com/hotels/xml'),
        'username' => env('BOOKING_COM_USERNAME'),
        'password' => env('BOOKING_COM_PASSWORD'),
    ],

    'expedia' => [
        'endpoint' => env('EXPEDIA_ENDPOINT', 'https://services.expediapartnercentral.com/eqc/ar'),
        'username' => env('EXPEDIA_USERNAME'),
        'password' => env('EXPEDIA_PASSWORD'),
    ],

    'airbnb' => [
        'endpoint' => env('AIRBNB_ENDPOINT', 'https://api.airbnb.com/v2'),
        'api_key' => env('AIRBNB_API_KEY'),
    ],

];
