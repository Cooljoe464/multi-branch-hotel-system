<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A date range imported from an external calendar. end_date is exclusive (checkout day).
 *
 * @property int $id
 * @property int $ical_feed_id
 * @property int $room_id
 * @property string $uid
 * @property string|null $summary
 * @property Carbon $start_date
 * @property Carbon $end_date
 */
#[Fillable([
    'ical_feed_id',
    'room_id',
    'uid',
    'summary',
    'start_date',
    'end_date',
])]
class IcalBlock extends Model
{
    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
        ];
    }

    /** @return BelongsTo<IcalFeed, $this> */
    public function feed(): BelongsTo
    {
        return $this->belongsTo(IcalFeed::class, 'ical_feed_id');
    }

    /** @return BelongsTo<Room, $this> */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }
}
