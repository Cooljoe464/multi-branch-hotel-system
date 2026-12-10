<?php

namespace App\Models;

use Database\Factories\BillingPaymentIntentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One online checkout attempt against a platform subscription invoice.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int|null $branch_id
 * @property int $billing_invoice_id
 * @property string $provider
 * @property string $reference
 * @property string|null $checkout_url
 * @property int $amount_minor
 * @property string $currency
 * @property string $status
 * @property array<string, mixed>|null $metadata
 * @property Carbon|null $expires_at
 * @property Carbon|null $confirmed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read BillingInvoice $invoice
 * @property-read Branch|null $branch
 */
#[Fillable([
    'tenant_id', 'branch_id', 'billing_invoice_id', 'provider', 'reference', 'checkout_url',
    'amount_minor', 'currency', 'status', 'metadata', 'expires_at', 'confirmed_at',
])]
class BillingPaymentIntent extends Model
{
    /** @use HasFactory<BillingPaymentIntentFactory> */
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_PAID = 'paid';

    public const STATUS_FAILED = 'failed';

    public const STATUS_EXPIRED = 'expired';

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'expires_at' => 'datetime',
            'confirmed_at' => 'datetime',
        ];
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    /** @return BelongsTo<BillingInvoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(BillingInvoice::class, 'billing_invoice_id');
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
