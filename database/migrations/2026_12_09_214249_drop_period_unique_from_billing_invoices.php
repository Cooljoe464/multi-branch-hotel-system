<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A subscription can now have more than one invoice touching the same day:
 * the period invoice plus prorated supplemental invoices for mid-period
 * add-on purchases and plan upgrades. Invoice numbers stay unique, so the
 * old (subscription_id, period_start) unique index has to become a plain
 * lookup index.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billing_invoices', function (Blueprint $table): void {
            $table->dropUnique(['subscription_id', 'period_start']);
            $table->index(['subscription_id', 'period_start']);
        });
    }

    public function down(): void
    {
        Schema::table('billing_invoices', function (Blueprint $table): void {
            $table->dropIndex(['subscription_id', 'period_start']);
            $table->unique(['subscription_id', 'period_start']);
        });
    }
};
