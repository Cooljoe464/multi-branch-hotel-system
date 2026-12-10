<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Dunning schedule
    |--------------------------------------------------------------------------
    |
    | Spec v1.1 OD-12: a 30 day trial, 7 days past due, 14 days of grace, then
    | the subscription is restricted. All values are configurable per agreement.
    |
    */

    'trial_days' => (int) env('BILLING_TRIAL_DAYS', 30),
    'past_due_days' => (int) env('BILLING_PAST_DUE_DAYS', 7),
    'grace_days' => (int) env('BILLING_GRACE_DAYS', 14),
    'invoice_due_days' => (int) env('BILLING_INVOICE_DUE_DAYS', 7),

    /*
    |--------------------------------------------------------------------------
    | Platform invoice tax
    |--------------------------------------------------------------------------
    |
    | VAT on the platform's own invoices, in basis points (750 = 7.5%). The rate
    | and the platform company's VAT status need tax-adviser sign-off (gate G-1)
    | before this is relied on for real invoices.
    |
    */

    'vat_basis_points' => (int) env('BILLING_VAT_BASIS_POINTS', 750),

    'invoice_prefix' => env('BILLING_INVOICE_PREFIX', 'HOS'),

    /*
    |--------------------------------------------------------------------------
    | Usage overage rate
    | --------------------------------------------------------------------
    |
    | Rate charged per metered API call beyond a plan's monthly allowance.
    |
    */

    'overage_rate_minor' => (int) env('BILLING_OVERAGE_RATE_MINOR', 0),

    /*
    |--------------------------------------------------------------------------
    | Annual add-on discount
    |--------------------------------------------------------------------------
    |
    | Annual add-on prices are derived from twelve monthly payments less this
    | discount, in basis points (1500 = 15%).
    |
    */

    'annual_discount_basis_points' => (int) env('BILLING_ANNUAL_DISCOUNT_BASIS_POINTS', 1500),

    /*
    |--------------------------------------------------------------------------
    | Tenant self-service
    |--------------------------------------------------------------------------
    |
    | When disabled, only the platform console can change a branch's plan or
    | add-ons; the tenant billing screen is read-only. Online payment needs a
    | provider secret key, otherwise only bank-transfer claims are offered.
    |
    */

    'self_service' => (bool) env('BILLING_SELF_SERVICE', false),

    'online_payments' => (bool) env('BILLING_ONLINE_PAYMENTS', true),

    'bank_details' => [
        'bank' => env('BILLING_BANK_NAME', ''),
        'account_name' => env('BILLING_BANK_ACCOUNT_NAME', ''),
        'account_number' => env('BILLING_BANK_ACCOUNT_NUMBER', ''),
        'note' => env('BILLING_BANK_NOTE', 'Use the invoice number as your transfer reference.'),
    ],

];
