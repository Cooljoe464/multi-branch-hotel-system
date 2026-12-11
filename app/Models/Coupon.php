<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $code
 * @property string|null $description
 * @property string $discount_type
 * @property int $discount_value
 * @property string $currency
 * @property string $applies_to
 * @property int|null $max_redemptions
 * @property int $redeemed
 * @property string|null $starts_at
 * @property string|null $ends_at
 * @property string $status
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $createdBy
 */
#[Fillable([
    'code', 'description', 'discount_type', 'discount_value', 'currency', 'applies_to',
    'max_redemptions', 'redeemed', 'starts_at', 'ends_at', 'status', 'created_by',
])]
class Coupon extends Model
{
    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    protected function casts(): array
    {
        return [
            'starts_at' => 'date',
            'ends_at' => 'date',
            'redeemed' => 'integer',
            'max_redemptions' => 'integer',
            'discount_value' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }
}
