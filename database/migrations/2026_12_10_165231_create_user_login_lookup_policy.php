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

        $table = DB::connection()->getQueryGrammar()->wrapTable('public.users');

        DB::statement("DROP POLICY IF EXISTS hms_user_login_lookup ON {$table}");
        DB::statement(
            "CREATE POLICY hms_user_login_lookup ON {$table} FOR SELECT USING (
                lower(email) = lower(NULLIF(current_setting('app.login_email', true), ''))
            )",
        );
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        $table = DB::connection()->getQueryGrammar()->wrapTable('public.users');

        DB::statement('DROP POLICY IF EXISTS hms_user_login_lookup ON '.$table);
    }
};
