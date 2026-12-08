<?php

namespace App\Services\Payments;

use App\Contracts\PaymentDriver;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * PayPal driver (Orders v2 & Payments v2 API): all PayPal HTTP lives here.
 * Credentials may be supplied as "client_id:client_secret" (exchanged for an
 * OAuth2 bearer token) or as a direct bearer access token.
 */
class PayPalDriver implements PaymentDriver
{
    private string $secretKey;

    private string $mode;

    private string $baseUrl;

    private ?string $cachedAccessToken = null;

    public function __construct(?string $secretKey = null, ?string $mode = null)
    {
        $secretKey ??= $this->defaultSecret();
        $this->secretKey = $secretKey;
        $mode ??= config('services.paypal.mode', 'sandbox');
        $this->mode = $mode === 'live' ? 'live' : 'test';
        $this->baseUrl = $this->mode === 'live'
            ? 'https://api-m.paypal.com'
            : 'https://api-m.sandbox.paypal.com';
    }

    public function name(): string
    {
        return 'paypal';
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

        $response = $this->request()->post("{$this->baseUrl}/v2/checkout/orders", [
            'intent' => 'CAPTURE',
            'purchase_units' => [
                [
                    'reference_id' => $reference,
                    'custom_id' => $reference,
                    'amount' => [
                        'currency_code' => strtoupper($currency),
                        'value' => $this->toMajorString($amountMinor),
                    ],
                ],
            ],
            'payment_source' => [
                'paypal' => [
                    'email_address' => $email,
                    'experience_context' => [
                        'return_url' => $redirectUrl,
                        'cancel_url' => $redirectUrl,
                    ],
                ],
            ],
        ]);

        if (! $response->successful()) {
            throw new RuntimeException('PayPal initialization failed: '.$response->body());
        }

        $orderId = $response->json('id');
        $links = is_array($response->json('links')) ? $response->json('links') : [];
        $approveUrl = null;

        foreach ($links as $link) {
            if (is_array($link) && in_array($link['rel'] ?? null, ['approve', 'payer-action'], true) && is_string($link['href'] ?? null)) {
                $approveUrl = $link['href'];

                break;
            }
        }

        if (! is_string($orderId) || ! is_string($approveUrl)) {
            throw new RuntimeException('PayPal initialization returned no approval URL.');
        }

        return [
            'authorization_url' => $approveUrl,
            'access_code' => $orderId,
            'reference' => $reference,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function verify(string $reference): array
    {
        $response = $this->request()->get("{$this->baseUrl}/v2/checkout/orders/{$reference}");

        if (! $response->successful()) {
            throw new RuntimeException('PayPal verification failed: '.$response->body());
        }

        /** @var array<string, mixed> $order */
        $order = $response->json() ?? [];
        $rawStatus = strtoupper(is_string($order['status'] ?? null) ? $order['status'] : '');
        $purchaseUnits = is_array($order['purchase_units'] ?? null) ? $order['purchase_units'] : [];
        $firstUnit = is_array($purchaseUnits[0] ?? null) ? $purchaseUnits[0] : [];
        $amountBlock = is_array($firstUnit['amount'] ?? null) ? $firstUnit['amount'] : [];

        $unitReference = $firstUnit['custom_id'] ?? $firstUnit['reference_id'] ?? null;
        $value = $amountBlock['value'] ?? '0';
        $currency = $amountBlock['currency_code'] ?? '';

        return [
            ...$order,
            'reference' => is_string($unitReference) && $unitReference !== '' ? $unitReference : $reference,
            'status' => in_array($rawStatus, ['COMPLETED', 'APPROVED'], true) ? 'success' : strtolower($rawStatus),
            'amount' => is_numeric($value) ? (int) round((float) $value * 100) : 0,
            'currency' => is_string($currency) ? strtoupper($currency) : '',
        ];
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array{reference: string, authorization_code: string}
     */
    public function preauthorize(int $amountMinor, string $currency, string $token, array $metadata): array
    {
        $reference = 'HMS-'.Str::upper(Str::random(12));

        $response = $this->request()->post("{$this->baseUrl}/v2/checkout/orders", [
            'intent' => 'AUTHORIZE',
            'purchase_units' => [
                [
                    'reference_id' => $reference,
                    'custom_id' => $reference,
                    'amount' => [
                        'currency_code' => strtoupper($currency),
                        'value' => $this->toMajorString($amountMinor),
                    ],
                ],
            ],
        ]);

        if (! $response->successful()) {
            throw new RuntimeException('PayPal pre-authorization failed: '.$response->body());
        }

        $orderId = $response->json('id');

        if (! is_string($orderId)) {
            throw new RuntimeException('PayPal pre-authorization returned no order id.');
        }

        return [
            'reference' => $reference,
            'authorization_code' => $orderId,
        ];
    }

    /**
     * @return array{reference: string, captured_minor: int}
     */
    public function capture(string $authorizationCode, int $amountMinor): array
    {
        $response = $this->request()->post("{$this->baseUrl}/v2/payments/authorizations/{$authorizationCode}/capture", [
            'final_capture' => false,
        ]);

        if (! $response->successful()) {
            throw new RuntimeException('PayPal capture failed: '.$response->body());
        }

        $captureId = $response->json('id');

        return [
            'reference' => is_string($captureId) ? $captureId : $authorizationCode,
            'captured_minor' => $amountMinor,
        ];
    }

    /**
     * @return array{reference: string, refunded_minor: int}
     */
    public function refund(string $gatewayReference, int $amountMinor): array
    {
        $response = $this->request()->post("{$this->baseUrl}/v2/payments/captures/{$gatewayReference}/refund");

        if (! $response->successful()) {
            throw new RuntimeException('PayPal refund failed: '.$response->body());
        }

        $refundId = $response->json('id');

        return [
            'reference' => 'REF-'.(is_string($refundId) ? $refundId : $gatewayReference),
            'refunded_minor' => $amountMinor,
        ];
    }

    public function void(string $gatewayReference): bool
    {
        $response = $this->request()->post("{$this->baseUrl}/v2/payments/authorizations/{$gatewayReference}/void");

        return $response->successful();
    }

    public function healthCheck(): array
    {
        $token = $this->accessToken();

        if ($token === '') {
            throw new RuntimeException('PayPal connection verification failed: empty access token.');
        }

        return [
            'status' => 'active',
            'mode' => $this->mode,
            'merchant_name' => null,
            'reachable' => true,
        ];
    }

    /**
     * Verify a PayPal webhook signature via PayPal's verify-webhook-signature endpoint.
     *
     * @param  array<string, string>  $headers
     * @param  array<string, mixed>  $webhookEvent
     */
    public function verifyWebhookSignature(string $webhookId, array $headers, array $webhookEvent): bool
    {
        $response = $this->request()->post("{$this->baseUrl}/v1/notifications/verify-webhook-signature", [
            'auth_algo' => $headers['auth_algo'] ?? '',
            'cert_url' => $headers['cert_url'] ?? '',
            'transmission_id' => $headers['transmission_id'] ?? '',
            'transmission_sig' => $headers['transmission_sig'] ?? '',
            'transmission_time' => $headers['transmission_time'] ?? '',
            'webhook_id' => $webhookId,
            'webhook_event' => $webhookEvent,
        ]);

        return $response->successful() && $response->json('verification_status') === 'SUCCESS';
    }

    private function request(): PendingRequest
    {
        return Http::withToken($this->accessToken())->acceptJson()->asJson();
    }

    private function accessToken(): string
    {
        if ($this->cachedAccessToken !== null) {
            return $this->cachedAccessToken;
        }

        if (! str_contains($this->secretKey, ':')) {
            return $this->cachedAccessToken = $this->secretKey;
        }

        [$clientId, $clientSecret] = explode(':', $this->secretKey, 2);

        $response = Http::withBasicAuth($clientId, $clientSecret)
            ->asForm()
            ->acceptJson()
            ->post("{$this->baseUrl}/v1/oauth2/token", [
                'grant_type' => 'client_credentials',
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('PayPal OAuth token exchange failed: '.$response->body());
        }

        $token = $response->json('access_token');

        if (! is_string($token) || $token === '') {
            throw new RuntimeException('PayPal OAuth token exchange returned no access_token.');
        }

        return $this->cachedAccessToken = $token;
    }

    private function defaultSecret(): string
    {
        $clientId = config('services.paypal.client_id', '');
        $clientSecret = config('services.paypal.client_secret', '');

        if (is_string($clientId) && $clientId !== '' && is_string($clientSecret) && $clientSecret !== '') {
            return "{$clientId}:{$clientSecret}";
        }

        return '';
    }

    private function toMajorString(int $amountMinor): string
    {
        return number_format($amountMinor / 100, 2, '.', '');
    }
}
