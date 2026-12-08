<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Platform\SupportAccessService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Activitylog\Models\Activity;

/**
 * Tenant-facing view of platform support access. Tenant administrators see
 * exactly when platform staff opened or revoked access to their account, and
 * nothing from any other tenant. The rows live in the tenant-scoped activity
 * trail, never in the platform console tables, and the read is narrowed to
 * the acting tenant explicitly.
 */
class TenantPlatformAccessController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        abort_unless($user instanceof User && $user->can('audit.view'), 403);

        $tenantId = $this->actorTenantId($user);

        $events = Activity::query()
            ->when($tenantId !== null, fn ($query) => $query->where('tenant_id', $tenantId))
            ->where('log_name', SupportAccessService::TENANT_LOG_NAME)
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (Activity $activity): array => [
                'id' => $activity->id,
                'description' => $activity->description,
                'event' => $activity->event,
                'properties' => $activity->properties?->toArray() ?? [],
                'created_at' => $activity->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        return Inertia::render('audit/PlatformAccess', [
            'events' => $tenantId === null ? [] : $events,
        ]);
    }

    private function actorTenantId(?User $user): ?int
    {
        if ($user === null) {
            return null;
        }

        $branch = $user->is_global_admin
            ? ($user->currentBranch ?? $user->defaultBranch())
            : ($user->defaultBranch() ?? $user->currentBranch);

        if ($branch === null) {
            return null;
        }

        return $branch->tenant_id;
    }
}
