<?php

namespace App\Http\Controllers;

use App\Events\WebhookRejected;
use App\Services\Billing\PlatformPaymentService;
use App\Support\TenantDatabaseContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Platform-revenue webhooks. Separate from the guest-folio webhooks: these
 * settle tenant -> platform subscription payments that have no branch
 * PaymentConnection, so reference ownership is proven by the intent row.
 */
class PlatformPaymentWebhookController extends Controller
{
    public function paystack(Request $request, PlatformPaymentService $payments): JsonResponse
    {
        $secret = config('services.paystack.secret_key');
        $signature = $request->header('x-paystack-signature');

        if (! is_string($secret) || $secret === '' || ! is_string($signature) || ! hash_equals(hash_hmac('sha512', $request->getContent(), $secret), $signature)) {
            event(new WebhookRejected('paystack', 'invalid_platform_signature', null));

            return response()->json(['message' => 'Invalid platform signature.'], 401);
        }

        if ($request->input('event') === 'charge.success') {
            $this->settle(
                'paystack',
                $request->input('data.reference'),
                (int) $request->input('data.amount'),
                (string) $request->input('data.currency'),
                $payments,
            );
        }

        return response()->json(['status' => 'ok']);
    }

    public function flutterwave(Request $request, PlatformPaymentService $payments): JsonResponse
    {
        $expected = config('services.flutterwave.webhook_hash');
        $signature = $request->header('verif-hash');

        if (! is_string($expected) || $expected === '' || ! is_string($signature) || ! hash_equals($expected, $signature)) {
            event(new WebhookRejected('flutterwave', 'invalid_platform_signature', null));

            return response()->json(['message' => 'Invalid platform signature.'], 401);
        }

        if ($request->input('data.status') === 'successful') {
            $this->settle(
                'flutterwave',
                $request->input('data.tx_ref'),
                (int) round(((float) $request->input('data.amount')) * 100),
                (string) $request->input('data.currency'),
                $payments,
            );
        }

        return response()->json(['status' => 'ok']);
    }

    private function settle(string $provider, mixed $reference, int $amountMinor, string $currency, PlatformPaymentService $payments): void
    {
        if (! is_string($reference) || $reference === '') {
            return;
        }

        try {
            app(TenantDatabaseContext::class)->run(
                null,
                null,
                fn () => $payments->confirm($provider, $reference, $amountMinor, $currency),
                isGlobalAdmin: true,
            );
        } catch (Throwable $exception) {
            // A webhook must never 500-loop: log and let the callback/console
            // reconciliation pick it up.
            Log::warning('Platform payment webhook could not be settled.', [
                'provider' => $provider,
                'reference' => $reference,
                'error' => $exception->getMessage(),
            ]);
        }
    }
}
