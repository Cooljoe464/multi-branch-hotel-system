<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tenant isolation for platform payment attempts and bank-transfer claims.
 * Both tables are tenant-owned (tenant_id + branch_id) and must ship with the
 * same forced row-level security as billing_invoices: visible to the owning
 * tenant, or to a global-admin context (platform webhooks and the platform
 * billing console run with app.is_global_admin = 'true').
 */
return new class extends Migration
{
    /**
     * @return list<string>
     */
    private function tables(): array
    {
        return ['billing_payment_intents', 'billing_payment_claims'];
    }

    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        foreach ($this->tables() as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            $table = DB::connection()->getQueryGrammar()->wrapTable('public.'.$tableName);
            $tenant = "NULLIF(current_setting('app.tenant_id', true), '')::bigint";
            $globalAdmin = "current_setting('app.is_global_admin', true) = 'true'";
            $expression = "tenant_id = {$tenant} OR {$globalAdmin}";

            DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
            DB::statement("DROP POLICY IF EXISTS hms_tenant_isolation ON {$table}");
            DB::statement("CREATE POLICY hms_tenant_isolation ON {$table} FOR ALL USING ({$expression}) WITH CHECK ({$expression})");
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        foreach ($this->tables() as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            $table = DB::connection()->getQueryGrammar()->wrapTable('public.'.$tableName);

            DB::statement("DROP POLICY IF EXISTS hms_tenant_isolation ON {$table}");
            DB::statement("ALTER TABLE {$table} NO FORCE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} DISABLE ROW LEVEL SECURITY");
        }
    }
};
