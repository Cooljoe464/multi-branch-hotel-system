<?php

namespace App\Models;

use Database\Factories\BillingPaymentClaimFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A tenant's claim that a platform invoice was paid by bank transfer. A
 * platform billing manager confirms or rejects it.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int|null $branch_id
 * @property int $billing_invoice_id
 * @property string $reference
 * @property int $amount_minor
 * @property string $currency
 * @property Carbon $paid_on
 * @property string $status
 * @property string|null $note
 * @property int|null $submitted_by
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property string|null $rejection_reason
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read BillingInvoice $invoice
 * @property-read Branch|null $branch
 * @property-read User|null $submittedByUser
 * @property-read User|null $reviewedByUser
 */
#[Fillable([
    'tenant_id', 'branch_id', 'billing_invoice_id', 'reference', 'amount_minor', 'currency',
    'paid_on', 'status', 'note', 'submitted_by', 'reviewed_by', 'reviewed_at', 'rejection_reason',
])]
class BillingPaymentClaim extends Model
{
    /** @use HasFactory<BillingPaymentClaimFactory> */
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_REJECTED = 'rejected';

    protected function casts(): array
    {
        return [
            'paid_on' => 'date',
            'reviewed_at' => 'datetime',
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

    /** @return BelongsTo<User, $this> */
    public function submittedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
