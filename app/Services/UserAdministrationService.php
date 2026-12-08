<?php

namespace App\Services;

use App\Enums\RoleScope;
use App\Models\Branch;
use App\Models\User;
use App\Models\UserRoleAssignment;
use App\Services\Navigation\RoleWorkspaces;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Spatie\Permission\Models\Role;

/**
 * Decides who a staff administrator may create, edit or delete, which roles
 * they may hand out and which branches they may attach. Platform owners
 * (the is_global_admin flag) are unrestricted; everyone else is confined
 * to their own branches and to roles below their own.
 */
class UserAdministrationService
{
    /**
     * Seeded roles each role may delegate.
     *
     * @var array<string, array<int, string>>
     */
    public const DELEGABLE_ROLES = [
        'Property Owner' => [
            'Regional Manager',
            'Central Reservation Agent',
            'Revenue Manager',
            'Corporate Accountant',
            'Tenant Support Agent',
            'Branch GM',
            'Auditor',
            'Night Auditor',
            'Front Desk',
            'Housekeeping Supervisor',
            'Housekeeper',
            'Maintenance Engineer',
            'POS Staff',
            'Cashier',
            'Kitchen Staff',
            'Laundry Attendant',
        ],
        'Branch GM' => [
            'Night Auditor',
            'Front Desk',
            'Housekeeping Supervisor',
            'Housekeeper',
            'Maintenance Engineer',
            'POS Staff',
            'Cashier',
            'Kitchen Staff',
            'Laundry Attendant',
        ],
        'Onboarding / Success Manager' => [
            'Regional Manager',
            'Central Reservation Agent',
            'Revenue Manager',
            'Corporate Accountant',
            'Tenant Support Agent',
            'Branch GM',
            'Auditor',
            'Night Auditor',
            'Front Desk',
            'Housekeeping Supervisor',
            'Housekeeper',
            'Maintenance Engineer',
            'POS Staff',
            'Cashier',
            'Kitchen Staff',
            'Laundry Attendant',
        ],
    ];

    public function isPlatformOwner(User $actor): bool
    {
        return $actor->is_global_admin === true;
    }

    /**
     * Seeded roles come from DELEGABLE_ROLES; a custom role is assignable
     * when the actor already holds every permission it grants and does not
     * hold the role themselves.
     *
     * @return Collection<int, string>
     */
    public function assignableRoleNames(User $actor): Collection
    {
        $roles = Role::with('permissions')->orderBy('name')->get();

        if ($this->isPlatformOwner($actor)) {
            return $roles->map(fn (Role $role): string => $role->name)->values();
        }

        $actorTenantIds = $this->actorTenantIds($actor);
        $nonGlobalRoles = $roles->filter(function (Role $role) use ($actorTenantIds): bool {
            $rawScope = $role->getAttribute('scope_type');
            $scope = is_string($rawScope) ? $rawScope : RoleScope::Branch->value;
            if ($scope === RoleScope::Global->value || $role->name === 'Global Admin') {
                return false;
            }

            $roleTenantId = $role->getAttribute('tenant_id');
            if ($roleTenantId === null) {
                return true;
            }

            return is_int($roleTenantId) && in_array($roleTenantId, $actorTenantIds, true);
        });

        if ($actor->can('roles.assign')) {
            return $nonGlobalRoles->map(fn (Role $role): string => $role->name)->values();
        }

        /** @var Collection<int, string> $actorRoles */
        $actorRoles = $actor->roles()->pluck('name')->filter(fn (mixed $name): bool => is_string($name))->values();
        $actorPermissions = $actor->getAllPermissions()->pluck('name');
        $delegable = $actorRoles->flatMap(fn (string $role): array => self::DELEGABLE_ROLES[$role] ?? []);

        return $nonGlobalRoles
            ->filter(function (Role $role) use ($actorRoles, $actorPermissions, $delegable): bool {
                if (in_array($role->name, RoleWorkspaces::PRIORITY, true)) {
                    return $delegable->contains($role->name);
                }

                return ! $actorRoles->contains($role->name)
                    && $role->permissions->pluck('name')->diff($actorPermissions)->isEmpty();
            })
            ->map(fn (Role $role): string => $role->name)
            ->values();
    }

