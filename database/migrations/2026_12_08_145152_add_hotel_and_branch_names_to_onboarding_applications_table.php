<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('onboarding_applications', function (Blueprint $table): void {
            $table->string('hotel_name')->nullable()->after('status');
            $table->string('branch_name')->nullable()->after('hotel_name');
        });
    }

    public function down(): void
    {
        Schema::table('onboarding_applications', function (Blueprint $table): void {
            $table->dropColumn(['hotel_name', 'branch_name']);
        });
    }
};
