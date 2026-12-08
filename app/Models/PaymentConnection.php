<?php

namespace App\Models;

use Database\Factories\PaymentConnectionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $tenant_id
 * @property int|null $branch_id
 * @property string $provider
 * @property string $mode
 * @property string $checkout_mode
 * @property string $auth_mode
 * @property string $name
 * @property string|null $secret_key
 * @property string|null $public_key
 * @property string|null $webhook_secret
 * @property string|null $merchant_reference
 * @property string|null $connected_account_id
 * @property string|null $oauth_access_token
 * @property string|null $oauth_refresh_token
 * @property Carbon|null $oauth_expires_at
 * @property bool $is_default
 * @property string $status
 */
#[Fillable([
    'tenant_id', 'branch_id', 'provider', 'mode', 'checkout_mode', 'auth_mode',
    'name', 'secret_key', 'public_key', 'webhook_secret', 'merchant_reference',
    'connected_account_id', 'oauth_access_token', 'oauth_refresh_token',
    'oauth_expires_at', 'is_default', 'status',
])]
class PaymentConnection extends Model
{
    /** @use HasFactory<PaymentConnectionFactory> */
    use HasFactory;

    public const PROVIDERS = ['paystack', 'flutterwave', 'stripe', 'paypal'];

    public const CHECKOUT_MODES = ['hosted_redirect', 'embedded_inline'];

    public const AUTH_MODES = ['api_keys', 'oauth'];

    protected function casts(): array
    {
        return [
            'secret_key' => 'encrypted',
            'webhook_secret' => 'encrypted',
            'oauth_access_token' => 'encrypted',
            'oauth_refresh_token' => 'encrypted',
            'oauth_expires_at' => 'datetime',
            'is_default' => 'boolean',
        ];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return HasMany<PaymentTransaction, $this> */
    public function transactions(): HasMany
    {
        return $this->hasMany(PaymentTransaction::class);
    }
}
