<?php

namespace App\Services\Navigation;

/**
 * The curated, task-focused menu for each seeded role. Every item listed
 * here is still filtered by its permission, so a workspace can never show
 * a page the role cannot open. Roles missing from this map (custom roles
 * created in the admin UI) fall back to the permission-filtered catalog.
 */
class RoleWorkspaces
{
    /**
     * Highest priority first: decides the home page and section order for
     * users holding several roles.
     *
     * @var array<int, string>
     */
    public const PRIORITY = [
        'Global Admin',
        'Property Owner',
        'Regional Manager',
        'Revenue Manager',
        'Corporate Accountant',
        'Central Reservation Agent',
        'Tenant Support Agent',
        'IT Support',
        'Branch GM',
        'Auditor',
        'Night Auditor',
        'Front Desk',
        'Housekeeping Supervisor',
        'Cashier',
        'POS Staff',
        'Housekeeper',
        'Maintenance Engineer',
        'Kitchen Staff',
        'Laundry Attendant',
    ];

    /**
     * @return array{home: string, sections: array<int, array{title: string, icon: string, items: array<int, string>}>}|null
     */
    public function for(string $role): ?array
    {
        return $this->workspaces()[$role] ?? null;
    }

    /**
     * Sections shown to platform owners in the platform console.
     *
     * @return array{home: string, sections: array<int, array{title: string, icon: string, items: array<int, string>}>}
     */
    public function platformConsole(): array
    {
        return [
            'home' => 'subscriptions',
            'sections' => [
                ['title' => 'Platform', 'icon' => 'Globe', 'items' => ['platform_dashboard', 'subscriptions', 'platform_onboarding', 'platform_security', 'platform_tenants', 'platform_catalog', 'platform_reports', 'platform_integrations', 'warehouse']],
                ['title' => 'Access', 'icon' => 'Shield', 'items' => ['users', 'roles']],
                ['title' => 'System', 'icon' => 'Server', 'items' => ['database']],
            ],
        ];
    }

