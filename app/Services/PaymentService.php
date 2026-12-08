<?php

namespace App\Services;

use App\Contracts\PaymentDriver;
use App\Models\Branch;
use App\Models\Branding;
use App\Models\Folio;
use App\Models\PaymentConnection;
use App\Models\PaymentMethod;
use App\Models\PaymentTransaction;
use App\Models\Reservation;
use App\Services\Payments\FlutterwaveDriver;
use App\Services\Payments\PayPalDriver;
use App\Services\Payments\PaystackDriver;
use App\Services\Payments\StripeDriver;
use App\Support\TenantDatabaseContext;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

/**
 * Payment facade: selects the gateway driver per branch, owns the
 * transaction state machine (pre-auth → capture, partial refunds, voids)
 * and keeps every transition idempotent. Transport lives in drivers.
 */
class PaymentService
{
    private PaymentDriver $driver;

    private ?int $paymentConnectionId = null;

    private ?PaymentConnection $paymentConnection = null;

    public function __construct(?PaymentDriver $driver = null)
    {
        $this->driver = $driver ?? new PaystackDriver;
    }

    public function forBranch(Branch $branch): self
    {
        $connection = app(TenantDatabaseContext::class)->run(
            null,
            $branch->tenant_id,
            fn (): ?PaymentConnection => PaymentConnection::query()
                ->where('tenant_id', $branch->tenant_id)
                ->where('status', 'active')
                ->where('is_default', true)
                ->where(fn ($query) => $query->where('branch_id', $branch->id)->orWhereNull('branch_id'))
                ->orderByRaw('CASE WHEN branch_id = ? THEN 0 ELSE 1 END', [$branch->id])
                ->first(),
            actorType: 'payment_service',
        );

        if ($connection instanceof PaymentConnection) {
            return $this->forConnection($connection);
        }

        $this->paymentConnectionId = null;
        $this->paymentConnection = null;
        $settings = $branch->settings;
        $override = $settings['payment_driver'] ?? null;
        $default = config('payments.default');

        $name = is_string($override) && $override !== ''
            ? $override
            : (is_string($default) && $default !== '' ? $default : 'paystack');

        $drivers = config('payments.drivers');
        $drivers = is_array($drivers) ? $drivers : [];
        $class = $drivers[$name] ?? PaystackDriver::class;

        if (! is_string($class) || ! is_subclass_of($class, PaymentDriver::class)) {
            $class = PaystackDriver::class;
        }

        $driver = app($class);

        if (! $driver instanceof PaymentDriver) {
            throw new RuntimeException("Payment driver [{$class}] did not resolve.");
        }

        $this->driver = $driver;

        return $this;
    }

    public function forConnection(PaymentConnection $connection): self
    {
        if ($connection->status !== 'active' || ! in_array($connection->provider, PaymentConnection::PROVIDERS, true)) {
            throw new RuntimeException('The payment connection is inactive or uses an unsupported provider.');
        }

        if ($connection->auth_mode === 'oauth') {
            if ($connection->provider === 'stripe') {
                $platformSecret = config('services.stripe.secret_key');
                $feeBps = config('services.stripe.application_fee_bps', 0);
                if (! is_string($platformSecret) || trim($platformSecret) === '' || ! is_string($connection->connected_account_id) || $connection->connected_account_id === '') {
                    throw new RuntimeException('Stripe Connect OAuth connection is missing platform secret or connected account ID.');
                }

                $this->driver = new StripeDriver(
                    secretKey: $platformSecret,
                    connectedAccountId: $connection->connected_account_id,
                    applicationFeeBps: is_int($feeBps) ? $feeBps : 0,
                );
                $this->paymentConnectionId = $connection->id;
                $this->paymentConnection = $connection;

                return $this;
            }

            if ($connection->provider === 'paypal') {
                $token = $connection->oauth_access_token ?? $connection->secret_key;
                if (! is_string($token) || trim($token) === '') {
                    throw new RuntimeException('PayPal OAuth connection has no access token configured.');
                }

                $this->driver = new PayPalDriver($token, $connection->mode);
                $this->paymentConnectionId = $connection->id;
                $this->paymentConnection = $connection;

                return $this;
            }
        }

        if (! is_string($connection->secret_key) || trim($connection->secret_key) === '') {
            throw new RuntimeException('The payment connection has no secret key configured.');
        }

        $this->driver = match ($connection->provider) {
            'paystack' => new PaystackDriver($connection->secret_key),
            'flutterwave' => new FlutterwaveDriver($connection->secret_key),
            'stripe' => new StripeDriver($connection->secret_key),
            'paypal' => new PayPalDriver($connection->secret_key, $connection->mode),
        };
        $this->paymentConnectionId = $connection->id;
        $this->paymentConnection = $connection;

        return $this;
    }

