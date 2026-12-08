<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Room;
use Illuminate\Validation\ValidationException;

class RoomLimitGuard
{
    /**
     * Enforce the plan's room limit for the branch creating the room.
     */
    public function ensureWithinLimit(int $branchId, int $additional = 1, string $field = 'number'): void
    {
        $branch = Branch::query()->find($branchId);

        if ($branch === null) {
            return;
        }

        $current = Room::query()
            ->where('branch_id', $branch->id)
            ->count();

        if (app(EntitlementService::class)->branchLimitExceeded($branch, 'limits.rooms.max', $current, $additional)) {
            throw ValidationException::withMessages([
                $field => 'The plan room limit has been reached. Upgrade the plan to add more rooms.',
            ]);
        }
    }
}
