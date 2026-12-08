<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Branch;
use App\Models\Guest;

trait EnsuresBranchAccess
{
    protected function ensureBranchAccess(?Branch $branch): void
    {
        if (! $branch) {
            return;
        }

        $user = request()->user();

        if (! $user || ! $user->hasAccessToBranch($branch)) {
            abort(403, 'You do not have access to this property.');
        }
    }

    /**
     * A guest is reachable only by staff of a property in the guest's tenant.
     * Answers 404 so other tenants cannot confirm the profile exists.
     */
    protected function ensureGuestAccess(?Guest $guest): void
    {
        abort_if($guest === null, 404);

        $user = request()->user();

        if ($user?->is_global_admin) {
            return;
        }

        $reachable = $user !== null
            && $guest->tenant_id !== null
            && $user->branches()->where('branches.tenant_id', $guest->tenant_id)->exists();

        abort_unless($reachable, 404);
    }

    protected function ensureSameBranchAccess(int $resourceBranchId, int $userBranchId): void
    {
        $user = request()->user();

        if (! $user || $user->is_global_admin) {
            return;
        }

        if ($resourceBranchId !== $userBranchId) {
            $branch = Branch::find($resourceBranchId);

            if (! $branch || ! $user->hasAccessToBranch($branch)) {
                abort(403, 'You do not have access to this property.');
            }
        }
    }
}
