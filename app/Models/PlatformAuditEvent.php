<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One immutable row of the platform control-plane audit trail. Never
 * updated or deleted through the ORM after creation; the hash chain in
 * `hash`/`previous_hash` detects rewriting.
 *
 * @property int $id
 * @property string $actor_type
 * @property int|null $user_id
 * @property int|null $tenant_id
 * @property string|null $area
 * @property string|null $action
 * @property string|null $subject_type
 * @property int|null $subject_id
 * @property string|null $correlation_id
 * @property string|null $reason
 * @property array<string, mixed>|null $before
 * @property array<string, mixed>|null $after
 * @property array<string, mixed>|null $metadata
 * @property string|null $ip_address
 * @property string $previous_hash
 * @property string $hash
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $user
 * @property-read Tenant|null $tenant
 */
#[Fillable([
    'actor_type', 'user_id', 'tenant_id', 'area', 'action', 'subject_type',
    'subject_id', 'correlation_id', 'reason', 'before', 'after', 'metadata', 'ip_address', 'previous_hash', 'hash',
])]
class PlatformAuditEvent extends Model
{
    public const ACTOR_PLATFORM_USER = 'platform_user';

    public const ACTOR_USER = 'user';

    protected function casts(): array
    {
        return [
            'before' => 'array',
            'after' => 'array',
            'metadata' => 'array',
            'subject_id' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
