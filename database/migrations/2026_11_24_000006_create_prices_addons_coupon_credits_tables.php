<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_prices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('plan_version_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('amount_minor')->default(0);
            $table->string('currency')->default('NGN');
            $table->string('interval')->default('monthly');
            $table->string('unit')->nullable();
            $table->unsignedInteger('included_quantity')->default(0);
            $table->date('effective_from');
            $table->date('effective_until')->nullable();
            $table->string('status')->default('draft');
            $table->string('approval_reference')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['plan_version_id', 'status', 'effective_from']);
        });

        Schema::create('addons', function (Blueprint $table): void {
            $table->id();
            $table->string('key')->unique();
            $table->string('name');
            $table->string('description')->nullable();
            $table->foreignId('module_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('addon_features', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('addon_id')->constrained()->cascadeOnDelete();
            $table->string('entitlement_key');
            $table->string('value_type')->default('boolean');
            $table->string('value')->default('true');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['addon_id', 'entitlement_key']);
        });

        Schema::create('addon_prices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('addon_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('amount_minor')->default(0);
            $table->string('currency')->default('NGN');
            $table->string('interval')->default('monthly');
            $table->string('unit')->nullable();
            $table->unsignedInteger('included_quantity')->default(0);
            $table->date('effective_from');
            $table->date('effective_until')->nullable();
            $table->string('status')->default('draft');
            $table->string('approval_reference')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['addon_id', 'status', 'effective_from']);
        });

        Schema::create('coupons', function (Blueprint $table): void {
            $table->id();
            $table->string('code')->unique();
            $table->string('description')->nullable();
            $table->string('discount_type')->default('fixed');
            $table->unsignedBigInteger('discount_value')->default(0);
            $table->string('currency')->default('NGN');
            $table->string('applies_to')->default('subscription_item');
            $table->unsignedInteger('max_redemptions')->nullable();
            $table->unsignedInteger('redeemed')->default(0);
            $table->date('starts_at')->nullable();
            $table->date('ends_at')->nullable();
            $table->string('status')->default('active');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('credits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('entitlement_key')->nullable();
            $table->unsignedBigInteger('amount_minor')->default(0);
            $table->string('currency')->default('NGN');
            $table->string('source')->nullable();
            $table->date('expires_at')->nullable();
            $table->string('status')->default('available');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credits');
        Schema::dropIfExists('coupons');
        Schema::dropIfExists('addon_prices');
        Schema::dropIfExists('addon_features');
        Schema::dropIfExists('addons');
        Schema::dropIfExists('plan_prices');
    }
};
