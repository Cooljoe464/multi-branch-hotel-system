<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            throw new RuntimeException('Tenant row-level security requires PostgreSQL.');
        }

        foreach ($this->platformTables() as $tableName) {
            $this->enableRls($tableName);
        }
    }

    public function down(): void
    {
        foreach (array_reverse($this->platformTables()) as $tableName) {
            $table = $this->wrappedTable($tableName);

            DB::statement("DROP POLICY IF EXISTS hms_tenant_isolation ON {$table}");
            DB::statement("ALTER TABLE {$table} NO FORCE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} DISABLE ROW LEVEL SECURITY");
        }
    }

    /**
     * Platform control-plane tables that carry tenant context and therefore
     * need the same forced tenant isolation as the property data tables.
     *
     * @return list<string>
     */
    private function platformTables(): array
    {
        $tenantOwnedTables = DB::table('information_schema.columns')
            ->join('information_schema.tables', function (JoinClause $join): void {
                $join->on('information_schema.tables.table_schema', '=', 'information_schema.columns.table_schema')
                    ->on('information_schema.tables.table_name', '=', 'information_schema.columns.table_name');
            })
            ->where('information_schema.columns.table_schema', 'public')
            ->where('information_schema.tables.table_type', 'BASE TABLE')
            ->where('information_schema.columns.column_name', 'tenant_id')
            ->orderBy('information_schema.columns.table_name')
            ->distinct()
            ->pluck('information_schema.columns.table_name')
            ->all();

        $tables = [];

        foreach ($tenantOwnedTables as $tenantOwnedTable) {
            if (is_string($tenantOwnedTable)) {
                $tables[] = $tenantOwnedTable;
            }
        }

        return array_values(array_filter([
            ...$tables,
            'approval_requests',
            'credits',
            'platform_audit_events',
        ], fn (string $tableName): bool => Schema::hasTable($tableName)));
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

    private function wrappedTable(string $tableName): string
    {
        return DB::connection()->getQueryGrammar()->wrapTable('public.'.$tableName);
    }
};
