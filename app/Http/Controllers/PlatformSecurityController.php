<?php

namespace App\Http\Controllers;

use App\Models\PlatformAuditEvent;
use App\Services\Platform\PlatformAuditService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Platform security surface: the immutable audit trail of privileged
 * platform actions (approvals, plan assignments, support access, tenant
 * lifecycle). Read-only for the security and compliance officer, with a CSV
 * export for compliance reporting.
 */
class PlatformSecurityController extends Controller
{
    public function __construct(private readonly PlatformAuditService $audit) {}

    public function index(Request $request): Response
    {
        $this->ensurePlatformAccess($request);

        $limit = min(200, max(1, (int) $request->query('limit', 100)));

        $events = $this->audit->events(
            tenantId: $request->filled('tenant_id') ? (int) $request->query('tenant_id') : null,
            action: $request->filled('action') ? (string) $request->query('action') : null,
            area: $request->filled('area') ? (string) $request->query('area') : null,
            limit: $limit,
        );

        return Inertia::render('platform/Security', [
            'events' => $events
                ->map(fn (PlatformAuditEvent $event): array => [
                    'id' => $event->id,
                    'area' => $event->area,
                    'action' => $event->action,
                    'actor_id' => $event->user_id,
                    'actor_email' => $event->user?->email,
                    'tenant_id' => $event->tenant_id,
                    'tenant_name' => $event->tenant?->name,
                    'subject_type' => $event->subject_type,
                    'subject_id' => $event->subject_id,
                    'reason' => $event->reason,
                    'before' => $event->before,
                    'after' => $event->after,
                    'metadata' => $event->metadata,
                    'created_at' => $event->created_at?->toIso8601String(),
                ])
                ->values()
                ->all(),
            'filters' => [
                'tenant_id' => $request->filled('tenant_id') ? (int) $request->query('tenant_id') : null,
                'action' => $request->filled('action') ? (string) $request->query('action') : null,
                'area' => $request->filled('area') ? (string) $request->query('area') : null,
                'limit' => $limit,
            ],
        ]);
    }

    /**
     * Compliance export: the immutable audit trail as CSV, optionally
     * narrowed by tenant and action. The trail itself is never mutated.
     */
    public function export(Request $request): StreamedResponse
    {
        $this->ensureSecurityManager($request);

        $events = $this->audit->events(
            tenantId: $request->filled('tenant_id') ? (int) $request->query('tenant_id') : null,
            action: $request->filled('action') ? (string) $request->query('action') : null,
            area: $request->filled('area') ? (string) $request->query('area') : null,
            limit: 10000,
        );

        return response()->streamDownload(
            function () use ($events): void {
                $handle = fopen('php://output', 'w');
                fputcsv($handle, ['id', 'created_at', 'area', 'action', 'actor_user_id', 'actor_email', 'tenant_id', 'tenant_name', 'subject_type', 'subject_id', 'reason', 'metadata']);
                foreach ($events as $event) {
                    fputcsv($handle, [
                        $event->id,
                        $event->created_at?->toDateTimeString(),
                        $event->area,
                        $event->action,
                        $event->user_id,
                        $event->user?->email,
                        $event->tenant_id,
                        $event->tenant?->name,
                        $event->subject_type,
                        $event->subject_id,
                        $event->reason,
                        json_encode($event->metadata ?? []),
                    ]);
                }
                fclose($handle);
            },
            'platform-audit-trail.csv',
            ['Content-Type' => 'text/csv'],
        );
    }

    private function ensurePlatformAccess(Request $request): void
    {
        abort_unless($request->user()?->can('platform.access.view') === true, 403);
    }

    private function ensureSecurityManager(Request $request): void
    {
        abort_unless($request->user()?->can('platform.security.manage') === true, 403);
    }
}
