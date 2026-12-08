<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\PaymentConnection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * OAuth onboarding for Stripe Connect and PayPal Partner/OAuth.
 * State tokens are single-use, short-lived, and bound to user + tenant + branch.
 */
class PaymentOAuthController extends Controller
{
    public function redirect(Request $request, string $provider): RedirectResponse
    {
        abort_unless(in_array($provider, ['stripe', 'paypal'], true), 404);

        $branch = $this->branch($request);
        $user = $request->user();
        abort_unless($user !== null, 403);

        $mode = $request->query('mode') === 'live' ? 'live' : 'test';
        $checkoutMode = $request->query('checkout_mode') === 'embedded_inline' ? 'embedded_inline' : 'hosted_redirect';
        $state = Str::random(40);

        Cache::put("payment_oauth_state:{$state}", [
            'user_id' => $user->id,
            'tenant_id' => $branch->tenant_id,
            'branch_id' => $branch->id,
            'provider' => $provider,
            'mode' => $mode,
            'checkout_mode' => $checkoutMode,
        ], now()->addMinutes(10));

        $callbackUrl = route('payment-connections.oauth.callback', ['provider' => $provider]);

        if ($provider === 'stripe') {
            $clientId = config('services.stripe.client_id');
            abort_unless(is_string($clientId) && $clientId !== '', 422, 'Stripe Connect client ID is not configured.');

            $query = http_build_query([
                'response_type' => 'code',
                'client_id' => $clientId,
                'scope' => 'read_write',
                'redirect_uri' => $callbackUrl,
                'state' => $state,
            ]);

            return redirect()->away("https://connect.stripe.com/oauth/authorize?{$query}");
        }

        $clientId = config('services.paypal.client_id');
        abort_unless(is_string($clientId) && $clientId !== '', 422, 'PayPal client ID is not configured.');

        $baseUrl = $mode === 'live' ? 'https://www.paypal.com' : 'https://www.sandbox.paypal.com';
        $query = http_build_query([
            'flowEntry' => 'static',
            'client_id' => $clientId,
            'scope' => 'openid profile email https://uri.paypal.com/services/payments/realtimepayment',
            'redirect_uri' => $callbackUrl,
            'state' => $state,
        ]);

        return redirect()->away("{$baseUrl}/signin/authorize?{$query}");
    }

    public function callback(Request $request, string $provider): RedirectResponse
    {
        abort_unless(in_array($provider, ['stripe', 'paypal'], true), 404);

        $state = $request->query('state');
        $code = $request->query('code');
        abort_unless(is_string($state) && $state !== '' && is_string($code) && $code !== '', 400, 'Invalid OAuth callback parameters.');

        /** @var array{user_id: int, tenant_id: int, branch_id: int, provider: string, mode: string, checkout_mode: string}|null $statePayload */
        $statePayload = Cache::pull("payment_oauth_state:{$state}");
        $user = $request->user();

        abort_unless(
            is_array($statePayload)
                && $user !== null
                && $statePayload['user_id'] === $user->id
                && $statePayload['provider'] === $provider,
            403,
            'Invalid or expired OAuth state.',
        );

        $branch = Branch::query()->whereKey($statePayload['branch_id'])->firstOrFail();
        abort_unless($branch->tenant_id === $statePayload['tenant_id'], 403);

        if ($provider === 'stripe') {
            $tokenResponse = Http::asForm()->post('https://connect.stripe.com/oauth/token', [
                'grant_type' => 'authorization_code',
                'client_secret' => config('services.stripe.secret_key'),
                'code' => $code,
            ]);

            abort_unless($tokenResponse->successful(), 422, 'Stripe OAuth token exchange failed.');

            $accountId = $tokenResponse->json('stripe_user_id');
            $accessToken = $tokenResponse->json('access_token');
            $refreshToken = $tokenResponse->json('refresh_token');
            $publishableKey = $tokenResponse->json('stripe_publishable_key');

            abort_unless(is_string($accountId) && $accountId !== '', 422, 'Stripe did not return a connected account ID.');

            PaymentConnection::updateOrCreate(
                [
                    'tenant_id' => $branch->tenant_id,
                    'branch_id' => $branch->id,
                    'provider' => 'stripe',
                    'connected_account_id' => $accountId,
                ],
                [
                    'mode' => $statePayload['mode'],
                    'checkout_mode' => $statePayload['checkout_mode'],
                    'auth_mode' => 'oauth',
                    'name' => "Stripe Connect ({$accountId})",
                    'public_key' => is_string($publishableKey) ? $publishableKey : null,
                    'oauth_access_token' => is_string($accessToken) ? $accessToken : null,
                    'oauth_refresh_token' => is_string($refreshToken) ? $refreshToken : null,
                    'status' => 'active',
                ],
            );

            return redirect()->route('payment-connections.index')->with('toast', [
                'type' => 'success',
                'message' => 'Stripe Connect account linked.',
            ]);
        }

        $apiBase = $statePayload['mode'] === 'live' ? 'https://api-m.paypal.com' : 'https://api-m.sandbox.paypal.com';
        $clientId = config('services.paypal.client_id');
        $clientSecret = config('services.paypal.client_secret');

        $tokenResponse = Http::withBasicAuth(
            is_string($clientId) ? $clientId : '',
            is_string($clientSecret) ? $clientSecret : '',
        )
            ->asForm()
            ->post("{$apiBase}/v1/oauth2/token", [
                'grant_type' => 'authorization_code',
                'code' => $code,
            ]);

        abort_unless($tokenResponse->successful(), 422, 'PayPal OAuth token exchange failed.');

        $accessToken = $tokenResponse->json('access_token');
        $refreshToken = $tokenResponse->json('refresh_token');
        $expiresIn = $tokenResponse->json('expires_in');
        $merchantId = $request->query('merchantIdInPayPal');
        $accountRef = is_string($merchantId) && $merchantId !== '' ? $merchantId : 'paypal-'.Str::random(8);

        PaymentConnection::updateOrCreate(
            [
                'tenant_id' => $branch->tenant_id,
                'branch_id' => $branch->id,
                'provider' => 'paypal',
                'connected_account_id' => $accountRef,
            ],
            [
                'mode' => $statePayload['mode'],
                'checkout_mode' => $statePayload['checkout_mode'],
                'auth_mode' => 'oauth',
                'name' => "PayPal ({$accountRef})",
                'public_key' => is_string($clientId) ? $clientId : null,
                'oauth_access_token' => is_string($accessToken) ? $accessToken : null,
                'oauth_refresh_token' => is_string($refreshToken) ? $refreshToken : null,
                'oauth_expires_at' => is_int($expiresIn) ? now()->addSeconds($expiresIn) : null,
                'status' => 'active',
            ],
        );

        return redirect()->route('payment-connections.index')->with('toast', [
            'type' => 'success',
            'message' => 'PayPal account linked.',
        ]);
    }

    private function branch(Request $request): Branch
    {
        $branch = $request->get('_branch') ?? $request->user()?->currentBranch;
        abort_unless($branch instanceof Branch, 404);

        return $branch;
    }
}
