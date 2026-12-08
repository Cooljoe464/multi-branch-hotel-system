<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $addon_id
 * @property int $amount_minor
 * @property string $currency
 * @property string $interval
 * @property string|null $unit
 * @property int $included_quantity
 * @property string $effective_from
 * @property string|null $effective_until
 * @property string $status
 * @property string|null $approval_reference
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Addon $addon
 */
#[Fillable([
    'addon_id', 'amount_minor', 'currency', 'interval', 'unit', 'included_quantity',
    'effective_from', 'effective_until', 'status', 'approval_reference', 'created_by',
])]
class AddonPrice extends Model
{
    /** @return BelongsTo<Addon, $this> */
    public function addon(): BelongsTo
    {
        return $this->belongsTo(Addon::class);
    }

    protected function casts(): array
    {
        return [
            'addon_id' => 'integer',
            'amount_minor' => 'integer',
            'included_quantity' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }
}
