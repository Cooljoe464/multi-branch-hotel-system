<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * API-consumer requests put the consumer's id in app.user_id. The users,
 * user_branch and branches policies read that setting as a user id, so
 * consumer #N could see and edit user #N of any tenant. The user-id branches
 * now apply only when the actor is not an API consumer.
 */
return new class extends Migration
{
    private const TENANT = "NULLIF(current_setting('app.tenant_id', true), '')::bigint";

    private const USER = "NULLIF(current_setting('app.user_id', true), '')::bigint";

    private const GLOBAL_ADMIN = "current_setting('app.is_global_admin', true) = 'true'";

    private const NOT_CONSUMER = "current_setting('app.actor_type', true) IS DISTINCT FROM 'api_consumer'";

    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            throw new RuntimeException('Tenant row-level security requires PostgreSQL.');
        }

        $this->replacePolicies(self::NOT_CONSUMER);
    }

    public function down(): void
    {
        $this->replacePolicies('true');
    }

    private function replacePolicies(string $userActor): void
    {
        $tenant = self::TENANT;
        $user = self::USER;
        $globalAdmin = self::GLOBAL_ADMIN;
        $actingUser = "({$userActor})";

        $branchesRead = "tenant_id = {$tenant} OR {$globalAdmin}"
            ." OR (current_setting('app.actor_type', true) = 'api_consumer' AND id = NULLIF(current_setting('app.branch_id', true), '')::bigint)"
            ." OR ({$actingUser} AND EXISTS (SELECT 1 FROM public.user_branch AS membership WHERE membership.branch_id = branches.id AND membership.user_id = {$user}))";
        $this->replace('branches', $branchesRead, "tenant_id = {$tenant} OR {$globalAdmin}");

        $this->replace(
            'user_branch',
            "tenant_id = {$tenant} OR ({$actingUser} AND user_id = {$user}) OR {$globalAdmin}",
            "tenant_id = {$tenant} OR {$globalAdmin}",
        );

        $branchInTenant = "EXISTS (SELECT 1 FROM public.branches AS scoped_branch WHERE scoped_branch.id = users.branch_id AND scoped_branch.tenant_id = {$tenant})";
        $membershipInTenant = "EXISTS (SELECT 1 FROM public.user_branch AS scoped_membership WHERE scoped_membership.user_id = users.id AND scoped_membership.tenant_id = {$tenant})";
        $this->replace(
            'users',
            "({$actingUser} AND id = {$user}) OR {$globalAdmin} OR {$branchInTenant} OR {$membershipInTenant}",
            "{$globalAdmin} OR {$branchInTenant} OR ({$actingUser} AND id = {$user} AND (branch_id IS NULL OR {$branchInTenant}))",
        );
    }

    private function replace(string $tableName, string $read, string $write): void
    {
        DB::statement("DROP POLICY IF EXISTS hms_tenant_isolation ON public.{$tableName}");
        DB::statement("CREATE POLICY hms_tenant_isolation ON public.{$tableName} FOR ALL USING ({$read}) WITH CHECK ({$write})");
    }
};
