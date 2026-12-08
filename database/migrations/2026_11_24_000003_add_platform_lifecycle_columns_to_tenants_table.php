<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->string('status')->default('active');
            $table->text('status_reason')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->timestamp('restricted_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('deletion_requested_at')->nullable();
            $table->timestamp('export_window_ends_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->dropColumn([
                'status',
                'status_reason',
                'suspended_at',
                'restricted_at',
                'cancelled_at',
                'deletion_requested_at',
                'export_window_ends_at',
            ]);
        });
    }
};
