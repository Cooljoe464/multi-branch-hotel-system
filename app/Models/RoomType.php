<?php

namespace App\Models;

use Database\Factories\RoomTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property int $id
 * @property int $branch_id
 * @property string $name
 * @property string $code
 * @property string|null $slug
 * @property string|null $description
 * @property int $base_rate
 * @property int|null $floor_minor
 * @property int $max_occupancy
 * @property int|null $max_adults
 * @property int|null $max_children
 * @property int|null $max_infants
 * @property int $bed_count
 * @property string $bed_type
 * @property int|null $size_sqm
 * @property string|null $view_type
 * @property bool $is_active
 * @property int $sort_order
 * @property bool $is_public
 * @property array<int, string>|null $amenities
 * @property array<string, mixed>|null $metadata
 * @property array<int, string>|null $images
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Branch $branch
 * @property-read Collection<int, Room> $rooms
 * @property-read list<string> $image_urls
 * @property-read int $total_rooms
 * @property-read int $available_count
 */
#[Fillable([
    'branch_id',
    'currency_code',
    'name',
    'code',
    'slug',
    'description',
    'base_rate',
    'floor_minor',
    'max_occupancy',
    'max_adults',
    'max_children',
    'max_infants',
    'bed_count',
    'bed_type',
    'size_sqm',
    'view_type',
    'is_active',
    'sort_order',
    'is_public',
    'amenities',
    'metadata',
    'images',
])]
class RoomType extends Model
{
    /** @use HasFactory<RoomTypeFactory> */
    use HasFactory;

    use LogsActivity;
    use SoftDeletes;

    /** @var list<string> */
    public const BED_TYPES = ['single', 'double', 'queen', 'king', 'twin', 'bunk'];

    /** @var list<string> */
    public const VIEW_TYPES = ['none', 'garden', 'pool', 'sea', 'city', 'mountain', 'courtyard'];

    /** @var list<string> */
    public const DEFAULT_AMENITIES = [
        'wifi',
        'air_conditioning',
        'flat_screen_tv',
        'minibar',
        'safe',
        'desk',
        'coffee_maker',
        'hairdryer',
        'iron',
        'balcony',
        'bathtub',
        'shower',
        'kitchenette',
        'sofa',
    ];

    protected function casts(): array
    {
        return [
            'base_rate' => 'integer',
            'max_occupancy' => 'integer',
            'max_adults' => 'integer',
            'max_children' => 'integer',
            'max_infants' => 'integer',
            'bed_count' => 'integer',
            'size_sqm' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
            'is_public' => 'boolean',
            'amenities' => 'array',
            'metadata' => 'array',
            'images' => 'array',
        ];
    }

    /**
     * Public URLs for every stored room-type photo.
     *
     * @return list<string>
     */
    public function getImageUrlsAttribute(): array
    {
        $paths = $this->images ?? [];

        if ($paths === []) {
            $paths = (array) ($this->metadata['images'] ?? []);
        }

        return array_values(array_filter(array_map(
            fn (mixed $path): ?string => is_string($path) && $path !== ''
                ? (str_starts_with($path, 'http') ? $path : Storage::disk('public')->url($path))
                : null,
            $paths,
        )));
    }

    /**
     * URL of the public room-type page for this type.
     * Only active, publicly visible types are addressable.
     */
    public function getPublicUrlAttribute(): ?string
    {
        if ($this->slug === null || ! $this->is_active || ! $this->is_public) {
            return null;
        }

        $branch = $this->branch;

        if ($branch === null) {
            return null;
        }

        return route('booking.room-type', [
            'branch' => $branch->slug,
            'room_type' => $this->slug,
        ]);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly([
                'name',
                'code',
                'slug',
                'base_rate',
                'max_occupancy',
                'max_adults',
                'max_children',
                'max_infants',
                'bed_count',
                'bed_type',
                'size_sqm',
                'view_type',
                'is_active',
                'is_public',
                'sort_order',
            ])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return HasMany<Room, $this> */
    public function rooms(): HasMany
    {
        return $this->hasMany(Room::class);
    }

    /** @return HasMany<OverbookingAllowance, $this> */
    public function overbookingAllowances(): HasMany
    {
        return $this->hasMany(OverbookingAllowance::class);
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Types the public booking engine may advertise.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query->where('is_public', true);
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeForBranch(Builder $query, int $branchId): Builder
    {
        return $query->where('branch_id', $branchId);
    }
}
