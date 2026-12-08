<?php

namespace App\Models;

use Database\Factories\PlanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $key
 * @property string $name
 * @property string|null $description
 * @property array<int, string>|null $highlights
 * @property int $monthly_price_minor
 * @property int|null $annual_price_minor
 * @property int $per_room_price_minor
 * @property int $per_branch_price_minor
 * @property int $onboarding_fee_minor
 * @property string $currency
 * @property int $sort_order
 * @property bool $is_active
 * @property bool $is_enterprise
 * @property string|null $external_product_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, PlanEntitlement> $entitlements
 * @property-read Collection<int, PlanVersion> $versions
 */
#[Fillable([
    'key',
    'name',
    'description',
    'highlights',
    'monthly_price_minor',
    'annual_price_minor',
    'per_room_price_minor',
    'per_branch_price_minor',
    'onboarding_fee_minor',
    'currency',
    'sort_order',
    'is_active',
    'is_enterprise',
    'external_product_id',
])]
class Plan extends Model
{
    /** @use HasFactory<PlanFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'highlights' => 'array',
            'is_active' => 'boolean',
            'is_enterprise' => 'boolean',
        ];
    }

    /** @return HasMany<PlanEntitlement, $this> */
    public function entitlements(): HasMany
    {
        return $this->hasMany(PlanEntitlement::class);
    }

    /** @return HasMany<PlanVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(PlanVersion::class);
    }
}