    /**
     * @return array<string, array{home: string, sections: array<int, array{title: string, icon: string, items: array<int, string>}>}>
     */
    private function workspaces(): array
    {
        $branchManagement = $this->branchManagementSections();

        return [
            'Global Admin' => [
                'home' => 'dashboard',
                'sections' => [
                    ...$branchManagement,
                    ['title' => 'Integrations', 'icon' => 'Server', 'items' => ['payment_guard', 'payment_connections', 'door_lock', 'edge_agents', 'whatsapp', 'channels', 'crs']],
                    ['title' => 'Administration', 'icon' => 'Building2', 'items' => ['users', 'roles', 'billing', 'new_branch', 'import_rooms', 'import_guests', 'import_reservations', 'platform_access_log']],
                ],
            ],
            'Property Owner' => [
                'home' => 'dashboard',
                'sections' => [
                    ['title' => 'Portfolio', 'icon' => 'Building2', 'items' => ['portfolio', 'analytics', 'reports', 'forecast']],
                    ['title' => 'Revenue', 'icon' => 'DollarSign', 'items' => ['yield_rules', 'rate_overrides']],
                    ['title' => 'Distribution', 'icon' => 'Globe', 'items' => ['channels', 'crs']],
                    ['title' => 'Finance', 'icon' => 'ReceiptText', 'items' => ['folios', 'city_ledger', 'accounting', 'billing', 'platform_access_log']],
                    ['title' => 'Operations', 'icon' => 'BedDouble', 'items' => ['tape_chart', 'reservations', 'rooms', 'room_types']],
                    ['title' => 'Team', 'icon' => 'Users', 'items' => ['users']],
                ],
            ],
            'Regional Manager' => [
                'home' => 'portfolio',
                'sections' => [
                    ['title' => 'Portfolio', 'icon' => 'Building2', 'items' => ['portfolio', 'analytics', 'reports', 'forecast']],
                    ['title' => 'Operations', 'icon' => 'BedDouble', 'items' => ['tape_chart', 'reservations', 'rooms', 'room_types', 'housekeeping', 'maintenance']],
                    ['title' => 'Finance', 'icon' => 'ReceiptText', 'items' => ['folios']],
                    ['title' => 'Team', 'icon' => 'Users', 'items' => ['users']],
                ],
            ],
            'Revenue Manager' => [
                'home' => 'yield_rules',
                'sections' => [
                    ['title' => 'Revenue', 'icon' => 'DollarSign', 'items' => ['yield_rules', 'rate_overrides', 'overbooking', 'forecast']],
                    ['title' => 'Distribution', 'icon' => 'Globe', 'items' => ['channels']],
                    ['title' => 'Insights', 'icon' => 'BarChart3', 'items' => ['analytics', 'reports']],
                ],
            ],
            'Corporate Accountant' => [
                'home' => 'accounting',
                'sections' => [
                    ['title' => 'Finance', 'icon' => 'ReceiptText', 'items' => ['accounting', 'city_ledger', 'tax_compliance', 'folios']],
                    ['title' => 'Insights', 'icon' => 'FileText', 'items' => ['reports']],
                ],
            ],
            'Central Reservation Agent' => [
                'home' => 'crs',
                'sections' => [
                    ['title' => 'Reservations', 'icon' => 'CalendarRange', 'items' => ['crs', 'tape_chart', 'reservations']],
                ],
            ],
            'Tenant Support Agent' => [
                'home' => 'dashboard',
                'sections' => [
                    ['title' => 'Operations', 'icon' => 'BedDouble', 'items' => ['reservations', 'rooms', 'folios', 'housekeeping', 'maintenance']],
                    ['title' => 'Audit', 'icon' => 'ShieldAlert', 'items' => ['audit_flags', 'reports']],
                    ['title' => 'Team', 'icon' => 'Users', 'items' => ['users']],
                ],
            ],
            'IT Support' => [
                'home' => 'developers',
                'sections' => [
                    ['title' => 'Integrations', 'icon' => 'Server', 'items' => ['developers', 'api_docs', 'channels', 'door_lock', 'connectivity']],
                    ['title' => 'System', 'icon' => 'Activity', 'items' => ['database']],
                ],
            ],
            'Branch GM' => [
                'home' => 'dashboard',
                'sections' => $branchManagement,
            ],
            'Auditor' => [
                'home' => 'audit_flags',
                'sections' => [
                    ['title' => 'Audit', 'icon' => 'ShieldAlert', 'items' => ['audit_flags', 'anomalies', 'platform_access_log']],
                    ['title' => 'Finance', 'icon' => 'ReceiptText', 'items' => ['accounting', 'tax_compliance']],
                    ['title' => 'Insights', 'icon' => 'BarChart3', 'items' => ['reports', 'analytics', 'forecast']],
                ],
            ],
            'Night Auditor' => [
                'home' => 'audit_flags',
                'sections' => [
                    ['title' => 'Audit', 'icon' => 'ShieldAlert', 'items' => ['audit_flags']],
                    ['title' => 'Operations', 'icon' => 'BedDouble', 'items' => ['reservations', 'rooms', 'folios']],
                    ['title' => 'Insights', 'icon' => 'FileText', 'items' => ['reports']],
                ],
            ],
            'Front Desk' => [
                'home' => 'front_desk',
                'sections' => [
                    ['title' => 'Front Office', 'icon' => 'CalendarRange', 'items' => ['tape_chart', 'reservations', 'relocations']],
                    ['title' => 'Rooms', 'icon' => 'BedDouble', 'items' => ['rooms', 'housekeeping', 'maintenance']],
                    ['title' => 'Guests', 'icon' => 'MessagesSquare', 'items' => ['concierge_inbox']],
                    ['title' => 'Billing', 'icon' => 'ReceiptText', 'items' => ['folios', 'laundry']],
                ],
            ],
            'Housekeeping Supervisor' => [
                'home' => 'housekeeping',
                'sections' => [
                    ['title' => 'Housekeeping', 'icon' => 'Sparkles', 'items' => ['housekeeping', 'hk_schedule', 'rooms']],
                    ['title' => 'Upkeep', 'icon' => 'Wrench', 'items' => ['maintenance', 'laundry']],
                ],
            ],
            'Cashier' => [
                'home' => 'pos',
                'sections' => [
                    ['title' => 'Point of Sale', 'icon' => 'Monitor', 'items' => ['pos']],
                    ['title' => 'Billing', 'icon' => 'ReceiptText', 'items' => ['folios']],
                    ['title' => 'Reports', 'icon' => 'FileText', 'items' => ['reports']],
                ],
            ],
            'POS Staff' => [
                'home' => 'pos',
                'sections' => [
                    ['title' => 'Point of Sale', 'icon' => 'Monitor', 'items' => ['pos', 'menu_items', 'kds']],
                    ['title' => 'Billing', 'icon' => 'ReceiptText', 'items' => ['folios']],
                ],
            ],
            'Housekeeper' => [
                'home' => 'housekeeping',
                'sections' => [
                    ['title' => 'My Work', 'icon' => 'Sparkles', 'items' => ['housekeeping', 'rooms']],
                    ['title' => 'Issues', 'icon' => 'Wrench', 'items' => ['maintenance']],
                ],
            ],
            'Maintenance Engineer' => [
                'home' => 'maintenance',
                'sections' => [
                    ['title' => 'Maintenance', 'icon' => 'Wrench', 'items' => ['maintenance', 'asset_health', 'rooms']],
                ],
            ],
            'Kitchen Staff' => [
                'home' => 'kds',
                'sections' => [
                    ['title' => 'Kitchen', 'icon' => 'CookingPot', 'items' => ['kds', 'menu_items', 'inventory']],
                ],
            ],
            'Laundry Attendant' => [
                'home' => 'laundry',
                'sections' => [
                    ['title' => 'Laundry', 'icon' => 'WashingMachine', 'items' => ['laundry', 'rooms']],
                ],
            ],
        ];
    }

    /**
     * @return array<int, array{title: string, icon: string, items: array<int, string>}>
     */
    private function branchManagementSections(): array
    {
        return [
            ['title' => 'Front Office', 'icon' => 'CalendarRange', 'items' => ['tape_chart', 'reservations', 'relocations', 'overbooking']],
            ['title' => 'Rooms & Upkeep', 'icon' => 'BedDouble', 'items' => ['rooms', 'room_types', 'housekeeping', 'hk_schedule', 'maintenance', 'asset_health', 'tablets']],
            ['title' => 'Guests', 'icon' => 'MessagesSquare', 'items' => ['concierge_inbox', 'concierge_kb', 'concierge_report', 'dnr', 'guest_merges']],
            ['title' => 'Food & Beverage', 'icon' => 'UtensilsCrossed', 'items' => ['outlets', 'menu_items', 'pos', 'kds', 'inventory', 'transfers']],
            ['title' => 'Revenue', 'icon' => 'DollarSign', 'items' => ['yield_rules', 'rate_overrides', 'forecast']],
            ['title' => 'Finance', 'icon' => 'ReceiptText', 'items' => ['folios', 'tax_compliance', 'audit_flags', 'anomalies', 'platform_access_log', 'accounting']],
            ['title' => 'Insights', 'icon' => 'BarChart3', 'items' => ['analytics', 'reports', 'ask']],
            ['title' => 'Team', 'icon' => 'Users', 'items' => ['users', 'billing']],
        ];
    }
}
