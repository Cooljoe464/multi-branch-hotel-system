<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tableNames = config('permission.table_names');
        $rolesTable = is_array($tableNames) ? ($tableNames['roles'] ?? 'roles') : 'roles';

        Schema::table($rolesTable, function (Blueprint $table): void {
            $table->string('scope_type', 16)->default('branch')->after('guard_name')->index();
            $table->foreignId('tenant_id')->nullable()->after('scope_type')->constrained('tenants')->cascadeOnDelete();
            $table->boolean('is_system')->default(false)->after('tenant_id');
        });

        Schema::create('user_role_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->string('scope_type', 16)->index();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'role_id', 'scope_type', 'tenant_id', 'branch_id'], 'user_role_assignments_unique');
            $table->index(['user_id', 'tenant_id', 'branch_id'], 'user_role_assignments_lookup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_role_assignments');

        $tableNames = config('permission.table_names');
        $rolesTable = is_array($tableNames) ? ($tableNames['roles'] ?? 'roles') : 'roles';

        Schema::table($rolesTable, function (Blueprint $table): void {
            $table->dropConstrainedForeignId('tenant_id');
            $table->dropColumn(['scope_type', 'is_system']);
        });
    }
};
