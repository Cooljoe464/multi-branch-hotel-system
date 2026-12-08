<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Moves commercial ownership of a subscription from the tenant (hotel) to the
 * branch (property). Branches now buy their own plan and add-ons, while the
 * tenant stays the billing entity that rolls the branches up.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->dropUnique(['tenant_id']);
            $table->foreignId('branch_id')->nullable()->after('tenant_id')->constrained()->nullOnDelete();
            $table->index('tenant_id');
            $table->unique('branch_id');
        });

        Schema::table('subscription_items', function (Blueprint $table): void {
            $table->foreignId('addon_id')->nullable()->after('item_type')->constrained('addons')->nullOnDelete();
            $table->foreignId('addon_price_id')->nullable()->after('addon_id')->constrained('addon_prices')->nullOnDelete();
        });

        Schema::table('billing_invoices', function (Blueprint $table): void {
            $table->foreignId('branch_id')->nullable()->after('tenant_id')->constrained()->nullOnDelete();
            $table->index('branch_id');
        });

        Schema::table('billing_invoice_lines', function (Blueprint $table): void {
            $table->foreignId('branch_id')->nullable()->after('tenant_id')->constrained()->nullOnDelete();
        });

        Schema::table('tenant_entitlement_overrides', function (Blueprint $table): void {
            $table->foreignId('branch_id')->nullable()->after('tenant_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tenant_entitlement_overrides', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('branch_id');
        });

        Schema::table('billing_invoice_lines', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('branch_id');
        });

        Schema::table('billing_invoices', function (Blueprint $table): void {
            $table->dropIndex(['branch_id']);
            $table->dropConstrainedForeignId('branch_id');
        });

        Schema::table('subscription_items', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('addon_price_id');
            $table->dropConstrainedForeignId('addon_id');
        });

        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->dropUnique(['branch_id']);
            $table->dropConstrainedForeignId('branch_id');
            $table->dropIndex(['tenant_id']);
            $table->unique('tenant_id');
        });
    }
};
