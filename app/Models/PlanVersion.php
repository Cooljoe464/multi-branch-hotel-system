<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An immutable published version of a plan. Subscriptions and invoices
 * reference a version, so publishing v2 never rewrites v1 agreements.
 *
 * @property int $id
 * @property int $plan_id
 * @property int $version
 * @property string|null $key
 * @property string $name
 * @property int $sort_order
 * @property int $monthly_price_minor
 * @property string $currency
 * @property string $status
 * @property Carbon|null $published_at
 * @property array<string, mixed>|null $metadata
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Plan $plan
 * @property-read Collection<int, PlanVersionFeature> $features
 */
#[Fillable([
    'plan_id', 'version', 'key', 'name', 'sort_order', 'monthly_price_minor', 'currency', 'status', 'published_at', 'metadata',
])]
class PlanVersion extends Model
{
    /** @return HasMany<PlanVersionFeature, $this> */
    public function features(): HasMany
    {
        return $this->hasMany(PlanVersionFeature::class);
    }

    /** @return BelongsTo<Plan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /** @return HasMany<PlanPrice, $this> */
    public function prices(): HasMany
    {
        return $this->hasMany(PlanPrice::class);
    }

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'sort_order' => 'integer',
            'monthly_price_minor' => 'integer',
            'published_at' => 'datetime',
            'metadata' => 'array',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }
}
