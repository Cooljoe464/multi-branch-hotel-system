<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Models\Branch;
use App\Models\User;
use App\Models\UserRoleAssignment;
use App\Services\UserAdministrationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function __construct(private UserAdministrationService $administration) {}

    public function index(): Response
    {
        $actor = Auth::user();
        abort_unless($actor !== null, 401);

        $users = $this->administration->manageableUsers($actor)->map(function (User $user) {
            return [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'is_global_admin' => $user->is_global_admin,
                'roles' => $user->getRoleNames(),
                'role_assignments' => $user->roleAssignments()->with('role:id,name')->get()->map(fn (UserRoleAssignment $assignment): array => [
                    'role' => $assignment->role->name,
                    'scope_type' => $assignment->scope_type->value,
                    'tenant_id' => $assignment->tenant_id,
                    'branch_id' => $assignment->branch_id,
                ])->values()->all(),
                'current_branch' => $user->currentBranch?->only('id', 'name'),
                'branch_ids' => $user->branches->pluck('id')->values()->all(),
                'default_branch_id' => $user->defaultBranch()?->id,
                'last_login_at' => $user->last_login_at?->toISOString(),
            ];
        });

        $assignableRoleNames = $this->administration->assignableRoleNames($actor);

        return Inertia::render('admin/users/Index', [
            'users' => $users,
            'roles' => Role::query()
                ->whereIn('name', $assignableRoleNames)
                ->pluck('name', 'id'),
            'roleScopes' => Role::query()
                ->whereIn('name', $assignableRoleNames)
                ->pluck('scope_type', 'name'),
            'branches' => $this->administration->assignableBranches($actor)->map(fn (Branch $b) => [
                'id' => $b->id,
                'name' => $b->name,
            ]),
            'canGrantPlatformAdmin' => $this->administration->isPlatformOwner($actor),
        ]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        /** @var array{name: string, email: string, password: string, is_global_admin?: bool, roles: array<int, string>, branch_ids: array<int, int>, default_branch_id: int, role_assignments?: array<int, array{role: string, scope_type?: string, tenant_id?: int|null, branch_id?: int|null}>} $validated */
        $validated = $request->validated();

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'is_global_admin' => (bool) ($validated['is_global_admin'] ?? false),
        ]);

        $user->syncRoles($validated['roles']);

        $branchIds = $validated['branch_ids'];
        $defaultBranchId = $validated['default_branch_id'];

        $pivotData = [];
        foreach ($branchIds as $branchId) {
            $pivotData[$branchId] = [
                'is_default' => $branchId === $defaultBranchId,
            ];
        }
        $user->branches()->sync($pivotData);

        $user->update(['branch_id' => $defaultBranchId]);

        $this->administration->syncUserRoleAssignments(
            $user,
            $validated['roles'],
            $branchIds,
            $validated['role_assignments'] ?? []
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'User created successfully.']);

        return redirect()->route('admin.users.index');
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        /** @var array{name?: string, email?: string, password?: string, is_global_admin?: bool, roles: array<int, string>, branch_ids: array<int, int>, default_branch_id: int, role_assignments?: array<int, array{role: string, scope_type?: string, tenant_id?: int|null, branch_id?: int|null}>} $validated */
        $validated = $request->validated();

        /** @var array<string, mixed> $data */
        $data = collect($validated)->only(['name', 'email', 'is_global_admin'])->all();

        if ($request->filled('password') && isset($validated['password'])) {
            $data['password'] = Hash::make($validated['password']);
        }

        $user->update($data);

        $user->syncRoles($validated['roles']);

        $branchIds = $validated['branch_ids'];
        $defaultBranchId = $validated['default_branch_id'];

        $pivotData = [];
        foreach ($branchIds as $branchId) {
            $pivotData[$branchId] = [
                'is_default' => $branchId === $defaultBranchId,
            ];
        }
        $user->branches()->sync($pivotData);

        $user->update(['branch_id' => $defaultBranchId]);

        $this->administration->syncUserRoleAssignments(
            $user,
            $validated['roles'],
            $branchIds,
            $validated['role_assignments'] ?? []
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'User updated successfully.']);

        return redirect()->route('admin.users.index');
    }

    public function destroy(User $user): RedirectResponse
    {
        if ($user->id === Auth::id()) {
            return back()->withErrors(['name' => 'You cannot delete your own account.']);
        }

        Gate::authorize('delete', $user);

        $user->roleAssignments()->delete();
        $user->branches()->detach();
        $user->syncRoles([]);
        $user->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'User deleted successfully.']);

        return redirect()->route('admin.users.index');
    }
}
