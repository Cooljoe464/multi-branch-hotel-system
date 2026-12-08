<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->unsignedBigInteger('annual_price_minor')->nullable()->after('monthly_price_minor');
            $table->unsignedBigInteger('per_room_price_minor')->default(0)->after('annual_price_minor');
            $table->unsignedBigInteger('per_branch_price_minor')->default(0)->after('per_room_price_minor');
            $table->unsignedBigInteger('onboarding_fee_minor')->default(0)->after('per_branch_price_minor');
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->string('billing_cycle', 16)->default('monthly')->after('plan_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->dropColumn([
                'annual_price_minor',
                'per_room_price_minor',
                'per_branch_price_minor',
                'onboarding_fee_minor',
            ]);
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropColumn('billing_cycle');
        });
    }
};
