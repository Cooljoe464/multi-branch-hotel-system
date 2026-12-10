<?php

namespace App\Services\Billing;

use App\Contracts\PaymentDriver;
use App\Models\BillingInvoice;
use App\Models\BillingPaymentIntent;
use App\Services\BillingService;
use App\Services\Payments\FlutterwaveDriver;
use App\Services\Payments\PaystackDriver;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Tenant -> platform revenue payments. Separate from PaymentService, which
 * moves guest money through a branch's own PaymentConnection. This service
 * talks to the platform's gateway credentials and settles against a
 * BillingInvoice through BillingService.
 */
class PlatformPaymentService
{
    public function __construct(private readonly BillingService $billing) {}

    /**
     * Providers that are both enabled and configured.
     *
     * @return array<int, string>
     */
    public function providers(): array
    {
        if (! config()->boolean('billing.online_payments')) {
            return [];
        }

        return array_values(array_filter([
            $this->configured('services.paystack.secret_key') ? 'paystack' : null,
            $this->configured('services.flutterwave.secret_key') ? 'flutterwave' : null,
        ]));
    }

    public function isEnabled(string $provider): bool
    {
        return in_array($provider, $this->providers(), true);
    }

    public function initialize(BillingInvoice $invoice, string $provider, string $email): BillingPaymentIntent
    {
        if (! $this->isEnabled($provider)) {
            throw new DomainException('That payment method is not available.');
        }

        if ($invoice->status !== BillingInvoice::STATUS_ISSUED) {
            throw new DomainException('This invoice cannot be paid online.');
        }

        $driver = $this->driver($provider);

        $initialized = $driver->initialize(
            (int) $invoice->total_minor,
            (string) $invoice->currency,
            $email,
            [
                'billing_invoice_id' => $invoice->id,
                'invoice_number' => $invoice->number,
                'tenant_id' => $invoice->tenant_id,
                'branch_id' => $invoice->branch_id,
                'purpose' => 'platform_subscription',
            ],
            route('billing.payments.callback'),
        );

        // Supersede any earlier attempt so the console shows one live checkout.
        BillingPaymentIntent::query()
            ->where('billing_invoice_id', $invoice->id)
            ->where('status', BillingPaymentIntent::STATUS_PENDING)
            ->update(['status' => BillingPaymentIntent::STATUS_EXPIRED]);

        return BillingPaymentIntent::create([
            'tenant_id' => $invoice->tenant_id,
            'branch_id' => $invoice->branch_id,
            'billing_invoice_id' => $invoice->id,
            'provider' => $provider,
            'reference' => $initialized['reference'],
            'checkout_url' => $initialized['authorization_url'],
            'amount_minor' => $invoice->total_minor,
            'currency' => $invoice->currency,
            'status' => BillingPaymentIntent::STATUS_PENDING,
            'metadata' => ['invoice_number' => $invoice->number],
            'expires_at' => now()->addHour(),
        ]);
    }

    /**
     * Settle a confirmed gateway payment. The amount and currency must match
     * the intent exactly; replaying the same reference is a no-op.
     *
     * @throws DomainException
     */
    public function confirm(string $provider, string $reference, int $amountMinor, string $currency): BillingPaymentIntent
    {
        return DB::transaction(function () use ($provider, $reference, $amountMinor, $currency): BillingPaymentIntent {
            $intent = BillingPaymentIntent::query()
                ->where('provider', $provider)
                ->where('reference', $reference)
                ->lockForUpdate()
                ->first();

            if ($intent === null) {
                throw new DomainException('Unknown payment reference.');
            }

            if ($intent->status === BillingPaymentIntent::STATUS_PAID) {
                return $intent;
            }

            if ($amountMinor !== $intent->amount_minor || strtoupper($currency) !== $intent->currency) {
                throw new DomainException('Payment amount or currency does not match the invoice.');
            }

            $this->billing->reconcilePayment(
                $intent->invoice,
                $intent->reference,
                $intent->amount_minor,
                $intent->currency,
            );

            $intent->update([
                'status' => BillingPaymentIntent::STATUS_PAID,
                'confirmed_at' => now(),
            ]);

            return $intent;
        });
    }

    /**
     * Verify a checkout on return from the gateway, then settle it.
     */
    public function confirmFromCallback(BillingPaymentIntent $intent): BillingPaymentIntent
    {
        if ($intent->status === BillingPaymentIntent::STATUS_PAID) {
            return $intent;
        }

        $data = $this->driver($intent->provider)->verify($intent->reference);

        [$paid, $amountMinor, $currency] = $this->readVerification($intent->provider, $data);

        if (! $paid) {
            throw new DomainException('Payment has not been completed.');
        }

        return $this->confirm($intent->provider, $intent->reference, $amountMinor, $currency);
    }

    public function driver(string $provider): PaymentDriver
    {
        return match ($provider) {
            'paystack' => new PaystackDriver,
            'flutterwave' => new FlutterwaveDriver,
            default => throw new DomainException('Unsupported payment provider.'),
        };
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: bool, 1: int, 2: string}
     */
    private function readVerification(string $provider, array $data): array
    {
        if ($provider === 'flutterwave') {
            // Flutterwave reports major units and the word "successful".
            $amount = (int) round(((float) ($data['amount'] ?? 0)) * 100);

            return [
                ($data['status'] ?? null) === 'successful',
                $amount,
                strtoupper((string) ($data['currency'] ?? 'NGN')),
            ];
        }

        return [
            ($data['status'] ?? null) === 'success',
            (int) ($data['amount'] ?? 0),
            strtoupper((string) ($data['currency'] ?? 'NGN')),
        ];
    }

    private function configured(string $key): bool
    {
        $value = config($key);

        return is_string($value) && $value !== '';
    }
}
