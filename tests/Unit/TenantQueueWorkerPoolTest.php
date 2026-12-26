<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Queue\TenantQueueWorkerPool;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TenantQueueWorkerPoolTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.connections.tenant_queue_test' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
            'queue.connections.database_tenant' => [
                'driver' => 'database',
                'connection' => 'tenant_queue_test',
                'table' => 'jobs',
                'retry_after' => 60,
            ],
            'queue.tenant_worker_pool.queues' => 'tenant,notifications,processing',
        ]);
        DB::purge('tenant_queue_test');

        Schema::connection('tenant_queue_test')->create('jobs', function (Blueprint $table): void {
            $table->id();
            $table->string('queue')->index();
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
        });
    }

    public function test_it_counts_ready_and_expired_reserved_tenant_jobs_only(): void
    {
        $now = 1_800_000_000;

        DB::connection('tenant_queue_test')->table('jobs')->insert([
            ['queue' => 'notifications', 'reserved_at' => null, 'available_at' => $now - 1],
            ['queue' => 'tenant', 'reserved_at' => null, 'available_at' => $now + 30],
            ['queue' => 'processing', 'reserved_at' => $now - 5, 'available_at' => $now - 10],
            ['queue' => 'tenant', 'reserved_at' => $now - 61, 'available_at' => $now + 30],
            ['queue' => 'default', 'reserved_at' => null, 'available_at' => $now - 1],
        ]);

        $pool = new TenantQueueWorkerPool;

        $this->assertSame(2, $pool->readyJobCount(20, $now));
    }

    public function test_it_starts_only_workers_needed_for_ready_jobs_and_available_capacity(): void
    {
        $pool = new TenantQueueWorkerPool;

        $this->assertSame(2, $pool->workersToStart(5, 18, 20));
        $this->assertSame(0, $pool->workersToStart(5, 20, 20));
        $this->assertSame(0, $pool->workersToStart(0, 0, 20));
    }
}
