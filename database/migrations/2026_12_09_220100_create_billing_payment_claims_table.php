<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A tenant's claim that a platform subscription invoice was paid by bank
 * transfer. A platform billing manager confirms or rejects it through the
 * console; confirmation runs the same reconciliation as an online payment.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_payment_claims', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('billing_invoice_id')->constrained()->cascadeOnDelete();
            $table->string('reference');
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->date('paid_on');
            $table->string('status', 16)->default('pending');
            $table->string('note')->nullable();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('rejection_reason')->nullable();
            $table->timestamps();

            $table->index(['billing_invoice_id', 'status']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_payment_claims');
    }
};
