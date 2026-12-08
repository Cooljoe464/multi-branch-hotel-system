<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Secure Checkout</title>
    <style>
        body { font-family: system-ui, -apple-system, sans-serif; background: #f8fafc; color: #0f172a; margin: 0; padding: 24px; display: flex; justify-content: center; align-items: center; min-height: 100vh; }
        .card { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 24px; max-width: 440px; width: 100%; box-shadow: 0 4px 16px rgba(15,23,42,0.06); }
        .amount { font-size: 1.5rem; font-weight: 700; margin: 8px 0 16px; }
        .meta { font-size: 0.875rem; color: #475569; margin-bottom: 16px; }
        .btn { display: inline-block; width: 100%; text-align: center; background: #0f172a; color: #fff; padding: 12px 16px; border-radius: 8px; border: 0; font-weight: 600; cursor: pointer; text-decoration: none; box-sizing: border-box; }
    </style>
</head>
<body>
    <div class="card">
        <div class="meta">Secure {{ ucfirst($provider) }} Checkout</div>
        <div class="amount">{{ number_format($amountMinor / 100, 2) }} {{ strtoupper($currencyCode) }}</div>
        <div class="meta">Reference: {{ $reference }}</div>

        <div id="provider-checkout-container">
            @if($checkoutUrl)
                <a class="btn" href="{{ $checkoutUrl }}">Continue to {{ ucfirst($provider) }}</a>
            @else
                <p class="meta">Initializing {{ ucfirst($provider) }} secure payment component...</p>
            @endif
        </div>
    </div>

    @if($provider === 'stripe' && $publicKey)
        <script src="https://js.stripe.com/v3/"></script>
    @elseif($provider === 'paypal' && $publicKey)
        <script src="https://www.paypal.com/sdk/js?client-id={{ urlencode($publicKey) }}&currency={{ urlencode(strtoupper($currencyCode)) }}"></script>
    @elseif($provider === 'paystack' && $publicKey)
        <script src="https://js.paystack.co/v1/inline.js"></script>
    @elseif($provider === 'flutterwave' && $publicKey)
        <script src="https://checkout.flutterwave.com/v3.js"></script>
    @endif
</body>
</html>
