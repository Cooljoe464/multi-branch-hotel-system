<?php

namespace App\Http\Middleware;

use App\Models\Branch;
use App\Models\User;
use App\Support\TenantDatabaseContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetBranchContext
{
    private const SESSION_KEY = 'branch_id';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            $response = $next($request);
            if (! $response instanceof Response) {
                abort(500);
            }

            return $response;
        }

        $response = app(TenantDatabaseContext::class)->run($user->id, null, function () use ($request, $next, $user): Response {
            $branch = $this->resolveBranch($request, $user);

            if ($branch) {
                app(TenantDatabaseContext::class)->setBranchId($branch->id);
                app(TenantDatabaseContext::class)->setTenantId($branch->tenant_id);
                $this->setBranch($request, $branch);
                $user->applyScopedRoles($branch->tenant_id, $branch->id);
            } else {
                $user->applyScopedRoles(null, null);
            }

            $response = $next($request);
            if (! $response instanceof Response) {
                abort(500);
            }

            return $response;
        }, isGlobalAdmin: (bool) ($user->is_global_admin ?? false));

        if (! $response instanceof Response) {
            abort(500);
        }

        return $response;
    }

    private function resolveBranch(Request $request, ?User $user): ?Branch
    {
        if (! $user) {
            return null;
        }

        $requestedBranchId = $request->input('branch_id') ?? $request->route('branch');

        if (is_numeric($requestedBranchId)) {
            $branchId = (int) $requestedBranchId;
            if ($this->isValidBranchForUser($user, $branchId)) {
                return Branch::findOrFail($branchId);
            }
        }

        $sessionBranchId = session(self::SESSION_KEY);

        if (is_numeric($sessionBranchId)) {
            $branchId = (int) $sessionBranchId;
            if ($this->isValidBranchForUser($user, $branchId)) {
                return Branch::find($branchId);
            }
        }

        return $this->getDefaultBranch($user);
    }

    private function getDefaultBranch(User $user): ?Branch
    {
        $defaultBranch = $user->defaultBranch();

        if ($defaultBranch) {
            return $defaultBranch;
        }

        return Branch::where('is_active', true)
            ->whereIn('id', $user->branches()->pluck('branches.id'))
            ->first();
    }

    private function isValidBranchForUser(User $user, int $branchId): bool
    {
        if ($user->is_global_admin) {
            return Branch::where('id', $branchId)->where('is_active', true)->exists();
        }

        return $user->branches()
            ->where('branches.id', $branchId)
            ->where('branches.is_active', true)
            ->exists();
    }

    private function setBranch(Request $request, Branch $branch): void
    {
        session([self::SESSION_KEY => $branch->id]);

        $request->merge(['_branch' => $branch]);
    }
}
