<?php

namespace App\Http\Controllers;

use App\Models\PaymentConnection;
use App\Models\PublicPaymentIntent;
use App\Support\TenantDatabaseContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PublicCheckoutController extends Controller
{
    public function show(Request $request, int $intent, TenantDatabaseContext $tenantContext): RedirectResponse|JsonResponse|Response
    {
        $token = $request->query('token');
        abort_unless(is_string($token) && $token !== '', 403, 'Missing checkout token.');

        $record = $this->resolveAuthorizedIntent($intent, $token, $tenantContext);

        if ($record->status === 'pending' && $record->expires_at->isFuture()) {
            $connection = $record->paymentConnection;
            if ($connection instanceof PaymentConnection && $connection->checkout_mode === 'embedded_inline') {
                return response()
                    ->view('checkout.inline', [
                        'provider' => $connection->provider,
                        'publicKey' => $connection->public_key,
                        'amountMinor' => $record->amount_minor,
                        'currencyCode' => $record->currency_code,
                        'reference' => $record->gateway_reference ?? 'INTENT-'.$record->id,
                        'checkoutUrl' => $record->checkout_url,
                    ])
                    ->header(
                        'Content-Security-Policy',
                        "default-src 'self'; script-src 'self' https://js.stripe.com https://www.paypal.com https://js.paystack.co https://checkout.flutterwave.com; style-src 'self' 'unsafe-inline'; frame-src https://js.stripe.com https://www.paypal.com https://checkout.stripe.com https://checkout.paystack.com https://checkout.flutterwave.com;",
                    );
            }

            if (is_string($record->checkout_url) && $record->checkout_url !== '') {
                return redirect()->away($record->checkout_url);
            }
        }

        return response()->json([
            'data' => [
                'id' => $record->id,
                'status' => $record->status,
                'amount_minor' => $record->amount_minor,
                'currency_code' => $record->currency_code,
                'reservation_id' => $record->reservation_id,
            ],
        ]);
    }

    public function callback(Request $request, int $intent, TenantDatabaseContext $tenantContext): JsonResponse
    {
        $token = $request->query('token');
        abort_unless(is_string($token) && $token !== '', 403, 'Missing checkout token.');

        $record = $this->resolveAuthorizedIntent($intent, $token, $tenantContext);

        return response()->json([
            'data' => [
                'id' => $record->id,
                'status' => $record->status,
                'amount_minor' => $record->amount_minor,
                'currency_code' => $record->currency_code,
                'reservation_id' => $record->reservation_id,
                'confirmation_number' => $record->reservation?->confirmation_number,
            ],
        ]);
    }

    private function resolveAuthorizedIntent(int $intentId, string $token, TenantDatabaseContext $tenantContext): PublicPaymentIntent
    {
        $tokenHash = hash('sha256', $token);

        /** @var PublicPaymentIntent|null $record */
        $record = $tenantContext->run(
            userId: null,
            tenantId: null,
            callback: fn (): ?PublicPaymentIntent => PublicPaymentIntent::query()
                ->with(['reservation:id,confirmation_number', 'paymentConnection'])
                ->whereKey($intentId)
                ->first(),
            isGlobalAdmin: true,
        );

        abort_unless($record instanceof PublicPaymentIntent && hash_equals($record->access_token_hash, $tokenHash), 403, 'Invalid checkout token.');

        return $record;
    }
}
