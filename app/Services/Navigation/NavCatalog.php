<?php

namespace App\Services\Navigation;

use InvalidArgumentException;

/**
 * Every destination the sidebar can show, defined once. Role workspaces
 * reference these entries by key; the module grouping is the fallback
 * menu for roles without a curated workspace.
 */
class NavCatalog
{
    /** @var array<string, NavItem>|null */
    private ?array $items = null;

    public function get(string $key): NavItem
    {
        return $this->all()[$key] ?? throw new InvalidArgumentException("Unknown navigation item [{$key}].");
    }

    /**
     * @return array<string, NavItem>
     */
    public function all(): array
    {
        return $this->items ??= collect($this->definitions())
            ->keyBy(fn (NavItem $item): string => $item->key)
            ->all();
    }

    /**
     * Module grouping used when a user's roles have no curated workspace.
     *
     * @return array<int, array{title: string, icon: string, items: array<int, string>}>
     */
    public function modules(): array
    {
        return [
            ['title' => 'Operations', 'icon' => 'BedDouble', 'items' => ['tape_chart', 'reservations', 'relocations', 'rooms', 'room_types', 'housekeeping', 'hk_schedule', 'maintenance', 'asset_health', 'overbooking', 'tablets']],
            ['title' => 'Finance', 'icon' => 'ReceiptText', 'items' => ['folios', 'tax_compliance', 'city_ledger', 'audit_flags', 'anomalies', 'accounting']],
            ['title' => 'Analytics', 'icon' => 'BarChart3', 'items' => ['analytics', 'reports', 'warehouse', 'ask']],
            ['title' => 'Revenue', 'icon' => 'DollarSign', 'items' => ['yield_rules', 'rate_overrides', 'forecast']],
            ['title' => 'Food & Beverage', 'icon' => 'UtensilsCrossed', 'items' => ['menu_items', 'outlets', 'kds', 'pos', 'inventory', 'transfers']],
            ['title' => 'Services', 'icon' => 'WashingMachine', 'items' => ['laundry', 'channels', 'crs', 'connectivity']],
            ['title' => 'Guests', 'icon' => 'Users', 'items' => ['dnr', 'guest_merges']],
            ['title' => 'Concierge', 'icon' => 'MessagesSquare', 'items' => ['concierge_inbox', 'concierge_report', 'concierge_kb']],
            ['title' => 'Administration', 'icon' => 'Building2', 'items' => ['new_branch', 'users', 'roles', 'billing', 'import_rooms', 'import_guests', 'import_reservations', 'platform_access_log', 'payment_guard', 'edge_agents', 'door_lock', 'payment_connections', 'whatsapp', 'subscriptions', 'developers', 'api_docs', 'database']],
        ];
    }

