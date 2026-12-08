<?php

namespace App\Models;

use Database\Factories\MenuItemFactory;
use Illuminate\Database\Eloquent\Attributes\Appends;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property int $id
 * @property int $branch_id
 * @property string $category
 * @property string $name
 * @property string|null $description
 * @property int $price
 * @property string|null $image_url
 * @property bool $is_available
 * @property bool $is_active
 * @property array<string, mixed>|null $dietary_flags
 * @property int $sort_order
 * @property array<string, mixed>|null $metadata
 * @property int $quantity
 * @property int $low_stock_threshold
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Branch $branch
 */
#[Appends(['stock_status'])]
#[Fillable([
    'branch_id',
    'currency_code',
    'category',
    'name',
    'description',
    'price',
    'image_url',
    'is_available',
    'is_active',
    'dietary_flags',
    'sort_order',
    'metadata',
    'quantity',
    'low_stock_threshold',
])]
class MenuItem extends Model
{
    /** @use HasFactory<MenuItemFactory> */
    use HasFactory;

    use LogsActivity;
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'is_available' => 'boolean',
            'is_active' => 'boolean',
            'dietary_flags' => 'array',
            'sort_order' => 'integer',
            'metadata' => 'array',
            'quantity' => 'integer',
            'low_stock_threshold' => 'integer',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'category', 'price', 'quantity', 'low_stock_threshold', 'is_available', 'is_active'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeForBranch(Builder $query, int $branchId): Builder
    {
        return $query->where('branch_id', $branchId);
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeForCategory(Builder $query, string $category): Builder
    {
        return $query->where('category', $category);
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeAvailable(Builder $query): Builder
    {
        return $query->where('is_available', true);
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeForStockStatus(Builder $query, string $status): Builder
    {
        return match ($status) {
            'available' => $query->whereColumn('quantity', '>', 'low_stock_threshold'),
            'almost_empty' => $query
                ->where('quantity', '>', 0)
                ->whereColumn('quantity', '<=', 'low_stock_threshold'),
            'out_of_stock' => $query->where('quantity', '<=', 0),
            default => $query,
        };
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function markOutOfStock(): bool
    {
        return $this->update([
            'quantity' => 0,
            'is_available' => false,
        ]);
    }

    public function markInStock(): bool
    {
        return $this->update([
            'quantity' => max(1, (int) $this->quantity),
            'is_available' => true,
        ]);
    }

    /**
     * Sellable portions left before the item is flagged out of stock.
     */
    public function availableQuantity(): int
    {
        return max(0, (int) $this->quantity);
    }

    /**
     * Derived kitchen status: almost empty, out of stock or available.
     */
    public function stockStatus(): string
    {
        if ($this->availableQuantity() <= 0) {
            return 'out_of_stock';
        }

        if ($this->availableQuantity() <= max(0, (int) $this->low_stock_threshold)) {
            return 'almost_empty';
        }

        return 'available';
    }

    /**
     * Whether the menu item can serve the requested number of portions.
     */
    public function canFulfill(int $quantity): bool
    {
        return $quantity >= 1 && $this->availableQuantity() >= $quantity;
    }

    /**
     * Appended accessor so serialized models expose the derived stock status.
     */
    public function getStockStatusAttribute(): string
    {
        return $this->stockStatus();
    }
}
