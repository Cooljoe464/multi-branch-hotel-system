<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A commercial module grouping within the platform feature catalog, for
 * example "pos", "wifi", "locks", "billing" or "einvoice".
 *
 * @property int $id
 * @property string $key
 * @property string $name
 * @property string|null $description
 * @property string|null $icon
 * @property string $billing_kind
 * @property int $sort_order
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, Feature> $features
 */
#[Fillable(['key', 'name', 'description', 'icon', 'billing_kind', 'sort_order', 'is_active'])]
class Module extends Model
{
    public const BILLING_CORE = 'core';

    public const BILLING_ADDON = 'addon';

    /** @return HasMany<Feature, $this> */
    public function features(): HasMany
    {
        return $this->hasMany(Feature::class);
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeCore(Builder $query): Builder
    {
        return $query->where('billing_kind', self::BILLING_CORE);
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeAddon(Builder $query): Builder
    {
        return $query->where('billing_kind', self::BILLING_ADDON);
    }

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }
}
