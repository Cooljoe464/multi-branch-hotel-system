<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Explicit assignment of a platform onboarding/success or support staff member
 * to a specific tenant so they cannot access unassigned tenants.
 *
 * @property int $id
 * @property int $user_id
 * @property int $tenant_id
 * @property string $assignment_type
 * @property int|null $assigned_by
 * @property-read User $user
 * @property-read Tenant $tenant
 * @property-read User|null $assigner
 */
#[Fillable(['user_id', 'tenant_id', 'assignment_type', 'assigned_by'])]
class TenantPlatformAssignment extends Model
{
    public const TYPE_ONBOARDING = 'onboarding';

    public const TYPE_SUPPORT = 'support';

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

    /** @return BelongsTo<User, $this> */
    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }
}
