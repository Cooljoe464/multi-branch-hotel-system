<?php

namespace App\Http\Controllers;

use App\Events\WebhookRejected;
use App\Models\PaymentConnection;
use App\Models\PaymentTransaction;
use App\Services\IdempotencyService;
use App\Services\Payments\PayPalDriver;
use App\Services\PaymentService;
use App\Support\TenantDatabaseContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PaymentConnectionWebhookController extends Controller
{
    public function handle(
        Request $request,
        string $provider,
        int $connectionId,
        TenantDatabaseContext $tenantContext,
        PaymentService $payments,
        IdempotencyService $idempotency,
    ): JsonResponse {
        abort_unless(in_array($provider, PaymentConnection::PROVIDERS, true), 404);

        return DB::transaction(function () use ($request, $provider, $connectionId, $tenantContext, $payments, $idempotency): JsonResponse {
            if (DB::connection()->getDriverName() === 'pgsql') {
                DB::select('select set_config(?, ?, true)', ['app.payment_connection_id', (string) $connectionId]);
            }

            $connection = PaymentConnection::query()
                ->whereKey($connectionId)
                ->where('provider', $provider)
                ->where('status', 'active')
                ->first();

            abort_unless($connection instanceof PaymentConnection, 404);

            $response = $tenantContext->run(null, $connection->tenant_id, function () use ($request, $provider, $connectionId, $connection, $payments, $idempotency): JsonResponse {
                if (DB::connection()->getDriverName() === 'pgsql') {
                    DB::select('select set_config(?, ?, true)', ['app.payment_connection_id', (string) $connectionId]);
                }

                if (! $this->signatureIsValid($request, $connection)) {
                    event(new WebhookRejected($provider, 'invalid_connection_signature', $connection->branch_id));

                    return response()->json(['message' => 'Invalid signature.'], 401);
                }

                return $this->dispatchConnectionWebhook($request, $provider, $connection, $payments, $idempotency);
            }, actorType: 'payment_webhook');

            if (! $response instanceof JsonResponse) {
                throw new \LogicException('The payment webhook handler returned an invalid response.');
            }

            return $response;
        });
    }

    public function handlePlatform(
        Request $request,
        string $provider,
        TenantDatabaseContext $tenantContext,
        PaymentService $payments,
        IdempotencyService $idempotency,
    ): JsonResponse {
        abort_unless(in_array($provider, ['stripe', 'paypal'], true), 404);

        if ($provider === 'stripe') {
            $platformSecret = config('services.stripe.connect_webhook_secret') ?? config('services.stripe.webhook_secret');
            if (! is_string($platformSecret) || $platformSecret === '' || ! $this->stripeSignatureIsValid($request, $platformSecret)) {
                event(new WebhookRejected('stripe', 'invalid_platform_signature', null));

                return response()->json(['message' => 'Invalid platform signature.'], 401);
            }

            $accountId = $request->input('account');
        } else {
            $platformWebhookId = config('services.paypal.platform_webhook_id') ?? config('services.paypal.webhook_id');
            $clientId = config('services.paypal.client_id');
            $clientSecret = config('services.paypal.client_secret');

            if (! is_string($platformWebhookId) || $platformWebhookId === '' || ! is_string($clientId) || ! is_string($clientSecret)) {
                return response()->json(['message' => 'PayPal platform webhook not configured.'], 401);
            }

            $platformDriver = new PayPalDriver("{$clientId}:{$clientSecret}", config('services.paypal.mode') === 'live' ? 'live' : 'test');
            /** @var array<string, string> $headers */
            $headers = [];
            foreach ($request->headers->all() as $headerName => $headerValues) {
                $first = $headerValues[0] ?? null;
                if (is_string($first)) {
                    $headers[$headerName] = $first;
                }
            }
            $rawBody = $request->getContent();
            $decoded = json_decode($rawBody, true);
            $eventPayload = [];
            if (is_array($decoded)) {
                foreach ($decoded as $k => $v) {
                    if (is_string($k)) {
                        $eventPayload[$k] = $v;
                    }
                }
            }

            if ($eventPayload === [] || ! $platformDriver->verifyWebhookSignature($platformWebhookId, $headers, $eventPayload)) {
                event(new WebhookRejected('paypal', 'invalid_platform_signature', null));

                return response()->json(['message' => 'Invalid platform signature.'], 401);
            }

            $accountId = $request->input('resource.merchant_id') ?? $request->input('merchant_id');
        }

        if (! is_string($accountId) || $accountId === '') {
            return response()->json(['message' => 'Webhook ignored.', 'replayed' => false]);
        }

        /** @var PaymentConnection|null $connection */
        $connection = $tenantContext->run(
            userId: null,
            tenantId: null,
            callback: fn (): ?PaymentConnection => PaymentConnection::query()
                ->where('provider', $provider)
                ->where('auth_mode', 'oauth')
                ->where('connected_account_id', $accountId)
                ->where('status', 'active')
                ->first(),
            isGlobalAdmin: true,
        );

        if (! $connection instanceof PaymentConnection) {
            return response()->json(['message' => 'No active connected account found.', 'replayed' => false]);
        }

        $response = $tenantContext->run(null, $connection->tenant_id, function () use ($request, $provider, $connection, $payments, $idempotency): JsonResponse {
            if (DB::connection()->getDriverName() === 'pgsql') {
                DB::select('select set_config(?, ?, true)', ['app.payment_connection_id', (string) $connection->id]);
            }

            return $this->dispatchConnectionWebhook($request, $provider, $connection, $payments, $idempotency);
        }, actorType: 'payment_webhook');

        if (! $response instanceof JsonResponse) {
            throw new \LogicException('The payment webhook handler returned an invalid response.');
        }

        return $response;
    }

    private function dispatchConnectionWebhook(
        Request $request,
        string $provider,
        PaymentConnection $connection,
        PaymentService $payments,
        IdempotencyService $idempotency,
    ): JsonResponse {
        $payload = $request->all();
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $referenceValue = $this->extractReference($provider, $payload, $data);

        if (! is_string($referenceValue) || $referenceValue === '') {
            return response()->json(['message' => 'Webhook ignored.', 'replayed' => false]);
        }

        $transaction = PaymentTransaction::query()->where('paystack_reference', $referenceValue)->first();
        if (! $transaction instanceof PaymentTransaction) {
            return response()->json(['message' => 'Webhook ignored.', 'replayed' => false]);
        }

        if ($transaction->payment_connection_id !== $connection->id) {
            event(new WebhookRejected($provider, 'connection_mismatch', $transaction->branch_id));

            return response()->json(['message' => 'Reference does not belong to this payment connection.'], 403);
        }

        $eventName = $this->mapEventName($provider, $payload, $data);

        if ($eventName === null) {
            return response()->json(['message' => 'Non-terminal payment event ignored.', 'replayed' => false]);
        }

        if ($eventName === 'charge.success' && ! $payments->verifiedConnectionPayment($connection, $transaction)) {
            event(new WebhookRejected($provider, 'provider_verification_mismatch', $transaction->branch_id));

            return response()->json(['message' => 'Provider verification does not match this transaction.'], 422);
        }

        $normalized = $this->normalizePayload($provider, $payload, $data, $eventName, $referenceValue, $transaction);

        $result = $idempotency->run(
            scope: "payment-connection.{$connection->id}.webhook",
            key: $eventName.':'.$referenceValue,
            work: function () use ($payments, $connection, $normalized): array {
                $payments->forConnection($connection)->handleWebhook($normalized);

                return ['processed' => true];
            },
            branchId: $transaction->branch_id,
            requestHash: ['event' => $eventName, 'reference' => $referenceValue],
        );

        return response()->json([
            'message' => $result['replayed'] ? 'Webhook already processed.' : 'Webhook processed.',
            'replayed' => $result['replayed'],
        ])->header('Idempotent-Replayed', $result['replayed'] ? 'true' : 'false');
    }

    /**
     * @param  array<mixed>  $payload
     * @param  array<mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizePayload(
        string $provider,
        array $payload,
        array $data,
        string $eventName,
        string $reference,
        PaymentTransaction $transaction,
    ): array {
        if ($provider === 'paystack') {
            $normalized = [];
            foreach ($payload as $key => $value) {
                if (is_string($key)) {
                    $normalized[$key] = $value;
                }
            }

            return $normalized;
        }

        $object = is_array($data['object'] ?? null) ? $data['object'] : $data;
        $resource = is_array($payload['resource'] ?? null) ? $payload['resource'] : [];

        return [
            'event' => $eventName,
            'data' => [
                'reference' => $reference,
                'id' => match ($provider) {
                    'stripe' => is_string($object['id'] ?? null) ? $object['id'] : null,
                    'paypal' => is_string($resource['id'] ?? null) ? $resource['id'] : null,
                    default => isset($data['id']) && (is_int($data['id']) || is_string($data['id'])) ? (string) $data['id'] : null,
                },
                'amount' => $transaction->amount,
                'currency' => $transaction->currency,
                'metadata' => match ($provider) {
                    'stripe' => is_array($object['metadata'] ?? null) ? $object['metadata'] : [],
                    'flutterwave' => is_array($data['meta'] ?? null) ? $data['meta'] : [],
                    default => [],
                },
            ],
        ];
    }

    /**
     * @param  array<mixed>  $payload
     * @param  array<mixed>  $data
     */
    private function extractReference(string $provider, array $payload, array $data): ?string
    {
        if ($provider === 'paystack') {
            return is_string($data['reference'] ?? null) ? $data['reference'] : null;
        }

        if ($provider === 'flutterwave') {
            return is_string($data['tx_ref'] ?? null) ? $data['tx_ref'] : null;
        }

        if ($provider === 'stripe') {
            $object = is_array($data['object'] ?? null) ? $data['object'] : [];
            $metadata = is_array($object['metadata'] ?? null) ? $object['metadata'] : [];
            $reference = $object['client_reference_id'] ?? $metadata['reference'] ?? null;

            return is_string($reference) ? $reference : null;
        }

        if ($provider === 'paypal') {
            $resource = is_array($payload['resource'] ?? null) ? $payload['resource'] : [];
            $units = is_array($resource['purchase_units'] ?? null) ? $resource['purchase_units'] : [];
            $firstUnit = is_array($units[0] ?? null) ? $units[0] : [];
            $reference = $resource['custom_id'] ?? $firstUnit['custom_id'] ?? $firstUnit['reference_id'] ?? null;

            return is_string($reference) ? $reference : null;
        }

        return null;
    }

    /**
     * @param  array<mixed>  $payload
     * @param  array<mixed>  $data
     */
    private function mapEventName(string $provider, array $payload, array $data): ?string
    {
        if ($provider === 'paystack') {
            return is_string($payload['event'] ?? null) ? $payload['event'] : 'unknown';
        }

        if ($provider === 'flutterwave') {
            return match ($data['status'] ?? null) {
                'successful' => 'charge.success',
                'failed' => 'charge.failed',
                default => null,
            };
        }

        if ($provider === 'stripe') {
            return match ($payload['type'] ?? null) {
                'checkout.session.completed', 'payment_intent.succeeded' => 'charge.success',
                'payment_intent.payment_failed', 'checkout.session.expired' => 'charge.failed',
                'charge.refunded' => 'refund.created',
                default => null,
            };
        }

        if ($provider === 'paypal') {
            return match ($payload['event_type'] ?? null) {
                'CHECKOUT.ORDER.APPROVED', 'PAYMENT.CAPTURE.COMPLETED' => 'charge.success',
                'PAYMENT.CAPTURE.DENIED', 'PAYMENT.CAPTURE.DECLINED' => 'charge.failed',
                'PAYMENT.CAPTURE.REFUNDED' => 'refund.created',
                default => null,
            };
        }

        return null;
    }

    private function signatureIsValid(Request $request, PaymentConnection $connection): bool
    {
        $secret = $connection->webhook_secret ?: $connection->secret_key;

        if (! is_string($secret) || $secret === '') {
            return false;
        }

        if ($connection->provider === 'paystack') {
            $signature = $request->header('x-paystack-signature');

            return is_string($signature)
                && $signature !== ''
                && hash_equals(hash_hmac('sha512', $request->getContent(), $secret), $signature);
        }

        if ($connection->provider === 'stripe') {
            return $this->stripeSignatureIsValid($request, $secret);
        }

        if ($connection->provider === 'paypal') {
            return $this->paypalSignatureIsValid($request, $connection, $secret);
        }

        $signature = $request->header('verif-hash');

        return is_string($signature) && $signature !== '' && hash_equals($secret, $signature);
    }

    private function stripeSignatureIsValid(Request $request, string $secret): bool
    {
        $header = $request->header('Stripe-Signature');
        if (! is_string($header) || $header === '') {
            return false;
        }

        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($key === 't') {
                $timestamp = $value;
            } elseif ($key === 'v1' && $value !== '') {
                $signatures[] = $value;
            }
        }

        if ($timestamp === null || $timestamp === '' || $signatures === []) {
            return false;
        }

        $expected = hash_hmac('sha256', "{$timestamp}.{$request->getContent()}", $secret);

        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                return true;
            }
        }

        return false;
    }

    private function paypalSignatureIsValid(Request $request, PaymentConnection $connection, string $webhookId): bool
    {
        $transmissionSig = $request->header('PAYPAL-TRANSMISSION-SIG');
        $transmissionId = $request->header('PAYPAL-TRANSMISSION-ID');
        $transmissionTime = $request->header('PAYPAL-TRANSMISSION-TIME');
        $certUrl = $request->header('PAYPAL-CERT-URL');
        $authAlgo = $request->header('PAYPAL-AUTH-ALGO');

        if (! is_string($transmissionSig) || $transmissionSig === ''
            || ! is_string($transmissionId) || $transmissionId === ''
            || ! is_string($transmissionTime) || $transmissionTime === ''
            || ! is_string($certUrl) || $certUrl === ''
            || ! is_string($authAlgo) || $authAlgo === '') {
            return false;
        }

        /** @var array<string, mixed> $eventPayload */
        $eventPayload = $request->json()->all();

        return (new PayPalDriver($connection->secret_key, $connection->mode))->verifyWebhookSignature($webhookId, [
            'auth_algo' => $authAlgo,
            'cert_url' => $certUrl,
            'transmission_id' => $transmissionId,
            'transmission_sig' => $transmissionSig,
            'transmission_time' => $transmissionTime,
        ], $eventPayload);
    }
}
