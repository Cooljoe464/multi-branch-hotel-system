<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An effective-dated, immutable price for a published plan version.
 *
 * @property int $id
 * @property int $plan_version_id
 * @property int $amount_minor
 * @property string $currency
 * @property string $interval
 * @property string|null $unit
 * @property int $included_quantity
 * @property string $effective_from
 * @property string|null $effective_until
 * @property string $status
 * @property string|null $approval_reference
 * @property string|null $external_price_id
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read PlanVersion $planVersion
 */
#[Fillable([
    'plan_version_id', 'amount_minor', 'currency', 'interval', 'unit', 'included_quantity',
    'effective_from', 'effective_until', 'status', 'approval_reference', 'external_price_id', 'created_by',
])]
class PlanPrice extends Model
{
    /** @return BelongsTo<PlanVersion, $this> */
    public function planVersion(): BelongsTo
    {
        return $this->belongsTo(PlanVersion::class);
    }

    protected function casts(): array
    {
        return [
            'plan_version_id' => 'integer',
            'amount_minor' => 'integer',
            'included_quantity' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }
}