    public function driver(): PaymentDriver
    {
        return $this->driver;
    }

    /**
     * Diagnostic client for an explicit gateway credential pair (used by the
     * tenant self-service BYOG connection test).
     */
    public function forSecret(string $provider, string $secretKey): self
    {
        $driver = match ($provider) {
            'paystack' => new PaystackDriver($secretKey),
            'flutterwave' => new FlutterwaveDriver($secretKey),
            'stripe' => new StripeDriver($secretKey),
            'paypal' => new PayPalDriver($secretKey),
            default => throw new RuntimeException("Payment driver [{$provider}] did not resolve."),
        };

        $this->driver = $driver;
        $this->paymentConnectionId = null;
        $this->paymentConnection = null;

        return $this;
    }

    public function paymentConnection(): ?PaymentConnection
    {
        return $this->paymentConnection;
    }

    /**
     * Whether a gateway may act on a transaction reference. A webhook signed
     * correctly for one gateway must not settle another gateway's transaction.
     * Unknown references pass (nothing to settle); legacy rows without a
     * driver predate the second gateway and belong to Paystack.
     */
    public function referenceBelongsToGateway(string $reference, string $gateway): bool
    {
        $transaction = PaymentTransaction::byReference($reference)->first();

        if ($transaction === null) {
            return true;
        }

        if ($transaction->payment_connection_id !== null) {
            return false;
        }

        $owner = $transaction->driver ?? 'paystack';
        $owner = $owner !== '' ? $owner : 'paystack';

        return $owner === $gateway;
    }

