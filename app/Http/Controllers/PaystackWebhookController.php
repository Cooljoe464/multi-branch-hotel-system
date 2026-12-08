<?php

namespace App\Http\Controllers;

use App\Events\WebhookRejected;
use App\Models\PaymentTransaction;
use App\Services\IdempotencyService;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaystackWebhookController extends Controller
{
    public function handle(
        Request $request,
        PaymentService $paymentService,
        IdempotencyService $idempotency,
    ): JsonResponse {
        /** @var array<string, mixed> $payload */
        $payload = $request->all();
        $signature = $request->header('x-paystack-signature');

        if (! $signature) {
            event(new WebhookRejected('paystack', 'missing_signature'));

            return response()->json(['message' => 'Missing signature.'], 400);
        }

        $secretKey = config('services.paystack.secret_key');

        // Fail closed: an HMAC under an empty key is forgeable by anyone.
        if (! is_string($secretKey) || $secretKey === '') {
            event(new WebhookRejected('paystack', 'gateway_not_configured'));

            return response()->json(['message' => 'Payment gateway is not configured.'], 500);
        }

        $expectedSignature = hash_hmac('sha512', $request->getContent(), $secretKey);

        if (! hash_equals($expectedSignature, $signature)) {
            event(new WebhookRejected('paystack', 'invalid_signature'));

            return response()->json(['message' => 'Invalid signature.'], 401);
        }

        /** @var array<string, mixed> $data */
        $data = (array) ($payload['data'] ?? []);
        $event = is_string($payload['event'] ?? null) ? $payload['event'] : 'unknown';
        $reference = is_string($data['reference'] ?? null) ? $data['reference'] : 'no-reference';

        if (! $paymentService->referenceBelongsToGateway($reference, 'paystack')) {
            $transaction = PaymentTransaction::byReference($reference)->first();
            event(new WebhookRejected('paystack', 'connection_mismatch', $transaction?->branch_id));

            return response()->json(['message' => 'Reference does not belong to this gateway.'], 403);
        }

        // A valid signature proves the payload came from Paystack, not that it
        // settles the amount this hotel expected to collect.
        if ($event === 'charge.success') {
            $transaction = PaymentTransaction::byReference($reference)->first();

            if ($transaction !== null && ! $this->amountMatches($transaction, $data)) {
                event(new WebhookRejected('paystack', 'amount_mismatch', $transaction->branch_id));

                return response()->json(['message' => 'Amount or currency does not match the transaction.'], 422);
            }
        }

        // Paystack retries deliveries; the (event, reference) pair makes
        // redelivery a replay instead of a second posting.
        $result = $idempotency->run(
            scope: 'paystack.webhook',
            key: $event.':'.$reference,
            work: function () use ($paymentService, $payload) {
                $paymentService->handleWebhook($payload);

                return ['processed' => true];
            },
            requestHash: ['event' => $event, 'reference' => $reference],
        );

        return response()->json([
            'message' => $result['replayed'] ? 'Webhook already processed.' : 'Webhook processed.',
            'replayed' => $result['replayed'],
        ])->header('Idempotent-Replayed', $result['replayed'] ? 'true' : 'false');
    }

    /**
     * Paystack reports amounts in minor units, so no scaling is applied.
     *
     * @param  array<string, mixed>  $data
     */
    private function amountMatches(PaymentTransaction $transaction, array $data): bool
    {
        $amount = $data['amount'] ?? null;
        $currency = $data['currency'] ?? null;

        return is_numeric($amount)
            && (int) $amount === $transaction->amount
            && is_string($currency)
            && strtoupper($currency) === strtoupper($transaction->currency);
    }
}
