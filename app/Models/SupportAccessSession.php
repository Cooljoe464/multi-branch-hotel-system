<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A time-boxed support access grant: a support user may operate inside one
 * tenant for a single scope (read or impersonate) until the session expires or is revoked.
 *
 * @property int $id
 * @property int $support_user_id
 * @property int $tenant_id
 * @property string $scope
 * @property string|null $reason_code
 * @property string|null $reason_details
 * @property int|null $impersonated_user_id
 * @property string|null $ip_address
 * @property string $status
 * @property Carbon|null $expires_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $supportUser
 * @property-read User|null $impersonatedUser
 * @property-read Tenant $tenant
 */
#[Fillable([
    'support_user_id',
    'tenant_id',
    'scope',
    'reason_code',
    'reason_details',
    'impersonated_user_id',
    'ip_address',
    'status',
    'expires_at',
])]
class SupportAccessSession extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_REVOKED = 'revoked';

    /** @return BelongsTo<User, $this> */
    public function supportUser(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function impersonatedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'impersonated_user_id');
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }
}
