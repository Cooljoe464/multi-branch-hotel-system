<?php

namespace Database\Factories;

use App\Models\BillingInvoice;
use App\Models\BillingPaymentClaim;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<BillingPaymentClaim>
 */
class BillingPaymentClaimFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'billing_invoice_id' => BillingInvoice::factory(),
            'reference' => 'TRF-'.Str::upper(Str::random(10)),
            'amount_minor' => 10_750_000,
            'currency' => 'NGN',
            'paid_on' => now()->toDateString(),
            'status' => BillingPaymentClaim::STATUS_PENDING,
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (BillingPaymentClaim $claim): void {
            if ($claim->billing_invoice_id === null) {
                return;
            }

            $invoice = BillingInvoice::query()->find($claim->billing_invoice_id);

            if ($invoice === null) {
                return;
            }

            $claim->tenant_id ??= $invoice->tenant_id;
            $claim->branch_id ??= $invoice->branch_id;
            $claim->amount_minor = $invoice->total_minor;
            $claim->currency = $invoice->currency;
        });
    }
}
