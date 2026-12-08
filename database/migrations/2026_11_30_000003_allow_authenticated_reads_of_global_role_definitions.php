<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        $table = DB::connection()->getQueryGrammar()->wrapTable('public.roles');

        // Global (platform-level) role definitions live at tenant_id IS NULL.
        // They are read-only reference data used to resolve effective roles, so
        // any authenticated actor may read them; enforcement of *who may hold*
        // each role happens through tenant/branch scoped assignments.
        DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
        DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
        DB::statement("DROP POLICY IF EXISTS hms_tenant_isolation ON {$table}");
        DB::statement("CREATE POLICY hms_tenant_isolation ON {$table} FOR ALL USING (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::bigint OR (tenant_id IS NULL AND current_setting('app.is_global_admin', true) = 'true')) WITH CHECK (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::bigint OR (tenant_id IS NULL AND current_setting('app.is_global_admin', true) = 'true'))");
        DB::statement("DROP POLICY IF EXISTS hms_global_role_definitions ON {$table}");
        DB::statement("CREATE POLICY hms_global_role_definitions ON {$table} FOR SELECT USING (tenant_id IS NULL)");
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            $table = DB::connection()->getQueryGrammar()->wrapTable('public.roles');

            DB::statement("DROP POLICY IF EXISTS hms_global_role_definitions ON {$table}");
            DB::statement("DROP POLICY IF EXISTS hms_tenant_isolation ON {$table}");
            DB::statement("ALTER TABLE {$table} NO FORCE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} DISABLE ROW LEVEL SECURITY");
        }
    }
};
