<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('invites', 'tenant_id')) {
            Schema::table('invites', function (Blueprint $table): void {
                $table->foreignId('tenant_id')->nullable()->after('email')->constrained()->nullOnDelete();
                $table->index('tenant_id');
            });
        }

        DB::statement(<<<'SQL'
            UPDATE invites
            SET tenant_id = branches.tenant_id
            FROM branches
            WHERE branches.id = invites.branch_id
                AND invites.tenant_id IS NULL
            SQL);

        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        $table = DB::connection()->getQueryGrammar()->wrapTable('public.invites');
        $tenant = "NULLIF(current_setting('app.tenant_id', true), '')::bigint";
        $globalAdmin = "current_setting('app.is_global_admin', true) = 'true'";
        $inviteToken = "NULLIF(current_setting('app.invite_token', true), '')";

        DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
        DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
        DB::statement("DROP POLICY IF EXISTS hms_tenant_isolation ON {$table}");
        DB::statement(
            "CREATE POLICY hms_tenant_isolation ON {$table} FOR ALL "
            ."USING (tenant_id = {$tenant} OR {$globalAdmin}) "
            ."WITH CHECK (tenant_id = {$tenant} OR {$globalAdmin})",
        );

        // Invite acceptance happens before the visitor has a tenant context:
        // the random token itself authorises reading exactly that invite row.
        DB::statement("DROP POLICY IF EXISTS hms_invite_token_lookup ON {$table}");
        DB::statement(
            "CREATE POLICY hms_invite_token_lookup ON {$table} FOR SELECT "
            ."USING (token = {$inviteToken})",
        );
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            $table = DB::connection()->getQueryGrammar()->wrapTable('public.invites');

            DB::statement("DROP POLICY IF EXISTS hms_invite_token_lookup ON {$table}");
            DB::statement("DROP POLICY IF EXISTS hms_tenant_isolation ON {$table}");
            DB::statement("ALTER TABLE {$table} NO FORCE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} DISABLE ROW LEVEL SECURITY");
        }

        if (Schema::hasColumn('invites', 'tenant_id')) {
            Schema::table('invites', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('tenant_id');
            });
        }
    }
};
