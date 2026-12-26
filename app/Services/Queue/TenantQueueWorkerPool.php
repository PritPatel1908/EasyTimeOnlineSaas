<?php

declare(strict_types=1);

namespace App\Services\Queue;

use Illuminate\Support\Facades\DB;
use RuntimeException;

class TenantQueueWorkerPool
{
    public function readyJobCount(int $limit, ?int $now = null): int
    {
        $connection = config('queue.connections.database_tenant');
        if (! is_array($connection) || ($connection['driver'] ?? null) !== 'database') {
            throw new RuntimeException('The tenant worker pool only supports the database_tenant queue connection.');
        }

        $queues = array_values(array_filter(array_map(
            'trim',
            explode(',', (string) config('queue.tenant_worker_pool.queues', '')),
        )));
        if ($queues === []) {
            throw new RuntimeException('At least one tenant worker queue must be configured.');
        }

        $retryAfter = (int) ($connection['retry_after'] ?? 0);
        if ($retryAfter < 1) {
            throw new RuntimeException('The database_tenant retry_after setting must be greater than zero.');
        }

        $now ??= time();
        $expiredReservationCutoff = $now - $retryAfter;

        return DB::connection($connection['connection'] ?? null)
            ->table($connection['table'] ?? 'jobs')
            ->whereIn('queue', $queues)
            ->where(function ($query) use ($now, $expiredReservationCutoff): void {
                $query->where(function ($availableJobs) use ($now): void {
                    $availableJobs->whereNull('reserved_at')
                        ->where('available_at', '<=', $now);
                })->orWhere('reserved_at', '<=', $expiredReservationCutoff);
            })
            ->limit(max(1, $limit))
            ->get(['id'])
            ->count();
    }

    public function workersToStart(int $readyJobs, int $activeWorkers, int $maxWorkers): int
    {
        return min(
            max(0, $maxWorkers - $activeWorkers),
            max(0, $readyJobs),
        );
    }
}