    public function referenceBelongsToConnection(string $reference, int $connectionId): bool
    {
        $transaction = PaymentTransaction::byReference($reference)->first();

        return $transaction === null || $transaction->payment_connection_id === $connectionId;
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array{authorization_url: string, access_code: string, reference: string}
     */
    public function initializePayment(Folio $folio, int $amount, string $email, ?string $callbackUrl = null, array $metadata = []): array
    {
        $initialized = $this->driver->initialize(
            $amount,
            $folio->branch->currency_code ?? Branding::instance()->currency_code,
            $email,
            [
                'folio_id' => $folio->id,
                'branch_id' => $folio->branch_id,
                'folio_number' => $folio->folio_number,
                'payment_connection_id' => $this->paymentConnectionId,
                'merchant_reference' => $this->paymentConnection?->merchant_reference,
                ...$metadata,
            ],
            $callbackUrl,
        );

        PaymentTransaction::create([
            'branch_id' => $folio->branch_id,
            'payment_connection_id' => $this->paymentConnectionId,
            'folio_id' => $folio->id,
            'reservation_id' => $folio->reservation_id,
            'paystack_reference' => $initialized['reference'],
            'paystack_access_code' => $initialized['access_code'],
            'type' => 'charge',
            'driver' => $this->driver->name(),
            'kind' => PaymentTransaction::KIND_SALE,
            'status' => 'pending',
            'amount' => $amount,
            'currency' => $folio->branch->currency_code ?? Branding::instance()->currency_code,
            'customer_email' => $email,
            'metadata' => $this->paymentConnectionId === null ? null : [
                'payment_connection_id' => $this->paymentConnectionId,
                ...$metadata,
            ],
        ]);

        return $initialized;
    }

    /**
     * @return array<string, mixed>
     */
    public function verifyTransaction(string $reference): array
    {
        return $this->driver->verify($reference);
    }

    public function verifiedConnectionPayment(PaymentConnection $connection, PaymentTransaction $transaction): bool
    {
        $this->forConnection($connection);
        $lookupReference = in_array($connection->provider, ['stripe', 'paypal'], true)
            && is_string($transaction->paystack_access_code)
            && $transaction->paystack_access_code !== ''
                ? $transaction->paystack_access_code
                : $transaction->paystack_reference;

        $verification = $this->driver->verify($lookupReference);
        $status = $verification['status'] ?? null;
        $currency = $verification['currency'] ?? null;
        $amount = $verification['amount'] ?? null;
        $verifiedReference = $verification['reference'] ?? $verification['tx_ref'] ?? null;

        if (! is_string($verifiedReference)
            || ! hash_equals($transaction->paystack_reference, $verifiedReference)
            || ! is_string($currency)
            || strtoupper($currency) !== strtoupper($transaction->currency)) {
            return false;
        }

        if ($connection->provider === 'flutterwave') {
            return $status === 'successful'
                && is_numeric($amount)
                && (int) round((float) $amount * 100) === $transaction->amount;
        }

        return $status === 'success' && is_numeric($amount) && (int) $amount === $transaction->amount;
    }

    /**
     * Hold funds on a tokenized card without capturing.
     */
    public function preauthorize(Model $owner, Folio $folio, PaymentMethod $method, int $amountMinor): PaymentTransaction
    {
        if ($amountMinor <= 0) {
            throw new InvalidArgumentException('Pre-auth amount must be positive.');
        }

        return DB::transaction(function () use ($owner, $folio, $method, $amountMinor) {
            $reservation = $folio->relationLoaded('reservation')
                ? $folio->getRelation('reservation')
                : $folio->reservation()->first();
            $email = $reservation instanceof Reservation ? $reservation->guest_email : '';

            $held = $this->driver->preauthorize(
                $amountMinor,
                $folio->branch->currency_code ?? 'NGN',
                $method->token,
                ['folio_id' => $folio->id, 'email' => $email ?? '']
            );

            return PaymentTransaction::create([
                'branch_id' => $folio->branch_id,
                'payment_connection_id' => $this->paymentConnectionId,
                'folio_id' => $folio->id,
                'reservation_id' => $folio->reservation_id,
                'paystack_reference' => $held['reference'],
                'type' => 'preauth',
                'driver' => $this->driver->name(),
                'kind' => PaymentTransaction::KIND_PREAUTH,
                'status' => 'held',
                'amount' => $amountMinor,
                'currency' => $folio->branch->currency_code ?? 'NGN',
                'authorization_code' => $held['authorization_code'],
                'metadata' => ['owner_type' => $owner->getMorphClass(), 'owner_id' => $owner->getKey()],
            ]);
        });
    }

    /**
     * Capture (possibly partially) a held pre-auth.
     */
    public function capture(PaymentTransaction $preauth, int $amountMinor, ?int $postedBy = null): PaymentTransaction
    {
        if ($preauth->kind !== PaymentTransaction::KIND_PREAUTH || $preauth->status !== 'held') {
            throw new InvalidArgumentException('Only held pre-auths can be captured.');
        }

        return DB::transaction(function () use ($preauth, $amountMinor, $postedBy) {
            $locked = PaymentTransaction::where('id', $preauth->id)->lockForUpdate()->firstOrFail();

            if ($locked->payment_connection_id !== null) {
                $this->forConnection(PaymentConnection::query()->findOrFail($locked->payment_connection_id));
            }

            $captured = (int) PaymentTransaction::where('parent_id', $locked->id)
                ->where('kind', PaymentTransaction::KIND_CAPTURE)
                ->where('status', 'success')
                ->sum('amount');

            if ($amountMinor <= 0 || $captured + $amountMinor > $locked->amount) {
                throw new InvalidArgumentException('Capture exceeds the held amount.');
            }

            $result = $this->driver->capture((string) $locked->authorization_code, $amountMinor);

            $capture = PaymentTransaction::create([
                'branch_id' => $locked->branch_id,
                'payment_connection_id' => $locked->payment_connection_id,
                'folio_id' => $locked->folio_id,
                'reservation_id' => $locked->reservation_id,
                'paystack_reference' => $result['reference'],
                'type' => 'charge',
                'driver' => $this->driver->name(),
                'kind' => PaymentTransaction::KIND_CAPTURE,
                'parent_id' => $locked->id,
                'status' => 'success',
                'amount' => $result['captured_minor'],
                'currency' => $locked->currency,
                'paid_at' => now(),
            ]);

            $folio = Folio::find($locked->folio_id);
            if ($folio) {
                (new FolioService)->recordPayment(
                    $folio,
                    $result['captured_minor'],
                    'card',
                    $postedBy,
                    $result['reference'],
                );
            }

            if ($captured + $result['captured_minor'] >= $locked->amount) {
                $locked->update(['status' => 'captured']);
            }

            return $capture;
        });
    }

    /**
     * Refund (possibly partially) a successful charge or capture.
     */
    public function refundPayment(PaymentTransaction $charge, int $amountMinor, ?int $postedBy = null): PaymentTransaction
    {
        return DB::transaction(function () use ($charge, $amountMinor, $postedBy) {
            $locked = PaymentTransaction::where('id', $charge->id)->lockForUpdate()->firstOrFail();

            if ($locked->payment_connection_id !== null) {
                $this->forConnection(PaymentConnection::query()->findOrFail($locked->payment_connection_id));
            }

            if ($locked->status !== 'success') {
                throw new InvalidArgumentException('Only successful payments can be refunded.');
            }

            $refunded = (int) PaymentTransaction::where('parent_id', $locked->id)
                ->where('kind', PaymentTransaction::KIND_REFUND)
                ->where('status', 'success')
                ->sum('amount');

            if ($amountMinor <= 0 || $refunded + $amountMinor > $locked->amount) {
                throw new InvalidArgumentException('Refund exceeds the refundable amount.');
            }

            $result = $this->driver->refund($locked->paystack_reference, $amountMinor);

            $refund = PaymentTransaction::create([
                'branch_id' => $locked->branch_id,
                'payment_connection_id' => $locked->payment_connection_id,
                'folio_id' => $locked->folio_id,
                'reservation_id' => $locked->reservation_id,
                'paystack_reference' => $result['reference'],
                'type' => 'refund',
                'driver' => $this->driver->name(),
                'kind' => PaymentTransaction::KIND_REFUND,
                'parent_id' => $locked->id,
                'status' => 'success',
                'amount' => $result['refunded_minor'],
                'currency' => $locked->currency,
                'paid_at' => now(),
            ]);

            $folio = Folio::find($locked->folio_id);
            if ($folio) {
                (new FolioService)->postDebit(
                    $folio,
                    'refund',
                    "Refund: {$locked->paystack_reference}",
                    $result['refunded_minor'],
                    $postedBy,
                    null,
                    PaymentTransaction::class,
                    $refund->id,
                    null,
                    null,
                    null,
                    'refund.issued',
                );
            }

            return $refund;
        });
    }

    /**
     * @return array{reference: string, captured_minor: int}
     */
    public function capturePreauth(string $authorizationCode, int $amount): array
    {
        return $this->driver->capture($authorizationCode, $amount);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function handleWebhook(array $payload): void
    {
        $event = is_string($payload['event'] ?? null) ? $payload['event'] : '';
        /** @var array<string, mixed> $data */
        $data = (array) ($payload['data'] ?? []);

        $reference = is_string($data['reference'] ?? null) ? $data['reference'] : null;
        if (! $reference) {
            return;
        }

        $paymentTx = PaymentTransaction::byReference($reference)->first();
        if (! $paymentTx) {
            return;
        }

        match ($event) {
            'charge.success' => $this->handleChargeSuccess($paymentTx, $data),
            'authorization.success' => $this->handleAuthorizationSuccess($paymentTx, $data),
            'charge.failed' => $this->markPublicPaymentFailed($paymentTx, $payload),
            'refund.created' => $this->handleRefund($paymentTx, $data, $payload),
            default => null,
        };
    }

    /** @param array<string, mixed> $payload */
    private function markPublicPaymentFailed(PaymentTransaction $transaction, array $payload): void
    {
        $transaction->markFailed(['webhook_payload' => $payload]);

        if (is_int($transaction->metadata['public_payment_intent_id'] ?? null)) {
            app(PublicPaymentIntentService::class)->markFailed($transaction);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function handleChargeSuccess(PaymentTransaction $paymentTx, array $data): void
    {
        if ($paymentTx->status === 'success') {
            return;
        }

        if (is_int($paymentTx->metadata['public_payment_intent_id'] ?? null)) {
            app(PublicPaymentIntentService::class)->settle($paymentTx);
            $paymentTx->refresh();
        }

        $metadata = $data['metadata'] ?? [];

        $authorization = $data['authorization'] ?? [];
        $paymentTx->markSuccess([
            'webhook_payload' => ['data' => $data],
            'authorization_code' => is_array($authorization) ? ($authorization['authorization_code'] ?? null) : null,
            'webhook_event_id' => is_string($data['id'] ?? null) ? $data['id'] : $paymentTx->webhook_event_id,
        ]);

        if ($paymentTx->folio_id) {
            $folioService = new FolioService;
            $folio = Folio::find($paymentTx->folio_id);
            if ($folio) {
                $folioService->postCredit(
                    $folio,
                    'payment',
                    ucfirst($this->driver->name())." payment: {$paymentTx->paystack_reference}",
                    $paymentTx->amount,
                    null,
                    PaymentTransaction::class,
                    $paymentTx->id,
                );
            }
        }

        if ($paymentTx->reservation_id) {
            $reservation = $paymentTx->reservation;
            if ($reservation) {
                $reservation->syncPaymentStatus();
            }
        }

        // Payment success is a published integration event for connected
        // booking engines; queued delivery is handled by DeliverWebhookJob.
        app(WebhookDispatcher::class)->dispatch('payment.verified', [
            'payment_transaction_id' => $paymentTx->id,
            'reference' => $paymentTx->paystack_reference,
            'status' => 'success',
            'amount_minor' => $paymentTx->amount,
            'currency' => $paymentTx->currency,
        ], $paymentTx->branch_id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function handleAuthorizationSuccess(PaymentTransaction $paymentTx, array $data): void
    {
        $authorization = $data['authorization'] ?? [];
        $paymentTx->update([
            'authorization_code' => is_array($authorization) ? ($authorization['authorization_code'] ?? null) : null,
            'metadata' => array_merge($paymentTx->metadata ?? [], [
                'authorization' => $data['authorization'] ?? null,
            ]),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $payload
     */
    private function handleRefund(PaymentTransaction $paymentTx, array $data, array $payload): void
    {
        $refundAmount = is_numeric($data['amount'] ?? null) ? (int) $data['amount'] : 0;

        PaymentTransaction::create([
            'branch_id' => $paymentTx->branch_id,
            'payment_connection_id' => $paymentTx->payment_connection_id,
            'folio_id' => $paymentTx->folio_id,
            'reservation_id' => $paymentTx->reservation_id,
            'paystack_reference' => 'REF-'.$paymentTx->paystack_reference.'-'.Str::upper(Str::random(4)),
            'type' => 'refund',
            'driver' => $this->driver->name(),
            'kind' => PaymentTransaction::KIND_REFUND,
            'parent_id' => $paymentTx->id,
            'status' => 'success',
            'amount' => $refundAmount,
            'currency' => $paymentTx->currency,
            'paid_at' => isset($data['created_at']) && is_string($data['created_at']) ? Carbon::parse($data['created_at']) : now(),
            'webhook_payload' => $payload,
        ]);

        if ($paymentTx->folio_id) {
            $folioService = new FolioService;
            $folio = Folio::find($paymentTx->folio_id);
            if ($folio) {
                $folioService->postDebit(
                    $folio,
                    'refund',
                    "Refund: {$paymentTx->paystack_reference}",
                    $refundAmount,
                );
            }
        }

        if ($paymentTx->reservation_id) {
            $reservation = $paymentTx->reservation;
            if ($reservation) {
                $reservation->syncPaymentStatus();
            }
        }
    }
}
