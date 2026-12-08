<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('approval_requests') && ! Schema::hasColumn('approval_requests', 'onboarding_application_id')) {
            Schema::table('approval_requests', function (Blueprint $table): void {
                $table->foreignId('onboarding_application_id')
                    ->nullable()
                    ->after('tenant_id')
                    ->constrained('onboarding_applications')
                    ->nullOnDelete();
            });
        }

        // Onboarding applications are submitted by unauthenticated prospects, so
        // their approval request cannot reference a real user. Null is allowed.
        if (Schema::hasTable('approval_requests')) {
            Schema::table('approval_requests', function (Blueprint $table): void {
                $table->foreignId('requested_by')
                    ->nullable()
                    ->change();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('approval_requests')) {
            Schema::table('approval_requests', function (Blueprint $table): void {
                $table->foreignId('requested_by')
                    ->nullable(false)
                    ->change();
            });

            Schema::table('approval_requests', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('onboarding_application_id');
            });
        }
    }
};
