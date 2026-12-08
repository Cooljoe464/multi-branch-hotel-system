<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('plan_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->string('key')->nullable();
            $table->string('name');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->unsignedBigInteger('monthly_price_minor')->default(0);
            $table->string('currency')->default('NGN');
            $table->string('status')->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['plan_id', 'version']);
            $table->index(['status', 'published_at']);
        });

        Schema::create('plan_version_features', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('plan_version_id')->constrained()->cascadeOnDelete();
            $table->string('entitlement_key');
            $table->string('value_type')->default('boolean');
            $table->string('value')->default('false');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['plan_version_id', 'entitlement_key']);
        });

        Schema::create('subscription_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $table->string('item_type')->default('plan');
            $table->foreignId('entitlement_key_id')->nullable()->constrained('features');
            $table->string('entitlement_key')->nullable();
            $table->string('value_type')->nullable();
            $table->string('value')->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->unsignedBigInteger('price_minor')->default(0);
            $table->string('currency')->default('NGN');
            $table->date('effective_from');
            $table->date('effective_until')->nullable();
            $table->string('status')->default('active');
            $table->text('reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['subscription_id', 'status', 'effective_from']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_items');
        Schema::dropIfExists('plan_version_features');
        Schema::dropIfExists('plan_versions');
    }
};
