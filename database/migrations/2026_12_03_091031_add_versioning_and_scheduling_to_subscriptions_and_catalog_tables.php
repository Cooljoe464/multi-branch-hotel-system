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
        Schema::table('plans', function (Blueprint $table): void {
            $table->string('external_product_id')->nullable()->after('is_enterprise');
        });

        Schema::table('plan_prices', function (Blueprint $table): void {
            $table->string('external_price_id')->nullable()->after('approval_reference');
        });

        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->foreignId('plan_version_id')->nullable()->after('plan_id')->constrained('plan_versions')->nullOnDelete();
            $table->foreignId('plan_price_id')->nullable()->after('plan_version_id')->constrained('plan_prices')->nullOnDelete();
            $table->foreignId('scheduled_plan_id')->nullable()->after('plan_price_id')->constrained('plans')->nullOnDelete();
            $table->foreignId('scheduled_plan_version_id')->nullable()->after('scheduled_plan_id')->constrained('plan_versions')->nullOnDelete();
            $table->foreignId('scheduled_plan_price_id')->nullable()->after('scheduled_plan_version_id')->constrained('plan_prices')->nullOnDelete();
            $table->timestamp('scheduled_change_at')->nullable()->after('scheduled_plan_price_id');
            $table->string('external_subscription_id')->nullable()->after('scheduled_change_at');

            $table->index('scheduled_change_at');
        });

        Schema::table('billing_invoices', function (Blueprint $table): void {
            $table->foreignId('plan_version_id')->nullable()->after('subscription_id')->constrained('plan_versions')->nullOnDelete();
            $table->foreignId('plan_price_id')->nullable()->after('plan_version_id')->constrained('plan_prices')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('billing_invoices', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('plan_price_id');
            $table->dropConstrainedForeignId('plan_version_id');
        });

        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->dropIndex(['scheduled_change_at']);
            $table->dropColumn('external_subscription_id');
            $table->dropColumn('scheduled_change_at');
            $table->dropConstrainedForeignId('scheduled_plan_price_id');
            $table->dropConstrainedForeignId('scheduled_plan_version_id');
            $table->dropConstrainedForeignId('scheduled_plan_id');
            $table->dropConstrainedForeignId('plan_price_id');
            $table->dropConstrainedForeignId('plan_version_id');
        });

        Schema::table('plan_prices', function (Blueprint $table): void {
            $table->dropColumn('external_price_id');
        });

        Schema::table('plans', function (Blueprint $table): void {
            $table->dropColumn('external_product_id');
        });
    }
};
