<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An external calendar (OTA iCal URL) whose events block room dates.
 *
 * @property int $id
 * @property int $room_id
 * @property string $name
 * @property string|null $url
 * @property bool $is_active
 * @property Carbon|null $last_synced_at
 * @property string|null $last_status
 * @property string|null $last_error
 * @property int $events_count
 * @property int $skipped_count
 */
#[Fillable([
    'room_id',
    'name',
    'url',
    'is_active',
    'last_synced_at',
    'last_status',
    'last_error',
    'events_count',
    'skipped_count',
])]
class IcalFeed extends Model
{
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'last_synced_at' => 'datetime',
            'events_count' => 'integer',
            'skipped_count' => 'integer',
        ];
    }

    /** @return BelongsTo<Room, $this> */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    /** @return HasMany<IcalBlock, $this> */
    public function blocks(): HasMany
    {
        return $this->hasMany(IcalBlock::class);
    }
}
