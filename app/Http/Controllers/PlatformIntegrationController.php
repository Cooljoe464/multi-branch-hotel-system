<?php

namespace App\Http\Controllers;

use App\Models\EdgeAgent;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Platform integrations surface: the fleet of on-premises edge agents
 * across every tenant, plus the runtime version they should speak. Read-only
 * for the platform area; issuing or revoking agents stays in the hotel-level
 * settings surface for now.
 */
class PlatformIntegrationController extends Controller
{
    private const STALE_AFTER_MINUTES = 5;

    public function index(Request $request): Response
    {
        $this->ensurePlatformAccess($request);

        $agents = EdgeAgent::query()
            ->with(['tenant:id,name', 'branch:id,name'])
            ->orderBy('id')
            ->get()
            ->map(fn (EdgeAgent $agent): array => [
                'id' => $agent->id,
                'name' => $agent->name,
                'agent_id' => $agent->agent_id,
                'status' => $agent->status,
                'protocol_version' => $agent->protocol_version,
                'last_seen_at' => $agent->last_seen_at?->toIso8601String(),
                'is_stale' => $agent->status === EdgeAgent::STATUS_ACTIVE
                    && ($agent->last_seen_at === null || $agent->last_seen_at->lt(now()->subMinutes(self::STALE_AFTER_MINUTES))),
                'tenant_id' => $agent->tenant_id,
                'tenant_name' => $agent->tenant?->name,
                'branch_id' => $agent->branch_id,
                'branch_name' => $agent->branch?->name,
            ])
            ->values()
            ->all();

        return Inertia::render('platform/Integrations', [
            'agents' => $agents,
            'current_version' => config()->string('edge.current_version'),
        ]);
    }

    private function ensurePlatformAccess(Request $request): void
    {
        abort_unless($request->user()?->can('platform.integrations.view') === true, 403);
    }
}
