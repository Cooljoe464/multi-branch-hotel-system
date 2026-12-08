<?php

namespace App\Support;

/**
 * The code-backed feature catalogue: which capabilities exist, which module
 * they belong to, which tenant permission operates them, and how they are
 * monetised. Database rows (modules, features, plan versions, prices) are
 * derived from this manifest via `php artisan features:sync`.
 */
class FeatureManifest
{
    /**
     * @return array<int, array{
     *     key: string,
     *     module: string,
     *     permission: string,
     *     type: string,
     *     policy: string,
     *     unit: string|null,
     *     required: bool,
     *     description: string,
     * }>
     */
    public static function entries(): array
    {
        return [
            ['key' => 'pms.reservations', 'module' => 'pms', 'permission' => 'reservations.view', 'type' => 'boolean', 'policy' => 'included', 'unit' => null, 'required' => false, 'description' => 'Rooms, rates, availability, reservations, check-in and check-out.'],
            ['key' => 'pms.front_desk', 'module' => 'pms', 'permission' => 'front_desk.view', 'type' => 'boolean', 'policy' => 'included', 'unit' => null, 'required' => false, 'description' => 'Front desk operations.'],
            ['key' => 'pms.group_booking', 'module' => 'pms', 'permission' => 'reservations.manage', 'type' => 'boolean', 'policy' => 'addon', 'unit' => null, 'required' => false, 'description' => 'Group room blocks, rooming lists and event rooming.'],
            ['key' => 'operations.housekeeping', 'module' => 'operations', 'permission' => 'housekeeping.view', 'type' => 'boolean', 'policy' => 'included', 'unit' => null, 'required' => false, 'description' => 'Housekeeping boards, tasks and inspections.'],
            ['key' => 'guests.profiles', 'module' => 'guests', 'permission' => 'guests.view', 'type' => 'boolean', 'policy' => 'included', 'unit' => null, 'required' => false, 'description' => 'Guest profiles, preferences and stay history.'],
            ['key' => 'reports.analytics', 'module' => 'reports', 'permission' => 'reports.view', 'type' => 'boolean', 'policy' => 'included', 'unit' => null, 'required' => false, 'description' => 'Operational and revenue reporting.'],
            ['key' => 'rates.availability', 'module' => 'rates', 'permission' => 'rate_plans.view', 'type' => 'boolean', 'policy' => 'included', 'unit' => null, 'required' => false, 'description' => 'Rate plans, availability and restrictions.'],
            ['key' => 'finance.folios', 'module' => 'finance', 'permission' => 'folios.view', 'type' => 'boolean', 'policy' => 'included', 'unit' => null, 'required' => false, 'description' => 'Folios, receipts, payments, ledger, night audit and tax engine.'],
            ['key' => 'finance.accounting_export', 'module' => 'finance', 'permission' => 'accounting_export.view', 'type' => 'boolean', 'policy' => 'addon', 'unit' => null, 'required' => false, 'description' => 'General ledger export and accounting connectors.'],
            ['key' => 'einvoice.mbs', 'module' => 'einvoice', 'permission' => 'fiscal.view', 'type' => 'boolean', 'policy' => 'addon', 'unit' => null, 'required' => false, 'description' => 'NRS e-invoicing through the accredited partner.'],
            ['key' => 'finance.corporate_credit', 'module' => 'finance', 'permission' => 'corporate_accounts.view', 'type' => 'boolean', 'policy' => 'addon', 'unit' => null, 'required' => false, 'description' => 'Corporate credit ledger and statements.'],
            ['key' => 'events.bookings', 'module' => 'events', 'permission' => 'events.view', 'type' => 'boolean', 'policy' => 'addon', 'unit' => null, 'required' => false, 'description' => 'Room blocks, rooming lists and events.'],
            ['key' => 'rates.promotions', 'module' => 'rates', 'permission' => 'rate_plans.view', 'type' => 'boolean', 'policy' => 'addon', 'unit' => null, 'required' => false, 'description' => 'Promotions and seasonal rates.'],
            ['key' => 'wifi.vouchers', 'module' => 'wifi', 'permission' => 'hotspot.view', 'type' => 'boolean', 'policy' => 'addon', 'unit' => null, 'required' => false, 'description' => 'Wi-Fi voucher issuance.'],
            ['key' => 'wifi.tier_upsell', 'module' => 'wifi', 'permission' => 'hotspot.manage', 'type' => 'boolean', 'policy' => 'addon', 'unit' => null, 'required' => false, 'description' => 'Wi-Fi tier upsell.'],
            ['key' => 'locks.issue', 'module' => 'locks', 'permission' => 'door_lock.manage', 'type' => 'boolean', 'policy' => 'addon', 'unit' => null, 'required' => false, 'description' => 'Mobile and master key issuance.'],
            ['key' => 'locks.provider.assa_abloy', 'module' => 'locks', 'permission' => 'door_lock.manage', 'type' => 'boolean', 'policy' => 'addon', 'unit' => null, 'required' => false, 'description' => 'Assa Abloy lock provider.'],
            ['key' => 'locks.provider.salto', 'module' => 'locks', 'permission' => 'door_lock.manage', 'type' => 'boolean', 'policy' => 'addon', 'unit' => null, 'required' => false, 'description' => 'Salto lock provider.'],
            ['key' => 'locks.provider.duowin', 'module' => 'locks', 'permission' => 'door_lock.manage', 'type' => 'boolean', 'policy' => 'addon', 'unit' => null, 'required' => false, 'description' => 'Duowin lock provider.'],
            ['key' => 'locks.provider.dormakaba', 'module' => 'locks', 'permission' => 'door_lock.manage', 'type' => 'boolean', 'policy' => 'addon', 'unit' => null, 'required' => false, 'description' => 'Dormakaba lock provider.'],
            ['key' => 'locks.provider.ttlock', 'module' => 'locks', 'permission' => 'door_lock.manage', 'type' => 'boolean', 'policy' => 'addon', 'unit' => null, 'required' => false, 'description' => 'TTLock lock provider.'],
            ['key' => 'pos.sales', 'module' => 'pos', 'permission' => 'pos.manage', 'type' => 'boolean', 'policy' => 'addon', 'unit' => null, 'required' => false, 'description' => 'Point of sale room charges.'],
            ['key' => 'channels.sync', 'module' => 'channels', 'permission' => 'channels.manage', 'type' => 'boolean', 'policy' => 'addon', 'unit' => null, 'required' => false, 'description' => 'OTA channel rate sync.'],
            ['key' => 'channels.concierge', 'module' => 'channels', 'permission' => 'channels.manage', 'type' => 'boolean', 'policy' => 'addon', 'unit' => null, 'required' => false, 'description' => 'Concession concierge messaging.'],
            ['key' => 'api.public', 'module' => 'api', 'permission' => 'api.view', 'type' => 'boolean', 'policy' => 'addon', 'unit' => 'api_call', 'required' => false, 'description' => 'Public developer API access.'],
            ['key' => 'usage.sms', 'module' => 'billing', 'permission' => 'billing.view', 'type' => 'metered', 'policy' => 'metered', 'unit' => 'sms', 'required' => false, 'description' => 'Outbound SMS metered usage.'],
            ['key' => 'usage.whatsapp', 'module' => 'billing', 'permission' => 'billing.view', 'type' => 'metered', 'policy' => 'metered', 'unit' => 'whatsapp', 'required' => false, 'description' => 'WhatsApp messaging metered usage.'],
            ['key' => 'usage.einvoice.invoices', 'module' => 'billing', 'permission' => 'billing.view', 'type' => 'metered', 'policy' => 'metered', 'unit' => 'e_invoice', 'required' => false, 'description' => 'E-invoice submission metered usage.'],
            ['key' => 'limits.rooms.max', 'module' => 'billing', 'permission' => 'billing.view', 'type' => 'limit', 'policy' => 'addon', 'unit' => 'room', 'required' => false, 'description' => 'Maximum rooms per tenant.'],
            ['key' => 'limits.properties.max', 'module' => 'billing', 'permission' => 'billing.view', 'type' => 'limit', 'policy' => 'addon', 'unit' => 'property', 'required' => false, 'description' => 'Maximum properties per tenant.'],
            ['key' => 'limits.wifi.nas.max', 'module' => 'wifi', 'permission' => 'billing.view', 'type' => 'limit', 'policy' => 'addon', 'unit' => 'nas', 'required' => false, 'description' => 'Maximum registered NAS devices.'],
            ['key' => 'limits.api.keys.max', 'module' => 'api', 'permission' => 'billing.view', 'type' => 'limit', 'policy' => 'addon', 'unit' => 'api_key', 'required' => false, 'description' => 'Maximum active API keys.'],
            ['key' => 'limits.api.daily_calls', 'module' => 'api', 'permission' => 'billing.view', 'type' => 'limit', 'policy' => 'addon', 'unit' => 'api_call', 'required' => false, 'description' => 'Daily API call ceiling.'],
        ];
    }
}
