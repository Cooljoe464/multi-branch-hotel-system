<?php

namespace App\Http\Controllers\Admin;

use App\Enums\RoleScope;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreRoleRequest;
use App\Http\Requests\UpdateRoleRequest;
use App\Models\User;
use App\Services\UserAdministrationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    public function __construct(private readonly UserAdministrationService $administration) {}

    public function index(): Response
    {
        $user = Auth::user();
        abort_unless($user !== null, 401);

        $isPlatformOwner = $this->administration->isPlatformOwner($user);
        $actorTenantId = $user->currentBranch !== null
            ? $user->currentBranch->tenant_id
            : $user->defaultBranch()?->tenant_id;

        $roles = Role::withCount('users')
            ->when(! $isPlatformOwner, function ($query) use ($actorTenantId): void {
                $query->where('scope_type', '!=', RoleScope::Global->value)
                    ->where('name', '!=', 'Global Admin')
                    ->where(function ($inner) use ($actorTenantId): void {
                        $inner->whereNull('tenant_id');
                        if ($actorTenantId !== null) {
                            $inner->orWhere('tenant_id', $actorTenantId);
                        }
                    });
            })
            ->get()
            ->map(function (Role $role) {
                return [
                    'id' => $role->id,
                    'name' => $role->name,
                    'scope_type' => $role->getAttribute('scope_type') ?? RoleScope::Branch->value,
                    'tenant_id' => $role->getAttribute('tenant_id'),
                    'permissions' => $role->permissions->pluck('name'),
                    'users_count' => $role->users_count,
                    'is_system' => (bool) ($role->getAttribute('is_system') ?? false) || $role->name === 'Global Admin',
                ];
            });

        $permissions = Permission::query()
            ->when(! $isPlatformOwner, fn ($query) => $query->where('name', 'not like', 'platform.%'))
            ->get()
            ->map(function (Permission $permission) {
                $parts = explode('.', $permission->name);

                return [
                    'name' => $permission->name,
                    'group' => $parts[0],
                    'action' => $parts[1] ?? '',
                ];
            })->groupBy('group');

        return Inertia::render('admin/roles/Index', [
            'roles' => $roles,
            'permissions' => $permissions,
        ]);
    }

    public function store(StoreRoleRequest $request): RedirectResponse
    {
        $actor = Auth::user();
        abort_unless($actor !== null, 401);

        /** @var array{name: string, scope_type?: string, permissions: array<int, string>} $validated */
        $validated = $request->validated();
        $permissions = $this->filterAssignablePermissions($validated['permissions'], $actor);

        $isPlatformOwner = $this->administration->isPlatformOwner($actor);
        $scopeType = $validated['scope_type'] ?? RoleScope::Branch->value;
        $tenantId = $isPlatformOwner
            ? null
            : ($actor->currentBranch !== null ? $actor->currentBranch->tenant_id : $actor->defaultBranch()?->tenant_id);

        $role = Role::create([
            'name' => $validated['name'],
            'guard_name' => 'web',
            'scope_type' => $scopeType,
            'tenant_id' => $tenantId,
            'is_system' => false,
        ]);

        $role->syncPermissions($permissions);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Role created successfully.']);

        return redirect()->route('admin.roles.index');
    }

    public function update(UpdateRoleRequest $request, Role $role): RedirectResponse
    {
        $actor = Auth::user();
        abort_unless($actor !== null, 401);

        $this->ensureRoleInActorsTenant($actor, $role);

        if ($role->name === 'Global Admin' || (! $this->administration->isPlatformOwner($actor) && (bool) ($role->getAttribute('is_system') ?? false))) {
            return back()->withErrors(['name' => 'System roles cannot be modified directly.']);
        }

        if (! $this->administration->isPlatformOwner($actor) && $role->getAttribute('scope_type') === RoleScope::Global->value) {
            abort(403);
        }

        /** @var array{name?: string, permissions: array<int, string>} $validated */
        $validated = $request->validated();
        $permissions = $this->filterAssignablePermissions($validated['permissions'], $actor);

        if (isset($validated['name'])) {
            $role->update(['name' => $validated['name']]);
        }

        $role->syncPermissions($permissions);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Role updated successfully.']);

        return redirect()->route('admin.roles.index');
    }

    public function destroy(Role $role): RedirectResponse
    {
        $actor = Auth::user();
        abort_unless($actor !== null, 401);

        $this->ensureRoleInActorsTenant($actor, $role);

        if ($role->name === 'Global Admin' || (! $this->administration->isPlatformOwner($actor) && (bool) ($role->getAttribute('is_system') ?? false))) {
            return back()->withErrors(['name' => 'System roles cannot be deleted.']);
        }

        if (! $this->administration->isPlatformOwner($actor) && $role->getAttribute('scope_type') === RoleScope::Global->value) {
            abort(403);
        }

        if ($role->users()->count() > 0) {
            return back()->withErrors(['name' => 'Cannot delete a role that has users assigned. Remove all users from this role first.']);
        }

        $role->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Role deleted successfully.']);

        return redirect()->route('admin.roles.index');
    }

    public function cloneRole(Request $request, Role $role): RedirectResponse
    {
        $actor = Auth::user();
        abort_unless($actor !== null, 401);

        $this->ensureRoleInActorsTenant($actor, $role);

        $isPlatformOwner = $this->administration->isPlatformOwner($actor);

        if (! $isPlatformOwner && $role->getAttribute('scope_type') === RoleScope::Global->value) {
            abort(403);
        }

        /** @var array{name: string} $validated */
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:roles,name'],
        ]);

        $tenantId = $isPlatformOwner
            ? null
            : ($actor->currentBranch !== null ? $actor->currentBranch->tenant_id : $actor->defaultBranch()?->tenant_id);

        $rawScope = $role->getAttribute('scope_type');
        $scopeType = is_string($rawScope) ? $rawScope : RoleScope::Branch->value;

        $cloned = Role::create([
            'name' => $validated['name'],
            'guard_name' => 'web',
            'scope_type' => $scopeType,
            'tenant_id' => $tenantId,
            'is_system' => false,
        ]);

        $permissions = $role->permissions
            ->map(fn (Permission $permission): string => $permission->name)
            ->filter(fn (string $name): bool => $isPlatformOwner || ! str_starts_with($name, 'platform.'))
            ->values()
            ->all();

        $cloned->syncPermissions($permissions);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Role cloned successfully.']);

        return redirect()->route('admin.roles.index');
    }

    /**
     * Roles defined by another tenant must not be readable or mutable here:
     * return 404 so their existence is not confirmed.
     */
    private function ensureRoleInActorsTenant(User $actor, Role $role): void
    {
        if ($this->administration->isPlatformOwner($actor)) {
            return;
        }

        $tenantId = $actor->currentBranch?->tenant_id ?? $actor->defaultBranch()?->tenant_id;
        $roleTenantId = $role->getAttribute('tenant_id');

        abort_unless(
            $roleTenantId === null
            || ($tenantId !== null && (int) $roleTenantId === (int) $tenantId),
            404,
        );
    }

    /**
     * @param  array<int, string>  $permissions
     * @return array<int, string>
     */
    private function filterAssignablePermissions(array $permissions, User $actor): array
    {
        if ($this->administration->isPlatformOwner($actor)) {
            return $permissions;
        }

        return array_values(array_filter(
            $permissions,
            fn (mixed $name): bool => is_string($name) && ! str_starts_with($name, 'platform.'),
        ));
    }
}
