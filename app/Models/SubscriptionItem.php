<?php

namespace App\Models;

use Database\Factories\SubscriptionItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One billed or granted line on a subscription: the base plan, an add-on
 * or a metered usage bundle, with its own effective date window.
 *
 * @property int $id
 * @property int $subscription_id
 * @property string $item_type
 * @property int|null $addon_id
 * @property int|null $addon_price_id
 * @property int|null $entitlement_key_id
 * @property string|null $entitlement_key
 * @property string|null $value_type
 * @property string|null $value
 * @property int $quantity
 * @property int $price_minor
 * @property string $currency
 * @property string $status
 * @property Carbon|null $effective_from
 * @property Carbon|null $effective_until
 * @property string|null $reason
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Subscription $subscription
 * @property-read Feature|null $entitlementKey
 */
#[Fillable([
    'subscription_id', 'item_type', 'addon_id', 'addon_price_id', 'entitlement_key_id', 'entitlement_key', 'value_type', 'value',
    'quantity', 'price_minor', 'currency', 'status', 'effective_from', 'effective_until', 'reason', 'created_by',
])]
class SubscriptionItem extends Model
{
    /** @use HasFactory<SubscriptionItemFactory> */
    use HasFactory;

    /** @return BelongsTo<Subscription, $this> */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    /** @return BelongsTo<Feature, $this> */
    public function entitlementKey(): BelongsTo
    {
        return $this->belongsTo(Feature::class, 'entitlement_key_id');
    }

    /** @return BelongsTo<Addon, $this> */
    public function addon(): BelongsTo
    {
        return $this->belongsTo(Addon::class);
    }

    /** @return BelongsTo<AddonPrice, $this> */
    public function addonPrice(): BelongsTo
    {
        return $this->belongsTo(AddonPrice::class);
    }

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'price_minor' => 'integer',
            'effective_from' => 'date',
            'effective_until' => 'date',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }
}
