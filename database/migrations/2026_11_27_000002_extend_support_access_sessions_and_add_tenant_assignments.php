<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('support_access_sessions', function (Blueprint $table): void {
            $table->string('reason_code', 64)->nullable()->after('scope');
            $table->text('reason_details')->nullable()->after('reason_code');
            $table->foreignId('impersonated_user_id')->nullable()->after('reason_details')->constrained('users')->nullOnDelete();
            $table->string('ip_address', 45)->nullable()->after('impersonated_user_id');
        });

        Schema::create('tenant_platform_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('assignment_type', 32)->default('onboarding');
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'tenant_id', 'assignment_type'], 'tenant_platform_assignments_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_platform_assignments');

        Schema::table('support_access_sessions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('impersonated_user_id');
            $table->dropColumn(['reason_code', 'reason_details', 'ip_address']);
        });
    }
};
