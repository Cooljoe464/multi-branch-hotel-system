<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A platform credit held against a tenant, optionally scoped to one
 * entitlement key.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string|null $entitlement_key
 * @property int $amount_minor
 * @property string $currency
 * @property string|null $source
 * @property string|null $expires_at
 * @property string $status
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Tenant $tenant
 * @property-read User|null $createdBy
 */
#[Fillable([
    'tenant_id', 'entitlement_key', 'amount_minor', 'currency', 'source', 'expires_at', 'status', 'created_by',
])]
class Credit extends Model
{
    public const STATUS_AVAILABLE = 'available';

    public const STATUS_CONSUMED = 'consumed';

    public const STATUS_EXPIRED = 'expired';

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'expires_at' => 'date',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }
}
