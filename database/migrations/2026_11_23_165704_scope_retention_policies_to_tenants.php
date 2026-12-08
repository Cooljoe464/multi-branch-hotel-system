<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Retention policies were one global row per data class, writable by any
 * tenant's privacy admin and applied to every tenant's data. Rows without a
 * tenant are now platform defaults only, restored to the configured values
 * (any tenant may have rewritten them); tenants keep their own overrides.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            throw new RuntimeException('Tenant row-level security requires PostgreSQL.');
        }

        Schema::table('retention_policies', function (Blueprint $table): void {
            $table->foreignId('tenant_id')->nullable()->after('id')->constrained()->restrictOnDelete();
            $table->dropUnique(['data_class']);
            $table->unique(['tenant_id', 'data_class']);
        });

        DB::statement('CREATE UNIQUE INDEX retention_policies_platform_default_unique ON retention_policies (data_class) WHERE tenant_id IS NULL');

        $this->restorePlatformDefaults();

        $tenant = "NULLIF(current_setting('app.tenant_id', true), '')::bigint";
        $globalAdmin = "current_setting('app.is_global_admin', true) = 'true'";

        DB::statement('ALTER TABLE retention_policies ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE retention_policies FORCE ROW LEVEL SECURITY');
        DB::statement('DROP POLICY IF EXISTS hms_tenant_isolation ON retention_policies');
        // Every tenant reads the platform defaults it inherits; only platform
        // owners write them.
        DB::statement("CREATE POLICY hms_tenant_isolation ON retention_policies FOR ALL USING (tenant_id = {$tenant} OR tenant_id IS NULL OR {$globalAdmin}) WITH CHECK (tenant_id = {$tenant} OR (tenant_id IS NULL AND {$globalAdmin}))");
    }

    /**
     * Rolling back drops every tenant override: the old schema holds one
     * global row per data class.
     */
    public function down(): void
    {
        DB::statement('DROP POLICY IF EXISTS hms_tenant_isolation ON retention_policies');
        DB::statement('ALTER TABLE retention_policies NO FORCE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE retention_policies DISABLE ROW LEVEL SECURITY');
        DB::statement('DROP INDEX IF EXISTS retention_policies_platform_default_unique');

        DB::table('retention_policies')->whereNotNull('tenant_id')->delete();

        Schema::table('retention_policies', function (Blueprint $table): void {
            $table->dropUnique(['tenant_id', 'data_class']);
            $table->dropConstrainedForeignId('tenant_id');
            $table->unique('data_class');
        });
    }

    private function restorePlatformDefaults(): void
    {
        $defaults = config('gdpr.retention_defaults', []);
        $defaults = is_array($defaults) ? array_filter($defaults, 'is_int') : [];

        DB::table('retention_policies')
            ->whereNull('tenant_id')
            ->whereNotIn('data_class', array_keys($defaults))
            ->delete();

        $now = now();

        foreach ($defaults as $dataClass => $days) {
            DB::table('retention_policies')->updateOrInsert(
                ['tenant_id' => null, 'data_class' => $dataClass],
                [
                    'retain_days' => $days,
                    'action' => $dataClass === 'folio_lines' ? 'anonymize' : 'purge',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            );
        }
    }
};
