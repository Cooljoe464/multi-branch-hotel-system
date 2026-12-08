<?php

namespace App\Services\Payments;

use App\Contracts\PaymentDriver;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Stripe driver: all Stripe REST API transport lives here. PaymentService
 * owns the transaction state machine; amounts are integer minor units.
 */
class StripeDriver implements PaymentDriver
{
    private string $secretKey;

    private ?string $connectedAccountId;

    private int $applicationFeeBps;

    private string $baseUrl = 'https://api.stripe.com/v1';

    public function __construct(?string $secretKey = null, ?string $connectedAccountId = null, int $applicationFeeBps = 0)
    {
        $secretKey ??= config('services.stripe.secret_key', '');
        $this->secretKey = is_string($secretKey) ? $secretKey : '';
        $this->connectedAccountId = is_string($connectedAccountId) && $connectedAccountId !== '' ? $connectedAccountId : null;
        $this->applicationFeeBps = max(0, $applicationFeeBps);
    }

    public function name(): string
    {
        return 'stripe';
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array{authorization_url: string, access_code: string, reference: string}
     */
    public function initialize(int $amountMinor, string $currency, string $email, array $metadata, ?string $callbackUrl = null): array
    {
        $reference = 'HMS-'.Str::upper(Str::random(12));
        $appUrl = config('app.url');
        $redirectUrl = $callbackUrl ?? (is_string($appUrl) ? $appUrl : '');

        $payload = [
            'mode' => 'payment',
            'customer_email' => $email,
            'client_reference_id' => $reference,
            'success_url' => $redirectUrl,
            'cancel_url' => $redirectUrl,
            'line_items' => [
                [
                    'price_data' => [
                        'currency' => strtolower($currency),
                        'unit_amount' => $amountMinor,
                        'product_data' => [
                            'name' => 'Hotel Folio Payment',
                        ],
                    ],
                    'quantity' => 1,
                ],
            ],
            'payment_intent_data' => array_filter([
                'metadata' => [
                    'reference' => $reference,
                    ...$this->stringifyMetadata($metadata),
                ],
                'application_fee_amount' => $this->connectedAccountId !== null && $this->applicationFeeBps > 0
                    ? (int) round($amountMinor * $this->applicationFeeBps / 10000)
                    : null,
            ], fn (mixed $v): bool => $v !== null),
            'metadata' => [
                'reference' => $reference,
                ...$this->stringifyMetadata($metadata),
            ],
        ];

        $response = $this->request()->post("{$this->baseUrl}/checkout/sessions", $payload);

        if (! $response->successful()) {
            throw new RuntimeException('Stripe initialization failed: '.$response->body());
        }

        $url = $response->json('url');
        $sessionId = $response->json('id');

        if (! is_string($url) || ! is_string($sessionId)) {
            throw new RuntimeException('Stripe initialization returned an incomplete checkout session.');
        }

        return [
            'authorization_url' => $url,
            'access_code' => $sessionId,
            'reference' => $reference,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function verify(string $reference): array
    {
        if (str_starts_with($reference, 'cs_')) {
            $response = Http::withToken($this->secretKey)
                ->acceptJson()
                ->get("{$this->baseUrl}/checkout/sessions/{$reference}");

            if (! $response->successful()) {
                throw new RuntimeException('Stripe verification failed: '.$response->body());
            }

            /** @var array<string, mixed> $session */
            $session = $response->json() ?? [];
            $paid = ($session['payment_status'] ?? null) === 'paid' || ($session['status'] ?? null) === 'complete';

            return [
                ...$session,
                'reference' => is_string($session['client_reference_id'] ?? null) ? $session['client_reference_id'] : $reference,
                'status' => $paid ? 'success' : ($session['status'] ?? 'pending'),
                'amount' => $session['amount_total'] ?? 0,
                'currency' => strtoupper(is_string($session['currency'] ?? null) ? $session['currency'] : ''),
            ];
        }

        if (str_starts_with($reference, 'pi_')) {
            $response = Http::withToken($this->secretKey)
                ->acceptJson()
                ->get("{$this->baseUrl}/payment_intents/{$reference}");

            if (! $response->successful()) {
                throw new RuntimeException('Stripe verification failed: '.$response->body());
            }

            /** @var array<string, mixed> $intent */
            $intent = $response->json() ?? [];

            return $this->normalizePaymentIntent($intent, $reference);
        }

        $response = Http::withToken($this->secretKey)
            ->acceptJson()
            ->get("{$this->baseUrl}/payment_intents/search", [
                'query' => "metadata['reference']:'{$reference}'",
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('Stripe verification failed: '.$response->body());
        }

        /** @var array<int, array<string, mixed>> $items */
        $items = is_array($response->json('data')) ? $response->json('data') : [];
        $intent = $items[0] ?? [];

        return $this->normalizePaymentIntent($intent, $reference);
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array{reference: string, authorization_code: string}
     */
    public function preauthorize(int $amountMinor, string $currency, string $token, array $metadata): array
    {
        $reference = 'HMS-'.Str::upper(Str::random(12));

        $response = $this->request()->post("{$this->baseUrl}/payment_intents", [
            'amount' => $amountMinor,
            'currency' => strtolower($currency),
            'payment_method' => $token,
            'capture_method' => 'manual',
            'confirm' => 'true',
            'metadata' => [
                'reference' => $reference,
                ...$this->stringifyMetadata($metadata),
            ],
        ]);

        if (! $response->successful()) {
            throw new RuntimeException('Stripe pre-authorization failed: '.$response->body());
        }

        $intentId = $response->json('id');

        if (! is_string($intentId)) {
            throw new RuntimeException('Stripe pre-authorization returned no PaymentIntent id.');
        }

        return [
            'reference' => $reference,
            'authorization_code' => $intentId,
        ];
    }

    /**
     * @return array{reference: string, captured_minor: int}
     */
    public function capture(string $authorizationCode, int $amountMinor): array
    {
        $response = $this->request()->post("{$this->baseUrl}/payment_intents/{$authorizationCode}/capture", [
            'amount_to_capture' => $amountMinor,
        ]);

        if (! $response->successful()) {
            throw new RuntimeException('Stripe capture failed: '.$response->body());
        }

        $chargeId = $response->json('latest_charge');

        return [
            'reference' => is_string($chargeId) ? $chargeId : $authorizationCode,
            'captured_minor' => $amountMinor,
        ];
    }

    /**
     * @return array{reference: string, refunded_minor: int}
     */
    public function refund(string $gatewayReference, int $amountMinor): array
    {
        $paymentIntentId = $gatewayReference;

        if (! str_starts_with($gatewayReference, 'pi_') && ! str_starts_with($gatewayReference, 'ch_')) {
            $verified = $this->verify($gatewayReference);
            if (is_string($verified['id'] ?? null) && $verified['id'] !== '') {
                $paymentIntentId = $verified['id'];
            }
        }

        $payload = ['amount' => $amountMinor];
        if (str_starts_with($paymentIntentId, 'ch_')) {
            $payload['charge'] = $paymentIntentId;
        } else {
            $payload['payment_intent'] = $paymentIntentId;
        }

        $response = $this->request()->post("{$this->baseUrl}/refunds", $payload);

        if (! $response->successful()) {
            throw new RuntimeException('Stripe refund failed: '.$response->body());
        }

        $refundId = $response->json('id');

        return [
            'reference' => 'REF-'.(is_string($refundId) ? $refundId : $gatewayReference),
            'refunded_minor' => $amountMinor,
        ];
    }

    public function void(string $gatewayReference): bool
    {
        $response = $this->request()->post("{$this->baseUrl}/payment_intents/{$gatewayReference}/cancel");

        return $response->successful();
    }

    public function healthCheck(): array
    {
        $response = Http::withToken($this->secretKey)
            ->acceptJson()
            ->get("{$this->baseUrl}/account");

        if (! $response->successful()) {
            throw new RuntimeException('Stripe connection verification failed: '.$response->body());
        }

        $businessProfile = $response->json('business_profile');
        $merchantName = is_array($businessProfile) && is_string($businessProfile['name'] ?? null)
            ? $businessProfile['name']
            : (is_string($response->json('email')) ? $response->json('email') : null);

        return [
            'status' => 'active',
            'mode' => $this->mode(),
            'merchant_name' => $merchantName,
            'reachable' => true,
        ];
    }

    private function mode(): string
    {
        if (str_starts_with($this->secretKey, 'sk_live_') || str_starts_with($this->secretKey, 'rk_live_')) {
            return 'live';
        }

        if (str_starts_with($this->secretKey, 'sk_test_') || str_starts_with($this->secretKey, 'rk_test_')) {
            return 'test';
        }

        return 'unknown';
    }

    private function request(): PendingRequest
    {
        $request = Http::withToken($this->secretKey)->asForm()->acceptJson();

        if ($this->connectedAccountId !== null) {
            $request = $request->withHeaders(['Stripe-Account' => $this->connectedAccountId]);
        }

        return $request;
    }

    /**
     * @param  array<string, mixed>  $intent
     * @return array<string, mixed>
     */
    private function normalizePaymentIntent(array $intent, string $fallbackReference): array
    {
        $metadata = is_array($intent['metadata'] ?? null) ? $intent['metadata'] : [];
        $reference = is_string($metadata['reference'] ?? null) ? $metadata['reference'] : $fallbackReference;
        $status = ($intent['status'] ?? null) === 'succeeded' ? 'success' : ($intent['status'] ?? 'pending');

        return [
            ...$intent,
            'reference' => $reference,
            'status' => $status,
            'amount' => $intent['amount_received'] ?? $intent['amount'] ?? 0,
            'currency' => strtoupper(is_string($intent['currency'] ?? null) ? $intent['currency'] : ''),
        ];
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, string>
     */
    private function stringifyMetadata(array $metadata): array
    {
        $result = [];
        foreach ($metadata as $key => $value) {
            if ($value === null) {
                continue;
            }

            $result[(string) $key] = is_scalar($value) ? (string) $value : (string) json_encode($value);
        }

        return $result;
    }
}
