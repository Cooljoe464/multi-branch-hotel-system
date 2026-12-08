<?php

/**
 * Public marketing content and fallbacks.
 *
 * Platform-owner values stored in marketing_settings take precedence; these
 * values keep the public site complete before an owner fills the settings in.
 * Plan keys, prices and entitlements mirror database/seeders/PlanSeeder.php and
 * a feature test asserts the two stay in sync.
 */
$coreFeatures = [
    'pms.reservations', 'pms.front_desk', 'operations.housekeeping',
    'guests.profiles', 'rates.availability', 'finance.folios', 'reports.analytics',
];

return [
    'brand_name' => env('MARKETING_BRAND_NAME', 'HospitalityOS'),

    'annual_discount_percent' => (int) env('MARKETING_ANNUAL_DISCOUNT', 15),

    'ga4_measurement_id' => env('MARKETING_GA4_MEASUREMENT_ID'),

    'sales' => [
        'email' => env('MARKETING_SALES_EMAIL'),
        'phone' => env('MARKETING_SALES_PHONE'),
        'whatsapp' => env('MARKETING_WHATSAPP'),
        'address' => env('MARKETING_OFFICE_ADDRESS'),
        'legal_entity' => env('MARKETING_LEGAL_ENTITY', 'HospitalityOS'),
        'support_hours' => env('MARKETING_SUPPORT_HOURS', 'Monday to Saturday, 8am – 8pm WAT'),
    ],

    'seo' => [
        'default_image' => '/images/marketing/og-hospitalityos.png',
        'home' => [
            'title' => 'HospitalityOS — The operating system for multi-property hotels',
            'description' => 'Unify reservations, front desk, finance, housekeeping, F&B and guest messaging across every property. Built for multi-branch hotel groups in Nigeria and beyond.',
        ],
        'pricing' => [
            'title' => 'Pricing — HospitalityOS',
            'description' => 'Transparent monthly and annual plans for single hotels and multi-property groups. Compare modules, limits and support.',
        ],
        'security' => [
            'title' => 'Security & trust — HospitalityOS',
            'description' => 'How HospitalityOS isolates tenant data, controls access, records every financial action and keeps hotels operating through outages.',
        ],
        'contact' => [
            'title' => 'Book a demo — HospitalityOS',
            'description' => 'See HospitalityOS with your own property data. Book a guided demo for your hotel group.',
        ],
        'legal' => [
            'title' => 'Legal — HospitalityOS',
            'description' => 'Privacy, terms of service and data processing terms for the HospitalityOS platform.',
        ],
    ],

    'nav' => [
        ['label' => 'Platform', 'href' => '/#platform'],
        ['label' => 'Pricing', 'route' => 'pricing'],
        ['label' => 'Security', 'route' => 'security'],
        ['label' => 'Contact', 'route' => 'contact'],
    ],

    'home' => [
        'hero' => [
            'eyebrow' => 'Built for multi-property hospitality',
            'title' => 'Run every property like your best one.',
            'subtitle' => 'Reservations, front desk, finance, housekeeping, F&B and guest messaging — unified across your portfolio, and still working when the internet is not.',
            'primary_cta' => 'Book a demo',
            'secondary_cta' => 'See pricing',
            'note' => 'Guided onboarding · NGN billing · No per-user fees',
        ],

        'proof' => [
            ['value' => 'One ledger', 'label' => 'for every branch and currency'],
            ['value' => 'Offline-first', 'label' => 'front desk that keeps working'],
            ['value' => 'Audit-ready', 'label' => 'immutable financial journal'],
            ['value' => 'Role-based', 'label' => 'from owner to housekeeper'],
        ],

        'pillars' => [
            [
                'icon' => 'front-desk',
                'title' => 'Front Office & Reservations',
                'copy' => 'A single tape chart for arrivals, departures, moves and walk-ins across every property.',
                'points' => ['Tape chart & availability engine', 'Check-in, checkout & registration cards', 'Guest profiles and stay history'],
            ],
            [
                'icon' => 'revenue',
                'title' => 'Revenue & Distribution',
                'copy' => 'Rates, restrictions, seasons and channel sync in one place, with AI price proposals you approve.',
                'points' => ['Rate plans, seasons and promos', 'Channel manager and reliability view', 'Demand forecasts and price recommendations'],
            ],
            [
                'icon' => 'finance',
                'title' => 'Finance, Tax & Compliance',
                'copy' => 'Folios, cashier shifts, immutable journals, VAT workpapers and NRS-ready e-invoicing.',
                'points' => ['Folio routing, splits and city ledger', 'Trial balance and posting rules', 'Fiscal documents and statutory reports'],
            ],
            [
                'icon' => 'housekeeping',
                'title' => 'Housekeeping & Maintenance',
                'copy' => 'Assign, inspect and track rooms, linens, lost property and maintenance SLAs from one board.',
                'points' => ['Mobile housekeeping boards', 'Out-of-order and condition tracking', 'Assets, work orders and SLA checks'],
            ],
            [
                'icon' => 'fnb',
                'title' => 'F&B, POS & Kitchen',
                'copy' => 'Restaurant, bar and room service with kitchen display, recipes, costing and waste control.',
                'points' => ['Floor plans and tabs', 'Kitchen display and modifiers', 'Inventory, recipes and variance'],
            ],
            [
                'icon' => 'guest',
                'title' => 'Guest Experience & Concierge',
                'copy' => 'A guest portal, post-stay surveys and a WhatsApp concierge that answers with your property data.',
                'points' => ['Pre-arrival check-in and folio access', 'WhatsApp AI concierge with staff hand-off', 'Loyalty, upsells and surveys'],
            ],
            [
                'icon' => 'connectivity',
                'title' => 'Connectivity & Access',
                'copy' => 'Guest Wi-Fi, vouchers, speed tiers and door locks connected to the stay lifecycle.',
                'points' => ['MikroTik and FreeRADIUS integration', 'Vouchers, quotas and tier upsells', 'Mobile keys for major lock providers'],
            ],
            [
                'icon' => 'portfolio',
                'title' => 'Portfolio Control',
                'copy' => 'Group ledger, cross-branch search, central catalog and subscription entitlements for the whole group.',
                'points' => ['Consolidated group ledger with FX', 'Cross-branch guest and reservation search', 'Plans, modules and usage controls'],
            ],
        ],

        'deep_dives' => [
            [
                'eyebrow' => 'Portfolio control',
                'title' => 'One command center for every property.',
                'copy' => 'Owners and group teams see the same numbers the property teams do. Branch scoping keeps each hotel autonomous, while the group ledger consolidates revenue, receivables and FX in one view.',
                'points' => [
                    'Branch-level isolation with group-level oversight',
                    'Consolidated ledger and inter-branch transfers',
                    'Cross-branch search for guests and reservations',
                    'Role-specific navigation for every team',
                ],
                'visual' => 'portfolio',
            ],
            [
                'eyebrow' => 'Resilience',
                'title' => 'Keeps operating when the network does not.',
                'copy' => 'Front desk work cannot stop for a dropped connection. HospitalityOS is built offline-first, with idempotent writes, local sync and a conflict review queue so nothing is silently lost.',
                'points' => [
                    'Offline-first PWA for front desk and housekeeping',
                    'Idempotency keys on every mutating request',
                    'Conflict review and replay for offline work',
                    'Health, queue and readiness endpoints for operators',
                ],
                'visual' => 'offline',
            ],
            [
                'eyebrow' => 'Compliance',
                'title' => 'Audit-ready by design.',
                'copy' => 'Every financial action is written to an append-only journal, with tax profiles, VAT workpapers and fiscal documents generated from the same source of truth. Night audit and business date are explicit, controlled steps.',
                'points' => [
                    'Append-only journal and trial balance',
                    'NRS-ready fiscal documents and retries',
                    'VAT workpapers and supplier input VAT',
                    'Business date governance and night audit',
                ],
                'visual' => 'compliance',
            ],
            [
                'eyebrow' => 'Guest journey',
                'title' => 'From booking to checkout, one continuous record.',
                'copy' => 'Guests check in before arrival, view their folio, order room service, get Wi-Fi access and receive a mobile key. The WhatsApp concierge answers from the same property data, and hands off to staff when it should.',
                'points' => [
                    'Public booking engine per property',
                    'Pre-arrival check-in and guest portal',
                    'In-room ordering and folio payment',
                    'WhatsApp concierge with branch isolation',
                ],
                'visual' => 'guest',
            ],
        ],

        'steps' => [
            ['title' => 'Configure your property', 'copy' => 'Set branches, room types, rates, taxes and staff roles with the guided branch wizard.'],
            ['title' => 'Bring your data', 'copy' => 'Import rooms, guests and reservations, then connect channels, payments, locks and accounting.'],
            ['title' => 'Go live with support', 'copy' => 'Run night audit, train your teams and get a named onboarding contact through launch.'],
        ],

        'integrations' => [
            ['group' => 'Payments', 'items' => ['Paystack', 'Flutterwave']],
            ['group' => 'Distribution', 'items' => ['Channex', 'SiteMinder', 'RateGain', 'Cloudbeds']],
            ['group' => 'Accounting', 'items' => ['Xero', 'QuickBooks', 'Sage']],
            ['group' => 'Access control', 'items' => ['Assa Abloy', 'Salto', 'Dormakaba', 'TTLock', 'Duowin']],
            ['group' => 'Guest messaging', 'items' => ['Meta WhatsApp Cloud API']],
            ['group' => 'Network', 'items' => ['MikroTik', 'FreeRADIUS']],
        ],

        'faq' => [
            ['q' => 'Is HospitalityOS built for a single hotel or a group?', 'a' => 'Both. A single property runs on any plan, and multi-property groups get branch isolation, a consolidated group ledger and cross-branch search on Enterprise.'],
            ['q' => 'What happens when the internet goes down?', 'a' => 'Front desk and housekeeping keep working in the offline-first web app. Writes are queued locally with idempotency keys, then synced. Anything that conflicts is surfaced in a review queue rather than overwritten.'],
            ['q' => 'How is our data separated from other hotels?', 'a' => 'Every record is branch- and tenant-scoped, access is checked by role and permission on the server, and platform tables use row-level security. Staff only see the branches they are assigned to.'],
            ['q' => 'Can we migrate from our current PMS?', 'a' => 'Yes. Rooms, guests and reservations can be imported from spreadsheets or exports, and onboarding covers rates, taxes, opening balances and staff roles.'],
            ['q' => 'Which payments and channels are supported?', 'a' => 'Paystack and Flutterwave for payments, plus channel connectivity through Channex, SiteMinder, RateGain and Cloudbeds. Accounting exports support Xero, QuickBooks and Sage.'],
            ['q' => 'Do you support door locks and guest Wi-Fi?', 'a' => 'Yes. Mobile keys work with Assa Abloy, Salto, Dormakaba, TTLock and Duowin, and guest Wi-Fi runs on MikroTik with FreeRADIUS, including vouchers and speed tiers.'],
            ['q' => 'How does billing work?', 'a' => 'Plans are billed per property in NGN, monthly or annually. Annual billing carries a discount and is confirmed during onboarding. There are no per-user fees.'],
            ['q' => 'Is there a trial?', 'a' => 'We run guided trials with your own property data so your team can test real workflows. Book a demo and we will scope it with you.'],
        ],
    ],

    'plans' => [
        [
            'key' => 'starter',
            'name' => 'Starter',
            'monthly_price_minor' => 3_900_000,
            'currency' => 'NGN',
            'description' => 'For an independent hotel getting off spreadsheets.',
            'highlights' => [
                'Up to 15 rooms, 1 property',
                'Reservations, front desk and folios',
                'Guest profiles and check-in / checkout',
                'Daily ledger and business date',
                'Role-based staff access',
            ],
            'features' => $coreFeatures,
            'limits' => ['limits.rooms.max' => 15, 'limits.properties.max' => 1],
            'enterprise' => false,
        ],
        [
            'key' => 'growth',
            'name' => 'Growth',
            'monthly_price_minor' => 9_900_000,
            'currency' => 'NGN',
            'description' => 'For a busy property adding groups, channels and Wi-Fi.',
            'highlights' => [
                'Everything in Starter',
                'Up to 50 rooms, 1 property',
                'Group bookings and rooming lists',
                'Guest Wi-Fi vouchers',
                'Night audit and reporting',
            ],
            'features' => $coreFeatures,
            'limits' => ['limits.rooms.max' => 50, 'limits.properties.max' => 1],
            'enterprise' => false,
        ],
        [
            'key' => 'professional',
            'name' => 'Professional',
            'monthly_price_minor' => 19_900_000,
            'currency' => 'NGN',
            'description' => 'For full-service hotels running every department on one system.',
            'highlights' => [
                'Everything in Growth',
                'Up to 100 rooms, 1 property',
                'POS, kitchen display and inventory',
                'Door locks and mobile keys',
                'WhatsApp AI concierge',
                'Accounting exports and public API',
            ],
            'features' => $coreFeatures,
            'limits' => [
                'limits.rooms.max' => 100,
                'limits.properties.max' => 1,
                'limits.api.keys.max' => 5,
                'limits.api.daily_calls' => 10_000,
            ],
            'enterprise' => false,
        ],
        [
            'key' => 'enterprise',
            'name' => 'Enterprise',
            'monthly_price_minor' => 0,
            'currency' => 'NGN',
            'description' => 'For hotel groups consolidating multiple properties.',
            'highlights' => [
                'Everything in Professional',
                'Up to 50 properties, 1,000 rooms',
                'Consolidated group ledger and FX',
                'Dedicated onboarding and SLA',
                'SSO and security review',
                '25 API keys, 100,000 daily calls',
            ],
            'features' => $coreFeatures,
            'limits' => [
                'limits.rooms.max' => 1_000,
                'limits.properties.max' => 50,
                'limits.api.keys.max' => 25,
                'limits.api.daily_calls' => 100_000,
            ],
            'enterprise' => true,
        ],
    ],

    'included' => [
        'Branch-level access control',
        'Immutable audit trail',
        'Daily encrypted backups',
        'Guest portal and surveys',
        'NGN billing and invoices',
        'Guided onboarding',
    ],

    'security' => [
        'intro' => 'HospitalityOS holds guest records, staff identities and financial history. Security is enforced in the application, not promised in a policy document.',
        'pillars' => [
            ['icon' => 'isolation', 'title' => 'Tenant and branch isolation', 'copy' => 'Every query is scoped to a tenant and branch. Cross-branch access is an explicit, audited permission, never a default.'],
            ['icon' => 'access', 'title' => 'Least-privilege access', 'copy' => 'Spatie roles and granular permissions are checked server-side on every route, with MFA and passkeys available for privileged actions.'],
            ['icon' => 'audit', 'title' => 'Immutable audit trail', 'copy' => 'Financial entries are append-only. Voids, refunds, overrides and platform actions require reasons and land in an immutable log.'],
            ['icon' => 'encryption', 'title' => 'Encryption in transit and at rest', 'copy' => 'TLS everywhere, encrypted storage and branch secrets held outside the application database.'],
            ['icon' => 'resilience', 'title' => 'Resilience by default', 'copy' => 'Offline-first clients, idempotent writes, queue-backed integrations and documented disaster-recovery drills.'],
            ['icon' => 'privacy', 'title' => 'Privacy controls', 'copy' => 'Consent tracking, retention policies, data-subject requests and do-not-rent controls built into the guest record.'],
        ],
        'practices' => [
            'Server-side authorization on every route, not just hidden UI',
            'MFA step-up and a second approver for sensitive catalog and finance changes',
            'Row-level security on platform control-plane tables',
            'Rate limiting on authentication, booking, payment and public endpoints',
            'Idempotency keys on every mutating API request',
            'Secrets per branch, encrypted and rotated outside source control',
        ],
        'resilience' => [
            ['title' => 'Readiness and liveness', 'copy' => 'Health endpoints cover the app, database, cache and queues so monitors see the real state.'],
            ['title' => 'Backups and recovery', 'copy' => 'Daily encrypted backups with documented restore and disaster-recovery runbooks.'],
            ['title' => 'Integration isolation', 'copy' => 'Channel, payment and messaging integrations run through isolated drivers with bounded retries and failure visibility.'],
        ],
    ],

    'legal' => [
        'last_updated' => '25 November 2026',
    ],
];
