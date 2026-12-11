<?php

namespace App\Services\Platform;

use App\Models\ApprovalRequest;
use App\Models\SupportAccessSession;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Read-only platform health signals for the console dashboard: tenant
 * distribution by lifecycle status, failed queue jobs and queue depth.
 * Deliberately excludes guest data.
 */
class PlatformMetricsService
{
    /** @return array<string, int> */
    public function tenantCountsByStatus(): array
    {
        if (! Schema::hasTable('tenants')) {
            return [];
        }

        return Tenant::query()
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status')
            ->all();
    }

    public function failedJobs(): int
    {
        if (! Schema::hasTable('failed_jobs')) {
            return 0;
        }

        return (int) DB::table('failed_jobs')
            ->where('failed_at', '<=', now())
            ->count();
    }

    public function queueDepth(): int
    {
        if (! Schema::hasTable('jobs')) {
            return 0;
        }

        return (int) DB::table('jobs')
            ->whereNull('reserved_at')
            ->where('available_at', '<=', now()->getTimestamp())
            ->count();
    }

    public function pendingApprovals(): int
    {
        if (! Schema::hasTable('approval_requests')) {
            return 0;
        }

        return (int) ApprovalRequest::query()
            ->where('status', ApprovalRequest::STATUS_PENDING)
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>=', now()))
            ->count();
    }

    public function activeSupportSessions(): int
    {
        if (! Schema::hasTable('support_access_sessions')) {
            return 0;
        }

        return (int) SupportAccessSession::query()
            ->where('status', SupportAccessSession::STATUS_ACTIVE)
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>=', now()))
            ->count();
    }
}