    /**
     * @return array<int, NavItem>
     */
    private function definitions(): array
    {
        return [
            new NavItem('dashboard', 'Dashboard', '/dashboard', 'LayoutGrid'),
            new NavItem('front_desk', 'Front Desk', '/front-desk', 'LayoutGrid', 'rooms.view'),

            new NavItem('tape_chart', 'Tape Chart', '/tape-chart', 'CalendarRange', 'tape_chart.view'),
            new NavItem('reservations', 'Reservations', '/reservations', 'CalendarDays', 'reservations.view'),
            new NavItem('relocations', 'Relocations', '/relocations', 'CalendarDays', 'reservations.update'),
            new NavItem('rooms', 'Rooms', '/rooms', 'BedDouble', 'rooms.view'),
            new NavItem('room_types', 'Room Types', '/room-types', 'Layers', 'rooms.view'),
            new NavItem('housekeeping', 'Housekeeping', '/housekeeping', 'Sparkles', 'housekeeping.view'),
            new NavItem('hk_schedule', 'HK Schedule', '/housekeeping/schedule', 'CalendarDays', 'housekeeping.assign', requiresBranch: true),
            new NavItem('maintenance', 'Maintenance', '/maintenance', 'Wrench', 'maintenance.view'),
            new NavItem('asset_health', 'Asset Health', '/maintenance/health', 'Activity', 'maintenance.manage_assets', requiresBranch: true),
            new NavItem('overbooking', 'Overbooking', '/overbooking-allowances', 'ShieldAlert', 'availability.manage_overbook', requiresBranch: true),
            new NavItem('tablets', 'Tablets', '/tablets', 'Tablet', 'rooms.manage', requiresBranch: true),

            new NavItem('folios', 'Folios', '/folios', 'ReceiptText', 'folios.view'),
            new NavItem('tax_compliance', 'Tax Compliance', '/tax/compliance', 'ReceiptText', 'tax.view', requiresBranch: true),
            new NavItem('city_ledger', 'City Ledger', '/city-ledger', 'Banknote', 'city_ledger.view'),
            new NavItem('audit_flags', 'Audit Flags', '/audit/flags', 'ShieldAlert', 'audit.view'),
            new NavItem('platform_access_log', 'Platform Access Log', '/audit/platform-access', 'ShieldCheck', 'audit.view'),
            new NavItem('anomalies', 'Anomalies', '/anomalies', 'TriangleAlert', 'audit.view', requiresBranch: true),
            new NavItem('accounting', 'Accounting', '/accounting', 'Calculator', 'accounting_export.view', requiresBranch: true),

            new NavItem('analytics', 'Analytics', '/analytics', 'BarChart3', 'analytics.view'),
            new NavItem('portfolio', 'Portfolio Analytics', '/analytics/portfolio', 'Building2', 'analytics.view'),
            new NavItem('reports', 'Reports', '/reports', 'FileText', 'reports.view'),
            new NavItem('warehouse', 'Warehouse', '/analytics/warehouse', 'Database', 'platform.access.view', platformOnly: true),
            new NavItem('ask', 'Ask', '/reports/ask', 'MessagesSquare', 'analytics.view', requiresBranch: true),

            new NavItem('yield_rules', 'Yield Rules', '/yield-rules', 'DollarSign', 'yield_rules.view'),
            new NavItem('rate_overrides', 'Rate Overrides', '/rate-overrides', 'Settings', 'rate_overrides.view'),
            new NavItem('forecast', 'Forecast', '/forecast', 'TrendingUp', 'forecast.view', requiresBranch: true),

            new NavItem('menu_items', 'Menu Items', '/menu-items', 'UtensilsCrossed', 'menu_items.view'),
            new NavItem('outlets', 'Outlets', '/outlets', 'MapPin', 'outlets.view'),
            new NavItem('kds', 'KDS', '/kds', 'CookingPot', 'kds.view'),
            new NavItem('pos', 'POS', '/pos', 'Monitor', 'pos.view', 'pos.sales'),
            new NavItem('inventory', 'Inventory', '/inventory', 'Package', 'inventory.view'),
            new NavItem('transfers', 'Transfers', '/transfers', 'ArrowLeftRight', 'transfers.view'),

            new NavItem('laundry', 'Laundry', '/laundry', 'WashingMachine', 'laundry.view'),
            new NavItem('channels', 'Channels', '/channels', 'Globe', 'channels.view', 'channels.sync'),
            new NavItem('crs', 'CRS', '/crs', 'Map', 'crs.view'),
            new NavItem('connectivity', 'Connectivity', '/connectivity', 'Wifi', 'telecom.view', requiresBranch: true),

            new NavItem('dnr', 'Do Not Rent', '/dnr', 'TriangleAlert', 'guests.manage_dnr', requiresBranch: true),
            new NavItem('guest_merges', 'Merge Duplicates', '/guests/merges', 'Users', 'guests.merge', requiresBranch: true),

            new NavItem('concierge_inbox', 'WhatsApp Inbox', '/concierge', 'MessagesSquare', 'concierge.view', requiresBranch: true),
            new NavItem('concierge_report', 'ROI Report', '/concierge/report', 'BarChart3', 'analytics.view', requiresBranch: true),
            new NavItem('concierge_kb', 'KB Entries', '/concierge?tab=kb', 'FileText', 'concierge.manage_kb', requiresBranch: true),

            new NavItem('new_branch', 'New Branch', '/admin/branches/create', 'Plus', 'branches.manage'),
            new NavItem('users', 'Users', '/admin/users', 'Users', 'users.view'),
            new NavItem('roles', 'Roles & Permissions', '/admin/roles', 'Shield', 'roles.view'),
            new NavItem('billing', 'Billing & Add-ons', '/billing', 'ReceiptText', 'billing.view'),
            new NavItem('import_rooms', 'Import Rooms', '/admin/import/rooms', 'FileSpreadsheet', 'branches.manage'),
            new NavItem('import_guests', 'Import Guests', '/admin/import/guests', 'FileSpreadsheet', 'branches.manage'),
            new NavItem('import_reservations', 'Import Reservations', '/admin/import/reservations', 'FileSpreadsheet', 'branches.manage'),
            new NavItem('payment_guard', 'Payment Guard', '/settings/payment-guard', 'ShieldAlert', 'settings.manage'),
            new NavItem('edge_agents', 'Edge Agents', '/settings/edge-agents', 'Server', 'branches.manage'),
            new NavItem('door_lock', 'Door Lock Gateway', '/settings/door-lock', 'KeyRound', 'door_lock.manage'),
            new NavItem('payment_connections', 'Payment Connections', '/settings/payment-connections', 'CreditCard', 'branches.manage'),
            new NavItem('whatsapp', 'WhatsApp Cloud API', '/settings/whatsapp', 'MessagesSquare', 'branches.manage'),
            new NavItem('platform_dashboard', 'Platform Dashboard', '/platform', 'LayoutGrid', 'platform.access.view', platformOnly: true),
            new NavItem('platform_health', 'Platform Health', '/platform/health', 'Activity', 'platform.access.view', platformOnly: true),
            new NavItem('subscriptions', 'Subscriptions & Plans', '/platform/subscriptions', 'ReceiptText', 'platform.access.view', platformOnly: true),
            new NavItem('platform_tenants', 'Tenants', '/platform/tenants', 'Building2', 'platform.tenants.view', platformOnly: true),
            new NavItem('platform_onboarding', 'Onboarding', '/platform/onboarding/applications', 'ClipboardCheck', 'platform.billing.manage', platformOnly: true),
            new NavItem('platform_catalog', 'Catalog & Pricing', '/platform/catalog', 'Layers', 'platform.catalog.view', platformOnly: true),
            new NavItem('platform_reports', 'Platform Reports', '/platform/reports', 'BarChart3', 'platform.reports.view', platformOnly: true),
            new NavItem('platform_integrations', 'Integrations', '/platform/integrations', 'Server', 'platform.integrations.view', platformOnly: true),
            new NavItem('platform_security', 'Platform Security', '/platform/security/audit', 'ShieldCheck', 'platform.security.view', platformOnly: true),
            new NavItem('developers', 'Developers', '/developers', 'Terminal', 'api.view'),
            new NavItem('api_docs', 'API Docs', '/developer/docs', 'BookOpen', 'api.view'),
            new NavItem('database', 'Database', '/admin/database', 'Activity', 'system_health.view'),
        ];
    }
}
