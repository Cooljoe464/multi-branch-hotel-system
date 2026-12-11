<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A commercial add-on bundle that grants one or more entitlement keys.
 *
 * @property int $id
 * @property string $key
 * @property string $name
 * @property string|null $description
 * @property int $module_id
 * @property int $sort_order
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Module $module
 * @property-read Collection<int, AddonFeature> $features
 */
#[Fillable(['key', 'name', 'description', 'module_id', 'sort_order', 'is_active'])]
class Addon extends Model
{
    /** @return HasMany<AddonFeature, $this> */
    public function features(): HasMany
    {
        return $this->hasMany(AddonFeature::class);
    }

    /** @return BelongsTo<Module, $this> */
    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class);
    }

    /** @return HasMany<AddonPrice, $this> */
    public function prices(): HasMany
    {
        return $this->hasMany(AddonPrice::class);
    }
}
