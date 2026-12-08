<?php

namespace App\Http\Controllers;

use App\Models\Room;
use App\Services\AnalyticsService;
use App\Services\Navigation\NavigationBuilder;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user !== null, 401);

        if ($user->branch_id === null && ($user->is_global_admin || $user->hasAnyPermission([
            'platform.access.view',
            'platform.catalog.view',
            'platform.tenants.view',
            'platform.billing.manage',
            'platform.reports.view',
            'platform.integrations.view',
            'platform.security.view',
        ]))) {
            return redirect(app(NavigationBuilder::class)->homeFor($user));
        }

        $branch = $user->currentBranch;
        abort_unless($branch !== null, 403, 'No branch context set.');

        $analytics = (new AnalyticsService)->forBranch($branch);

        $daysInput = $request->input('days');
        $days = is_numeric($daysInput) ? (int) $daysInput : 30;

        $startDateInput = $request->string('start_date')->value();
        $endDateInput = $request->string('end_date')->value();
        $startDate = $startDateInput !== '' ? $startDateInput : null;
        $endDate = $endDateInput !== '' ? $endDateInput : null;

        if ($startDate && $endDate) {
            $days = (int) Carbon::parse($startDate)->diffInDays(Carbon::parse($endDate));
        }

        $kpi = $analytics->getKpiSummary(null, $days, $startDate, $endDate);

        $canFinancials = $user->can('analytics.view') || $user->can('reports.view');
        $canRooms = $user->can('rooms.view');

        if (! $canFinancials) {
            unset($kpi['adr'], $kpi['revpar'], $kpi['revenue_7d'], $kpi['revenue_30d'], $kpi['room_type_performance']);
        }

        $props = [
            'kpi' => $kpi,
            'branch' => $branch,
            'days' => $days,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'can' => [
                'financials' => $canFinancials,
                'rooms' => $canRooms,
            ],
        ];

        if ($canRooms) {
            $roomStatusCounts = Room::forBranch($branch->id)
                ->active()
                ->select('status', \DB::raw('count(*) as count'))
                ->groupBy('status')
                ->pluck('count', 'status')
                ->toArray();

            $props['roomStatusCounts'] = [
                'available' => $roomStatusCounts['available'] ?? 0,
                'occupied' => $roomStatusCounts['occupied'] ?? 0,
                'dirty' => $roomStatusCounts['dirty'] ?? 0,
                'out_of_order' => $roomStatusCounts['out_of_order'] ?? 0,
            ];
        }

        return Inertia::render('Dashboard', $props);
    }
}
