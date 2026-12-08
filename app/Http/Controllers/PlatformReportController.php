<?php

namespace App\Http\Controllers;

use App\Services\Platform\PlatformReportService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Platform reports surface: recurring revenue, plan mix, receivables and
 * metered usage across the whole platform. Aggregates only, never guest
 * identity or guest financial data.
 */
class PlatformReportController extends Controller
{
    public function __construct(private readonly PlatformReportService $reports) {}

    public function index(Request $request): Response
    {
        $this->ensureReportViewer($request);

        return Inertia::render('platform/Reports', [
            'summary' => $this->reports->summary(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $this->ensureReportExporter($request);

        $summary = $this->reports->summary();

        return response()->streamDownload(
            function () use ($summary): void {
                $handle = fopen('php://output', 'w');

                fputcsv($handle, ['section', 'label', 'value']);
                fputcsv($handle, ['meta', 'generated_at', $summary['generated_at']]);

                foreach ($summary['tenants_by_status'] as $status => $count) {
                    fputcsv($handle, ['tenants_by_status', $status, $count]);
                }

                foreach ($summary['subscriptions_by_status'] as $status => $count) {
                    fputcsv($handle, ['subscriptions_by_status', $status, $count]);
                }

                foreach ($summary['plan_mix'] as $row) {
                    fputcsv($handle, ['plan_mix', $row['plan'], $row['active']]);
                }

                foreach ($summary['mrr'] as $row) {
                    fputcsv($handle, ['mrr', $row['currency'], $row['amount_minor']]);
                }

                fputcsv($handle, ['receivables', 'count', $summary['receivables']['count']]);
                fputcsv($handle, ['receivables', 'overdue_count', $summary['receivables']['overdue_count']]);
                fputcsv($handle, ['receivables', 'total_minor', $summary['receivables']['total_minor']]);
                fputcsv($handle, ['receivables', 'overdue_minor', $summary['receivables']['overdue_minor']]);

                foreach ($summary['usage_30_days'] as $row) {
                    fputcsv($handle, ['usage_30_days', $row['metric'], $row['total']]);
                }

                fputcsv($handle, ['ops', 'pending_approvals', $summary['pending_approvals']]);
                fputcsv($handle, ['ops', 'active_support_sessions', $summary['active_support_sessions']]);

                fclose($handle);
            },
            'platform-revenue-report.csv',
            ['Content-Type' => 'text/csv'],
        );
    }

    private function ensureReportViewer(Request $request): void
    {
        abort_unless($request->user()?->can('platform.reports.view') === true, 403);
    }

    private function ensureReportExporter(Request $request): void
    {
        abort_unless($request->user()?->can('platform.reports.export') === true, 403);
    }
}
