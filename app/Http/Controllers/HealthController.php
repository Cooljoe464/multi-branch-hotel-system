<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;

class HealthController extends Controller
{
    public function live(): JsonResponse
    {
        return response()->json(['status' => 'ok']);
    }

    public function ready(): JsonResponse
    {
        $checks = [
            'database' => $this->checkDatabase(),
            'redis' => $this->checkRedis(),
            'queue' => $this->checkQueue(),
            'replica' => $this->checkReplica(),
            // Informational only: a fresh environment has no backups
            // yet and must still pass the deploy gate.
            'backups' => $this->checkBackups(),
        ];

        $healthy = collect($checks)->except('backups')->every(fn ($check) => $check['ok']);

        return response()->json(['status' => $healthy ? 'ready' : 'degraded', 'checks' => $checks], $healthy ? 200 : 503);
    }

    public function queues(): JsonResponse
    {
        return response()->json([
            'failed_jobs' => $this->failedJobCount(),
            'failed_growth_note' => 'Alert when this grows between scrapes.',
        ]);
    }

    /**
     * @return array{ok: bool, latency_ms: int|null}
     */
    private function checkDatabase(): array
    {
        try {
            $start = microtime(true);
            DB::select('select 1');
            $latency = (int) ((microtime(true) - $start) * 1000);

            return ['ok' => true, 'latency_ms' => $latency];
        } catch (\Throwable) {
            return ['ok' => false, 'latency_ms' => null];
        }
    }

    /**
     * @return array{ok: bool, latency_ms: int|null}
     */
    private function checkRedis(): array
    {
        try {
            $start = microtime(true);
            Redis::ping();
            $latency = (int) ((microtime(true) - $start) * 1000);

            return ['ok' => true, 'latency_ms' => $latency];
        } catch (\Throwable) {
            return ['ok' => false, 'latency_ms' => null];
        }
    }

    /**
     * @return array{ok: bool, failed_jobs: int}
     */
    private function checkQueue(): array
    {
        $failed = $this->failedJobCount();
        $configured = config('health.failed_jobs_threshold');
        $threshold = is_int($configured) ? $configured : 100;

        return ['ok' => $failed < $threshold, 'failed_jobs' => $failed];
    }

    /**
     * Replica replay lag. A replica mirroring the primary connection
     * means single-node: nothing to lag behind. A separately
     * configured but unreachable replica degrades readiness.
     *
     * @return array{ok: bool, lag_seconds: float|null}
     */
    private function checkReplica(): array
    {
        $default = config('database.default');
        $connection = is_string($default) && $default !== '' ? $default : 'pgsql';
        $primary = config("database.connections.{$connection}");
        $replica = config('database.connections.replica');

        if (is_array($primary) && is_array($replica)
            && ($replica['host'] ?? null) === ($primary['host'] ?? null)
            && ($replica['port'] ?? null) === ($primary['port'] ?? null)
            && ($replica['database'] ?? null) === ($primary['database'] ?? null)
        ) {
            return ['ok' => true, 'lag_seconds' => null];
        }

        try {
            $row = DB::connection('replica')->selectOne(
                'select extract(epoch from (now() - pg_last_xact_replay_timestamp())) as lag'
            );

            $lag = is_object($row) ? ($row->lag ?? null) : null;

            if (! is_numeric($lag)) {
                return ['ok' => true, 'lag_seconds' => null];
            }

            return ['ok' => (float) $lag <= 60, 'lag_seconds' => round((float) $lag, 1)];
        } catch (\Throwable) {
            return ['ok' => false, 'lag_seconds' => null];
        }
    }

    /**
     * A backup younger than 26h must exist on R2, otherwise the next
     * nightly job is already broken. The object key is never returned:
     * /readyz is public and the listing is cached so unauthenticated
     * callers cannot turn the endpoint into a bucket-listing amplifier.
     *
     * @return array{ok: bool}
     */
    private function checkBackups(): array
    {
        try {
            $fresh = Cache::remember(
                'health:backups-fresh',
                now()->addMinutes(5),
                fn (): bool => $this->backupsAreFresh(),
            );
        } catch (\Throwable) {
            $fresh = $this->backupsAreFresh();
        }

        return ['ok' => $fresh];
    }

    private function backupsAreFresh(): bool
    {
        try {
            $files = collect(Storage::disk('r2')->allFiles('/'))
                ->filter(fn (string $file): bool => str_ends_with($file, '.zip'))
                ->sort()
                ->values();

            if ($files->isEmpty()) {
                return false;
            }

            return time() - Storage::disk('r2')->lastModified((string) $files->last()) < 26 * 3600;
        } catch (\Throwable) {
            return false;
        }
    }

    private function failedJobCount(): int
    {
        try {
            return (int) DB::table('failed_jobs')->count();
        } catch (\Throwable) {
            return 0;
        }
    }
}
