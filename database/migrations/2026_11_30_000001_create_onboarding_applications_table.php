<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('onboarding_applications')) {
            return;
        }

        Schema::create('onboarding_applications', function (Blueprint $table): void {
            $table->id();
            $table->string('email')->index();
            $table->string('token_hash')->unique();
            $table->timestampTz('token_expires_at')->nullable();
            $table->string('status')->default('invited');
            $table->json('details')->nullable();
            $table->json('documents')->nullable();
            $table->foreignId('tenant_id')->nullable()->after('details')->constrained('tenants')->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->after('tenant_id')->constrained('branches')->nullOnDelete();
            $table->foreignId('approval_request_id')->nullable()->after('branch_id')->constrained('approval_requests')->nullOnDelete();
            $table->timestampTz('submitted_at')->nullable();
            $table->timestampTz('decided_at')->nullable();
            $table->string('decision_note', 255)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });

        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        $table = DB::connection()->getQueryGrammar()->wrapTable('public.onboarding_applications');
        $tenant = "NULLIF(current_setting('app.tenant_id', true), '')::bigint";
        $globalAdmin = "current_setting('app.is_global_admin', true) = 'true'";

        DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
        DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
        DB::statement("DROP POLICY IF EXISTS hms_tenant_isolation ON {$table}");
        DB::statement(
            "CREATE POLICY hms_tenant_isolation ON {$table} FOR ALL "
            ."USING (tenant_id = {$tenant} OR (tenant_id IS NULL AND {$globalAdmin})) "
            ."WITH CHECK (tenant_id = {$tenant} OR (tenant_id IS NULL AND {$globalAdmin}))",
        );

        // Self-serve onboarding tokens authorise their own row by hash, with no
        // tenant context present on the public link.
        DB::statement("DROP POLICY IF EXISTS hms_onboarding_token_lookup ON {$table}");
        DB::statement(
            "CREATE POLICY hms_onboarding_token_lookup ON {$table} FOR SELECT "
            ."USING (token_hash = NULLIF(current_setting('app.onboarding_token', true), ''))",
        );
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            $table = DB::connection()->getQueryGrammar()->wrapTable('public.onboarding_applications');

            DB::statement("DROP POLICY IF EXISTS hms_onboarding_token_lookup ON {$table}");
            DB::statement("DROP POLICY IF EXISTS hms_tenant_isolation ON {$table}");
            DB::statement("ALTER TABLE {$table} NO FORCE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} DISABLE ROW LEVEL SECURITY");
        }

        Schema::dropIfExists('onboarding_applications');
    }
};
