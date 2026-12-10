<?php

namespace Database\Seeders;

use App\Enums\RoleScope;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $this->createPermissions();

        $this->createRoles();
    }

    private function createPermissions(): void
    {
        $groups = [
            'branches' => ['view', 'manage'],
            'users' => ['view', 'create', 'update', 'delete'],
            'roles' => ['view', 'assign'],
            'reservations' => ['view', 'create', 'update', 'checkin', 'checkout', 'cancel', 'delete', 'waive_penalty', 'override_guarantee', 'move_room'],
            'rooms' => ['view', 'update_status', 'manage'],
            'guests' => ['view', 'create', 'update', 'manage', 'merge', 'manage_dnr', 'view_pii'],
            'reports' => ['view', 'export'],
            'settings' => ['view', 'update', 'manage'],
            'audit' => ['view', 'manage', 'run_night_audit', 'retry_night_audit', 'manage_anomaly_rules', 'confirm_anomaly'],
            'yield_rules' => ['view', 'manage', 'approve_ai_price'],
            'rate_overrides' => ['view', 'manage'],
            'door_lock' => ['view', 'manage', 'issue_mobile_key'],
            'telecom' => ['view', 'manage_rates'],
            'hotspot' => ['view', 'manage', 'issue', 'revoke', 'grant_free'],
            'tape_chart' => ['view'],
            'housekeeping' => ['view', 'manage', 'assign', 'inspect', 'manage_lost_found'],
            'maintenance' => ['view', 'manage', 'manage_assets', 'manage_sla'],
            'folios' => ['view', 'manage', 'split', 'transfer', 'manage_routing'],
            'analytics' => ['view', 'manage', 'export_warehouse'],
            'menu_items' => ['view', 'manage'],
            'rate_plans' => ['view', 'manage', 'approve_ai_price'],
            'outlets' => ['view', 'manage'],
            'inventory' => ['view', 'manage', 'manage_suppliers', 'manage_po_grn', 'view_costing'],
            'transfers' => ['view', 'manage'],
            'channels' => ['view', 'manage', 'manage_mapping', 'replay'],
            'billing' => ['view', 'manage'],
            'concierge' => ['view', 'reply', 'manage_kb'],
            'crs' => ['view', 'manage'],
            'city_ledger' => ['view', 'manage'],
            'laundry' => ['view', 'manage'],
            'pos' => ['view', 'manage', 'manage_floor', 'manage_pricing'],
            'kds' => ['view', 'manage'],
            'business_date' => ['view', 'close'],
            'idempotency' => ['view'],
            'journal' => ['view', 'export'],
            'system_health' => ['view', 'run_dr_drill'],
            'availability' => ['view', 'override_overbook', 'manage_overbook'],
            'offline' => ['review'],
            'tax' => ['view', 'manage'],
            'fiscal' => ['view', 'retry'],
            'forecast' => ['view'],
            'accounting' => ['view', 'manage_chart', 'close_period'],
            'payments' => ['charge', 'refund', 'manage_drivers'],
            'cashier' => ['open_shift', 'close_shift', 'approve_void'],
            'commissions' => ['view', 'manage', 'pay'],
            'groups' => ['view', 'manage', 'manage_beo'],
            'group_ledger' => ['view', 'manage'],
            'privacy' => ['view', 'fulfill', 'set_retention'],
            'statutory' => ['view', 'generate'],
            'crm' => ['view', 'manage', 'redeem'],
            'upsell' => ['view', 'manage', 'grant_free'],
            'rate_restrictions' => ['view', 'manage', 'override'],
            'rate_seasons' => ['view', 'manage'],
            'promo_codes' => ['view', 'manage'],
            'corporate_accounts' => ['view', 'manage'],
            'api' => ['view', 'manage_consumers'],
            'accounting_export' => ['view', 'manage', 'retry'],
            'support' => ['view', 'assist'],
            'platform' => [
                'access.view', 'access.manage',
                'dashboard.view',
                'health.view',
                'subscriptions.view', 'subscriptions.manage',
                'tenants.view', 'tenants.manage',
                'catalog.view', 'catalog.manage',
                'billing.view', 'billing.manage',
                'entitlements.view', 'entitlements.manage',
                'support.view', 'support.manage', 'support.impersonate',
                'onboarding.manage',
                'integrations.view', 'integrations.manage',
                'releases.view', 'releases.manage',
                'security.view', 'security.manage',
                'audit.view',
                'settings.view', 'settings.manage',
                'reports.view', 'reports.export',
            ],
        ];

        foreach ($groups as $group => $actions) {
            foreach ($actions as $action) {
                Permission::firstOrCreate([
                    'name' => "{$group}.{$action}",
                    'guard_name' => 'web',
                ]);
            }
        }
    }

    private function createPlatformRoles(): void
    {
        $platformHead = Role::updateOrCreate(
            ['name' => 'Platform Head', 'guard_name' => 'web'],
            ['scope_type' => RoleScope::Global->value, 'is_system' => true]
        );
        $platformHead->syncPermissions(
            Permission::where('name', 'like', 'platform.%')->pluck('name')->all()
        );

        $this->createPlatformPreset('Catalog Manager', [
            'platform.access.view',
            'platform.dashboard.view',
            'platform.catalog.view',
            'platform.catalog.manage',
            'platform.entitlements.view',
            'platform.billing.view',
        ]);

        $this->createPlatformPreset('Billing Admin', [
            'platform.access.view',
            'platform.dashboard.view',
            'platform.billing.view',
            'platform.billing.manage',
            'platform.entitlements.view',
            'platform.reports.view',
        ]);

        $this->createPlatformPreset('Support Lead', [
            'platform.access.view',
            'platform.dashboard.view',
            'platform.tenants.view',
            'platform.support.view',
            'platform.support.manage',
            'platform.support.impersonate',
            'platform.integrations.view',
        ]);

        $this->createPlatformPreset('Customer Support Agent', [
            'platform.access.view',
            'platform.dashboard.view',
            'platform.tenants.view',
            'platform.support.view',
            'platform.support.impersonate',
            'platform.integrations.view',
        ]);

        $this->createPlatformPreset('Onboarding / Success Manager', [
            'platform.access.view',
            'platform.dashboard.view',
            'platform.tenants.view',
            'platform.onboarding.manage',
            'platform.integrations.view',
        ]);

        $this->createPlatformPreset('Operations and SRE', [
            'platform.access.view',
            'platform.dashboard.view',
            'platform.health.view',
            'platform.integrations.view',
            'platform.integrations.manage',
            'platform.releases.view',
            'platform.releases.manage',
            'platform.tenants.view',
        ]);

        $this->createPlatformPreset('Security and Compliance Officer', [
            'platform.access.view',
            'platform.dashboard.view',
            'platform.audit.view',
            'platform.reports.view',
            'platform.security.view',
            'platform.security.manage',
        ]);
    }

    /**
     * @param  array<int, string>  $permissions
     */
    private function createPlatformPreset(string $roleName, array $permissions): void
    {
        $role = Role::updateOrCreate(
            ['name' => $roleName, 'guard_name' => 'web'],
            ['scope_type' => RoleScope::Global->value, 'is_system' => true]
        );
        $role->syncPermissions($permissions);
    }

    private function createRoles(): void
    {
        $globalAdmin = Role::updateOrCreate(
            ['name' => 'Global Admin', 'guard_name' => 'web'],
            ['scope_type' => RoleScope::Global->value, 'is_system' => true]
        );
        $globalAdmin->syncPermissions(Permission::all());

        $this->createPlatformRoles();

        $propertyOwner = Role::updateOrCreate(
            ['name' => 'Property Owner', 'guard_name' => 'web'],
            ['scope_type' => RoleScope::Tenant->value, 'is_system' => true]
        );
        $propertyOwner->syncPermissions([
            'branches.view',
            'users.view',
            'users.create',
            'users.update',
            'reservations.view',
            'reservations.create',
            'rooms.view',
            'rooms.manage',
            'guests.view',
            'tape_chart.view',
            'housekeeping.view',
            'maintenance.view',
            'folios.view',
            'group_ledger.view',
            'group_ledger.manage',
            'analytics.view',
            'analytics.manage',
            'analytics.export_warehouse',
            'forecast.view',
            'api.view',
            'accounting_export.view',
            'reports.view',
            'reports.export',
            'settings.view',
            'yield_rules.view',
            'yield_rules.manage',
            'yield_rules.approve_ai_price',
            'rate_overrides.view',
            'rate_overrides.manage',
            'door_lock.view',
            'door_lock.manage',
            'menu_items.view',
            'menu_items.manage',
            'rate_plans.view',
            'rate_plans.manage',
            'rate_plans.approve_ai_price',
            'outlets.view',
            'outlets.manage',
            'inventory.view',
            'inventory.manage',
            'inventory.view_costing',
            'transfers.view',
            'transfers.manage',
            'channels.view',
            'channels.manage',
            'channels.manage_mapping',
            'channels.replay',
            'concierge.view',
            'crs.view',
            'crs.manage',
            'city_ledger.view',
            'city_ledger.manage',
            'laundry.view',
            'laundry.manage',
            'pos.view',
            'pos.manage',
            'kds.view',
            'kds.manage',
            'business_date.view',
            'journal.view',
            'availability.view',
            'accounting.view',
            'commissions.view',
            'commissions.pay',
            'billing.view',
            'billing.manage',
        ]);

        $itSupport = Role::updateOrCreate(
            ['name' => 'IT Support', 'guard_name' => 'web'],
            ['scope_type' => RoleScope::Tenant->value, 'is_system' => true]
        );
        $itSupport->syncPermissions([
            'branches.view',
            'rooms.view',
            'rate_plans.view',
            'availability.view',
            'reservations.view',
            'api.view',
            'api.manage_consumers',
            'channels.view',
            'channels.manage',
            'channels.manage_mapping',
            'channels.replay',
            'settings.view',
            'settings.update',
            'system_health.view',
            'door_lock.view',
            'door_lock.manage',
            'hotspot.view',
            'hotspot.manage',
            'telecom.view',
        ]);

        $branchGm = Role::updateOrCreate(
            ['name' => 'Branch GM', 'guard_name' => 'web'],
            ['scope_type' => RoleScope::Branch->value, 'is_system' => true]
        );
        $branchGm->syncPermissions([
            'branches.view',
            'business_date.view',
            'business_date.close',
            'availability.view',
            'availability.override_overbook',
            'availability.manage_overbook',
            'commissions.view',
            'commissions.manage',
            'commissions.pay',
            'groups.view',
            'groups.manage',
            'groups.manage_beo',
            'tax.view',
            'tax.manage',
            'fiscal.view',
            'fiscal.retry',
            'accounting.view',
            'accounting_export.view',
            'accounting_export.retry',
            'cashier.open_shift',
            'cashier.close_shift',
            'cashier.approve_void',
            'rate_restrictions.view',
            'rate_restrictions.manage',
            'rate_restrictions.override',
            'rate_seasons.view',
            'rate_seasons.manage',
            'promo_codes.view',
            'promo_codes.manage',
            'corporate_accounts.view',
            'corporate_accounts.manage',
            'users.view',
            'users.create',
            'users.update',
            'reservations.view',
            'reservations.create',
            'reservations.update',
            'reservations.checkin',
            'reservations.checkout',
            'reservations.cancel',
            'reservations.waive_penalty',
            'reservations.override_guarantee',
            'reservations.move_room',
            'offline.review',
            'rooms.view',
            'rooms.update_status',
            'guests.view',
            'guests.create',
            'guests.update',
            'guests.merge',
            'guests.manage_dnr',
            'guests.view_pii',
            'tape_chart.view',
            'housekeeping.view',
            'housekeeping.manage',
            'housekeeping.assign',
            'housekeeping.inspect',
            'housekeeping.manage_lost_found',
            'maintenance.view',
            'maintenance.manage',
            'maintenance.manage_assets',
            'maintenance.manage_sla',
            'privacy.view',
            'privacy.fulfill',
            'statutory.view',
            'statutory.generate',
            'crm.view',
            'crm.manage',
            'crm.redeem',
            'upsell.view',
            'upsell.manage',
            'upsell.grant_free',
            'concierge.view',
            'concierge.reply',
            'concierge.manage_kb',
            'folios.view',
            'folios.manage',
            'folios.split',
            'folios.transfer',
            'door_lock.issue_mobile_key',
            'telecom.view',
            'hotspot.view',
            'hotspot.manage',
            'hotspot.issue',
            'hotspot.revoke',
            'payments.charge',
            'payments.refund',
            'group_ledger.view',
            'analytics.view',
            'analytics.manage',
            'forecast.view',
            'api.view',
            'reports.view',
            'reports.export',
            'settings.view',
            'audit.view',
            'audit.confirm_anomaly',
            'audit.run_night_audit',
            'audit.retry_night_audit',
            'yield_rules.view',
            'yield_rules.manage',
            'yield_rules.approve_ai_price',
            'rate_overrides.view',
            'rate_overrides.manage',
            'door_lock.view',
            'door_lock.manage',
            'door_lock.issue_mobile_key',
            'telecom.view',
            'telecom.manage_rates',
            'hotspot.grant_free',
            'menu_items.view',
            'menu_items.manage',
            'rate_plans.view',
            'rate_plans.manage',
            'rate_plans.approve_ai_price',
            'outlets.view',
            'outlets.manage',
            'inventory.view',
            'inventory.manage',
            'inventory.manage_suppliers',
            'inventory.manage_po_grn',
            'inventory.view_costing',
            'transfers.view',
            'transfers.manage',
            'laundry.view',
            'laundry.manage',
            'pos.view',
            'pos.manage',
            'pos.manage_floor',
            'pos.manage_pricing',
            'kds.view',
            'kds.manage',
            'idempotency.view',
            'journal.view',
            'system_health.view',
            'billing.view',
            'billing.manage',
        ]);

        $frontDesk = Role::updateOrCreate(
            ['name' => 'Front Desk', 'guard_name' => 'web'],
            ['scope_type' => RoleScope::Branch->value, 'is_system' => true]
        );
        $frontDesk->syncPermissions([
            'reservations.view',
            'reservations.create',
            'reservations.update',
            'reservations.checkin',
            'reservations.checkout',
            'reservations.move_room',
            'offline.review',
            'rooms.view',
            'rooms.update_status',
            'guests.view',
            'guests.create',
            'guests.update',
            'guests.view_pii',
            'tape_chart.view',
            'housekeeping.view',
            'housekeeping.assign',
            'maintenance.view',
            'folios.view',
            'folios.manage',
            'folios.split',
            'folios.transfer',
            'payments.charge',
            'menu_items.view',
            'inventory.view',
            'pos.view',
            'pos.manage',
            'laundry.view',
            'laundry.manage',
            'business_date.view',
            'availability.view',
            'forecast.view',
            'channels.replay',
            'concierge.view',
            'concierge.reply',
            'groups.view',
            'groups.manage',
            'statutory.view',
            'crm.view',
            'crm.manage',
            'crm.redeem',
            'upsell.view',
            'cashier.open_shift',
            'cashier.close_shift',
            'rate_restrictions.view',
            'rate_seasons.view',
            'promo_codes.view',
            'corporate_accounts.view',
            'hotspot.view',
            'hotspot.issue',
            'hotspot.revoke',
        ]);

        $housekeeper = Role::updateOrCreate(
            ['name' => 'Housekeeper', 'guard_name' => 'web'],
            ['scope_type' => RoleScope::Branch->value, 'is_system' => true]
        );
        $housekeeper->syncPermissions([
            'rooms.view',
            'rooms.update_status',
            'housekeeping.view',
            'housekeeping.manage',
            'maintenance.view',
            'maintenance.manage',
        ]);

        $kitchenStaff = Role::updateOrCreate(
            ['name' => 'Kitchen Staff', 'guard_name' => 'web'],
            ['scope_type' => RoleScope::Branch->value, 'is_system' => true]
        );
        $kitchenStaff->syncPermissions([
            'kds.view',
            'kds.manage',
            'menu_items.view',
            'inventory.view',
            'groups.view',
        ]);

        $laundryAttendant = Role::updateOrCreate(
            ['name' => 'Laundry Attendant', 'guard_name' => 'web'],
            ['scope_type' => RoleScope::Branch->value, 'is_system' => true]
        );
        $laundryAttendant->syncPermissions([
            'laundry.view',
            'laundry.manage',
            'rooms.view',
        ]);

        $cashier = Role::updateOrCreate(
            ['name' => 'Cashier', 'guard_name' => 'web'],
            ['scope_type' => RoleScope::Branch->value, 'is_system' => true]
        );
        $cashier->syncPermissions([
            'pos.view',
            'pos.manage',
            'folios.view',
            'folios.manage',
            'folios.split',
            'folios.transfer',
            'payments.charge',
            'payments.refund',
            'crm.view',
            'crm.redeem',
            'cashier.open_shift',
            'cashier.close_shift',
            'reports.view',
            'reports.export',
            'business_date.view',
            'hotspot.view',
        ]);

        $auditor = Role::updateOrCreate(
            ['name' => 'Auditor', 'guard_name' => 'web'],
            ['scope_type' => RoleScope::Branch->value, 'is_system' => true]
        );
        $auditor->syncPermissions([
            'audit.view',
            'audit.manage',
            'audit.manage_anomaly_rules',
            'audit.confirm_anomaly',
            'audit.run_night_audit',
            'audit.retry_night_audit',
            'reports.view',
            'reports.export',
            'analytics.view',
            'analytics.manage',
            'analytics.export_warehouse',
            'forecast.view',
            'api.view',
            'accounting_export.view',
            'accounting_export.manage',
            'accounting_export.retry',
            'settings.view',
            'settings.update',
            'settings.manage',
            'business_date.view',
            'idempotency.view',
            'journal.view',
            'journal.export',
            'system_health.view',
            'tax.view',
            'fiscal.view',
            'fiscal.retry',
            'accounting.view',
            'accounting.manage_chart',
            'accounting.close_period',
            'commissions.view',
            'inventory.view_costing',
            'privacy.view',
            'privacy.fulfill',
            'statutory.view',
            'statutory.generate',
            'cashier.approve_void',
        ]);

        $this->createTenantAndBranchTemplates();
    }

    private function createTenantAndBranchTemplates(): void
    {
        $tenantTemplates = [
            'Regional Manager' => [
                'branches.view', 'users.view', 'reservations.view', 'rooms.view',
                'guests.view', 'tape_chart.view', 'housekeeping.view', 'maintenance.view',
                'folios.view', 'analytics.view', 'reports.view', 'reports.export',
                'forecast.view', 'availability.view', 'business_date.view',
            ],
            'Central Reservation Agent' => [
                'branches.view', 'reservations.view', 'reservations.create', 'reservations.update',
                'reservations.cancel', 'reservations.move_room', 'guests.view', 'guests.create',
                'guests.update', 'groups.view', 'groups.manage', 'crs.view', 'crs.manage',
                'tape_chart.view', 'availability.view', 'rate_plans.view', 'corporate_accounts.view',
            ],
            'Revenue Manager' => [
                'branches.view', 'yield_rules.view', 'yield_rules.manage', 'yield_rules.approve_ai_price',
                'rate_plans.view', 'rate_plans.manage', 'rate_plans.approve_ai_price',
                'rate_overrides.view', 'rate_overrides.manage', 'rate_seasons.view', 'rate_seasons.manage',
                'rate_restrictions.view', 'rate_restrictions.manage', 'rate_restrictions.override',
                'promo_codes.view', 'promo_codes.manage', 'channels.view', 'channels.manage',
                'channels.manage_mapping', 'analytics.view', 'forecast.view', 'availability.view',
                'availability.manage_overbook', 'reports.view',
            ],
            'Corporate Accountant' => [
                'branches.view', 'accounting.view', 'accounting.manage_chart', 'accounting.close_period',
                'accounting_export.view', 'accounting_export.manage', 'accounting_export.retry',
                'journal.view', 'journal.export', 'tax.view', 'tax.manage', 'fiscal.view', 'fiscal.retry',
                'statutory.view', 'statutory.generate', 'city_ledger.view', 'city_ledger.manage',
                'group_ledger.view', 'group_ledger.manage', 'commissions.view', 'commissions.manage',
                'commissions.pay', 'folios.view', 'reports.view', 'reports.export',
            ],
            'Tenant Support Agent' => [
                'support.view', 'support.assist', 'branches.view', 'users.view',
                'audit.view', 'reservations.view', 'rooms.view', 'folios.view',
                'housekeeping.view', 'maintenance.view', 'idempotency.view', 'offline.review',
                'reports.view',
            ],
        ];

        foreach ($tenantTemplates as $name => $permissions) {
            $role = Role::updateOrCreate(
                ['name' => $name, 'guard_name' => 'web'],
                ['scope_type' => RoleScope::Tenant->value, 'is_system' => true]
            );
            $role->syncPermissions($permissions);
        }

        $branchTemplates = [
            'Night Auditor' => [
                'business_date.view', 'business_date.close', 'audit.view',
                'audit.run_night_audit', 'audit.retry_night_audit', 'folios.view',
                'cashier.open_shift', 'cashier.close_shift', 'reservations.view',
                'reservations.checkin', 'rooms.view', 'reports.view', 'journal.view',
            ],
            'Housekeeping Supervisor' => [
                'housekeeping.view', 'housekeeping.manage', 'housekeeping.assign',
                'housekeeping.inspect', 'housekeeping.manage_lost_found',
                'rooms.view', 'rooms.update_status', 'maintenance.view', 'laundry.view',
            ],
            'Maintenance Engineer' => [
                'maintenance.view', 'maintenance.manage', 'maintenance.manage_assets',
                'maintenance.manage_sla', 'rooms.view', 'rooms.update_status',
            ],
            'POS Staff' => [
                'pos.view', 'pos.manage', 'menu_items.view', 'folios.view',
                'folios.manage', 'kds.view', 'payments.charge',
            ],
        ];

        foreach ($branchTemplates as $name => $permissions) {
            $role = Role::updateOrCreate(
                ['name' => $name, 'guard_name' => 'web'],
                ['scope_type' => RoleScope::Branch->value, 'is_system' => true]
            );
            $role->syncPermissions($permissions);
        }
    }
}
