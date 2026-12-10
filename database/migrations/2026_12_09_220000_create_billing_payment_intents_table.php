<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A tenant's attempt to pay a platform subscription invoice through an online
 * gateway (Paystack or Flutterwave). One row per checkout attempt; only one
 * pending intent per invoice is expected at a time.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_payment_intents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('billing_invoice_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 32);
            $table->string('reference')->unique();
            $table->string('checkout_url')->nullable();
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->string('status', 16)->default('pending');
            $table->json('metadata')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();

            $table->index(['billing_invoice_id', 'status']);
            $table->index(['provider', 'reference']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_payment_intents');
    }
};
