<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Queue\TenantQueueWorkerPool;
use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

class ScaleTenantQueueWorkers extends Command
{
    protected $signature = 'queue:tenant-autoscale';

    protected $description = 'Scale tenant queue workers up for ready jobs and stop them when the queue drains';

    public function handle(TenantQueueWorkerPool $workerPool): int
    {
        $maxWorkers = (int) config('queue.tenant_worker_pool.max_workers', 20);
        $pollInterval = (int) config('queue.tenant_worker_pool.poll_interval', 2);

        if ($maxWorkers < 1 || $maxWorkers > 20) {
            $this->error('TENANT_QUEUE_MAX_WORKERS must be between 1 and 20.');

            return self::FAILURE;
        }

        if ($pollInterval < 1 || $pollInterval > 60) {
            $this->error('TENANT_QUEUE_POLL_INTERVAL must be between 1 and 60 seconds.');

            return self::FAILURE;
        }

        $tenantQueueConnection = config('queue.connections.database_tenant');
        $queueNames = array_values(array_filter(array_map(
            'trim',
            explode(',', (string) config('queue.tenant_worker_pool.queues', '')),
        )));

        if (($tenantQueueConnection['driver'] ?? null) !== 'database' || $queueNames === []) {
            $this->error('The tenant worker pool requires a database_tenant connection and at least one configured tenant queue.');

            return self::FAILURE;
        }

        $workers = [];
        $this->info("Tenant queue autoscaler started (maximum {$maxWorkers} workers).");

        try {
            while (true) {
                foreach ($workers as $key => $worker) {
                    if ($worker->isRunning()) {
                        continue;
                    }

                    $exitCode = $worker->getExitCode();
                    if ($exitCode !== 0) {
                        $this->warn("Tenant queue worker exited with code {$exitCode}.");
                    }

                    unset($workers[$key]);
                }

                $readyJobs = $workerPool->readyJobCount($maxWorkers);
                $workersToStart = $workerPool->workersToStart(
                    $readyJobs,
                    count($workers),
                    $maxWorkers,
                );

                for ($index = 0; $index < $workersToStart; $index++) {
                    $worker = new Process([
                        PHP_BINARY,
                        base_path('artisan'),
                        'queue:work',
                        'database_tenant',
                        '--queue='.implode(',', $queueNames),
                        '--sleep=1',
                        '--tries=3',
                        '--timeout=3600',
                        '--stop-when-empty',
                    ], base_path());
                    $worker->setTimeout(null);
                    $worker->start(function (string $type, string $buffer): void {
                        $this->output->write($buffer);
                    });
                    $workers[] = $worker;

                    $this->info(sprintf(
                        'Started tenant queue worker (%d/%d).',
                        count($workers),
                        $maxWorkers,
                    ));
                }

                sleep($pollInterval);
            }
        } finally {
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop(5);
                }
            }
        }
    }
}
