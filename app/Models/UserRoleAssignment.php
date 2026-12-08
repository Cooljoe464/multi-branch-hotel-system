<?php

namespace App\Models;

use App\Enums\RoleScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Permission\Models\Role;

/**
 * Scope-bound role assignment allowing a single user account to hold
 * different roles at the global, tenant, or individual branch level.
 *
 * @property int $id
 * @property int $user_id
 * @property int $role_id
 * @property RoleScope $scope_type
 * @property int|null $tenant_id
 * @property int|null $branch_id
 * @property-read User $user
 * @property-read Role $role
 * @property-read Tenant|null $tenant
 * @property-read Branch|null $branch
 */
#[Fillable(['user_id', 'role_id', 'scope_type', 'tenant_id', 'branch_id'])]
class UserRoleAssignment extends Model
{
    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    protected function casts(): array
    {
        return [
            'scope_type' => RoleScope::class,
        ];
    }
}