    /**
     * @return array<int, int>
     */
    private function actorTenantIds(User $actor): array
    {
        return $actor->branches()
            ->whereNotNull('branches.tenant_id')
            ->get(['branches.tenant_id'])
            ->map(fn (Branch $branch): int => $branch->tenant_id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Branch ids the actor may attach staff to, or null for any branch.
     *
     * @return array<int, int>|null
     */
    public function manageableBranchIds(User $actor): ?array
    {
        if ($this->isPlatformOwner($actor)) {
            return null;
        }

        return $actor->branches()
            ->get(['branches.id'])
            ->map(fn (Branch $branch): int => $branch->id)
            ->values()
            ->all();
    }

    /**
     * @return Collection<int, Branch>
     */
    public function assignableBranches(User $actor): Collection
    {
        $branchIds = $this->manageableBranchIds($actor);

        return Branch::query()
            ->where('is_active', true)
            ->when($branchIds !== null, fn (Builder $query) => $query->whereIn('id', $branchIds))
            ->get();
    }

    /**
     * Staff the actor may edit or delete: never a platform owner, never
     * themselves, only people working solely within the actor's branches
     * and holding only roles the actor could assign.
     */
    public function canManage(User $actor, User $target): bool
    {
        if ($this->isPlatformOwner($actor)) {
            return true;
        }

        if ($target->is_global_admin || $target->is($actor)) {
            return false;
        }

        $actorBranchIds = $this->manageableBranchIds($actor) ?? [];
        $targetBranchIds = $target->branches()->get(['branches.id'])->map(fn (Branch $branch): int => $branch->id);

        if ($targetBranchIds->isEmpty() || $targetBranchIds->diff($actorBranchIds)->isNotEmpty()) {
            return false;
        }

        return $target->getRoleNames()->diff($this->assignableRoleNames($actor))->isEmpty();
    }

    /**
     * @return Collection<int, User>
     */
    public function manageableUsers(User $actor): Collection
    {
        $branchIds = $this->manageableBranchIds($actor);

        $users = User::query()
            ->with('roles', 'currentBranch', 'branches')
            ->when($branchIds !== null, fn (Builder $query) => $query
                ->where('is_global_admin', false)
                ->whereKeyNot($actor->getKey())
                ->whereHas('branches', fn (Builder $branches) => $branches->whereIn('branches.id', $branchIds))
                ->whereDoesntHave('branches', fn (Builder $branches) => $branches->whereNotIn('branches.id', $branchIds)))
            ->orderBy('name')
            ->get();

        if ($branchIds === null) {
            return $users;
        }

        $assignableRoles = $this->assignableRoleNames($actor);

        return $users
            ->filter(fn (User $user): bool => $user->getRoleNames()->diff($assignableRoles)->isEmpty())
            ->values();
    }

    /**
     * Synchronize scope-aware role assignments alongside Spatie's role list.
     *
     * @param  array<int, string>  $roleNames
     * @param  array<int, int>  $branchIds
     * @param  array<int, array{role: string, scope_type?: string, tenant_id?: int|null, branch_id?: int|null}>  $assignments
     */
    public function syncUserRoleAssignments(User $user, array $roleNames, array $branchIds, array $assignments = []): void
    {
        $user->roleAssignments()->delete();

        if ($assignments !== []) {
            $rolesByName = Role::query()->whereIn('name', collect($assignments)->pluck('role')->unique())->get()->keyBy('name');

            foreach ($assignments as $entry) {
                $role = $rolesByName->get($entry['role']);
                if (! $role) {
                    continue;
                }

                $rawScope = $entry['scope_type'] ?? $role->getAttribute('scope_type');
                $scope = (is_string($rawScope) ? RoleScope::tryFrom($rawScope) : null) ?? RoleScope::Branch;

                $branchId = $scope === RoleScope::Branch ? ($entry['branch_id'] ?? null) : null;
                $resolvedBranchTenant = $branchId !== null ? Branch::query()->find($branchId)?->tenant_id : null;
                $tenantId = $scope === RoleScope::Global
                    ? null
                    : ($entry['tenant_id'] ?? $resolvedBranchTenant);

                UserRoleAssignment::firstOrCreate([
                    'user_id' => $user->id,
                    'role_id' => $role->id,
                    'scope_type' => $scope->value,
                    'tenant_id' => $tenantId,
                    'branch_id' => $branchId,
                ]);
            }

            $user->syncRoles(collect($assignments)->pluck('role')->unique()->values()->all());

            return;
        }

        $roles = Role::query()->whereIn('name', $roleNames)->get();
        $branches = Branch::query()->whereIn('id', $branchIds)->get(['id', 'tenant_id']);

        foreach ($roles as $role) {
            $rawScope = $role->getAttribute('scope_type');
            $scope = (is_string($rawScope) ? RoleScope::tryFrom($rawScope) : null) ?? RoleScope::Branch;

            if ($scope === RoleScope::Global) {
                UserRoleAssignment::firstOrCreate([
                    'user_id' => $user->id,
                    'role_id' => $role->id,
                    'scope_type' => RoleScope::Global->value,
                    'tenant_id' => null,
                    'branch_id' => null,
                ]);

                continue;
            }

            if ($scope === RoleScope::Tenant) {
                foreach ($branches->pluck('tenant_id')->filter(fn (mixed $id): bool => is_int($id))->unique() as $tenantId) {
                    UserRoleAssignment::firstOrCreate([
                        'user_id' => $user->id,
                        'role_id' => $role->id,
                        'scope_type' => RoleScope::Tenant->value,
                        'tenant_id' => $tenantId,
                        'branch_id' => null,
                    ]);
                }

                continue;
            }

            foreach ($branches as $branch) {
                UserRoleAssignment::firstOrCreate([
                    'user_id' => $user->id,
                    'role_id' => $role->id,
                    'scope_type' => RoleScope::Branch->value,
                    'tenant_id' => $branch->tenant_id,
                    'branch_id' => $branch->id,
                ]);
            }
        }
    }
}
