<?php

namespace Database\Factories;

use App\Models\BillingInvoice;
use App\Models\BillingPaymentIntent;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<BillingPaymentIntent>
 */
class BillingPaymentIntentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $invoice = BillingInvoice::factory();

        return [
            'billing_invoice_id' => $invoice,
            'provider' => 'paystack',
            'reference' => 'HMS-'.Str::upper(Str::random(12)),
            'checkout_url' => 'https://checkout.paystack.com/'.Str::lower(Str::random(10)),
            'amount_minor' => 10_750_000,
            'currency' => 'NGN',
            'status' => BillingPaymentIntent::STATUS_PENDING,
            'expires_at' => now()->addHour(),
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (BillingPaymentIntent $intent): void {
            if ($intent->billing_invoice_id === null) {
                return;
            }

            $invoice = BillingInvoice::query()->find($intent->billing_invoice_id);

            if ($invoice === null) {
                return;
            }

            $intent->tenant_id ??= $invoice->tenant_id;
            $intent->branch_id ??= $invoice->branch_id;
            $intent->amount_minor = $invoice->total_minor;
            $intent->currency = $invoice->currency;
        });
    }

    public function paid(): static
    {
        return $this->state(fn (): array => [
            'status' => BillingPaymentIntent::STATUS_PAID,
            'confirmed_at' => now(),
        ]);
    }
}
