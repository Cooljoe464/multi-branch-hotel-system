<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            throw new RuntimeException('Tenant row-level security requires PostgreSQL.');
        }

        foreach ($this->tenantScopedTables() as $tableName) {
            $this->enableRls($tableName);
        }
    }

    public function down(): void
    {
        foreach (array_reverse($this->tenantScopedTables()) as $tableName) {
            $this->disableRls($tableName);
        }
    }

    /**
     * Tenant-scoped tables introduced after the base tenant RLS migration
     * that still need the shared forced tenant isolation policy.
     *
     * @return list<string>
     */
    private function tenantScopedTables(): array
    {
        $tableNames = config('permission.table_names');
        $rolesTable = is_array($tableNames) ? ($tableNames['roles'] ?? 'roles') : 'roles';

        $candidateTables = array_values(array_filter([
            $rolesTable,
            'tenant_platform_assignments',
            'user_role_assignments',
        ], fn (string $tableName): bool => Schema::hasTable($tableName)));

        return $candidateTables;
    }

    private function enableRls(string $tableName): void
    {
        $table = $this->wrappedTable($tableName);
        $tenant = "NULLIF(current_setting('app.tenant_id', true), '')::bigint";
        $globalAdmin = "current_setting('app.is_global_admin', true) = 'true'";
        $expression = "tenant_id = {$tenant} OR (tenant_id IS NULL AND {$globalAdmin})";

        DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
        DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
        DB::statement("DROP POLICY IF EXISTS hms_tenant_isolation ON {$table}");
        DB::statement("CREATE POLICY hms_tenant_isolation ON {$table} FOR ALL USING ({$expression}) WITH CHECK ({$expression})");
    }

    private function disableRls(string $tableName): void
    {
        $table = $this->wrappedTable($tableName);

        DB::statement("DROP POLICY IF EXISTS hms_tenant_isolation ON {$table}");
        DB::statement("ALTER TABLE {$table} NO FORCE ROW LEVEL SECURITY");
        DB::statement("ALTER TABLE {$table} DISABLE ROW LEVEL SECURITY");
    }

    private function wrappedTable(string $tableName): string
    {
        return DB::connection()->getQueryGrammar()->wrapTable('public.'.$tableName);
    }
};
