<?php

namespace App\Http\Controllers;

use App\Services\Navigation\NavigationBuilder;
use App\Services\Platform\PlatformMetricsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Platform control-plane console: dashboard and health tiles for the
 * platform owner. Guarded by the platform permission middleware, never by
 * the tenant-wide global admin flag alone.
 */
class PlatformConsoleController extends Controller
{
    public function __construct(private readonly PlatformMetricsService $metrics) {}

    public function enter(Request $request): RedirectResponse
    {
        $this->ensurePlatformOwner($request);

        $request->session()->put(NavigationBuilder::PLATFORM_CONSOLE_SESSION_KEY, true);

        return redirect()->route('platform.dashboard');
    }

    public function exit(Request $request): RedirectResponse
    {
        $this->ensurePlatformOwner($request);

        $request->session()->forget(NavigationBuilder::PLATFORM_CONSOLE_SESSION_KEY);

        return redirect()->route('dashboard');
    }

    public function dashboard(Request $request): Response
    {
        $this->ensurePlatformAccess($request);

        $tenantCounts = $this->metrics->tenantCountsByStatus();

        return Inertia::render('platform/Dashboard', [
            'tenantCounts' => $tenantCounts,
            'failedJobs' => $this->metrics->failedJobs(),
            'queueDepth' => $this->metrics->queueDepth(),
            'pendingApprovals' => $this->metrics->pendingApprovals(),
            'supportSessions' => $this->metrics->activeSupportSessions(),
        ]);
    }

    public function health(Request $request): Response
    {
        $this->ensurePlatformAccess($request);

        return Inertia::render('platform/Health', [
            'failedJobs' => $this->metrics->failedJobs(),
            'queueDepth' => $this->metrics->queueDepth(),
        ]);
    }

    private function ensurePlatformOwner(Request $request): void
    {
        abort_unless($request->user()?->is_global_admin === true, 403);
    }

    private function ensurePlatformAccess(Request $request): void
    {
        abort_unless($request->user()?->can('platform.access.view') === true, 403);
    }
}
