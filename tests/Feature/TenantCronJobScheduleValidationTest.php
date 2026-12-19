<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Controllers\Tenant\SettingsController;
use App\Models\Central\TenantCronJob;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TenantCronJobScheduleValidationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.central.database' => ':memory:']);
        DB::purge('central');
        Schema::connection('central')->create('tenant_cron_jobs', function (Blueprint $table): void {
            $table->id();
            $table->string('tenant_id');
            $table->string('task_key', 64);
            $table->string('name');
            $table->string('schedule_type');
            $table->time('schedule_time');
            $table->unsignedSmallInteger('interval_minutes')->nullable();
            $table->boolean('enabled');
            $table->dateTime('next_run_at');
            $table->dateTime('last_run_at')->nullable();
            $table->string('last_status', 20);
            $table->text('last_error')->nullable();
            $table->timestamps();
        });
    }

    public function test_interval_schedule_does_not_validate_an_irrelevant_schedule_time(): void
    {
        $response = app(SettingsController::class)->storeCronJob($this->tenantRequest([
            'name' => 'Staging Punch Process',
            'task_key' => TenantCronJob::TASK_STAGING_PUNCH_PROCESS,
            'schedule_type' => 'interval',
            'schedule_time' => '12:00 AM',
            'interval_minutes' => '5',
        ]));

        $this->assertSame(url('cronjob'), $response->getTargetUrl());
        $this->assertDatabaseHas('tenant_cron_jobs', [
            'task_key' => TenantCronJob::TASK_STAGING_PUNCH_PROCESS,
            'schedule_type' => 'interval',
            'schedule_time' => '00:00:00',
            'interval_minutes' => 5,
        ], 'central');
    }

    public function test_daily_schedule_still_requires_a_valid_schedule_time(): void
    {
        $this->expectException(ValidationException::class);

        app(SettingsController::class)->storeCronJob($this->tenantRequest([
            'name' => 'Staging Punch Process',
            'task_key' => TenantCronJob::TASK_STAGING_PUNCH_PROCESS,
            'schedule_type' => 'daily',
            'schedule_time' => '12:00 AM',
        ]));
    }

    /**
     * @param array<string, string> $input
     */
    private function tenantRequest(array $input): Request
    {
        $request = Request::create('/tenant-one/cronjob', 'POST', $input);
        $route = new Route('POST', '/{tenant}/cronjob', ['uses' => 'TestController@store']);
        $route->bind($request);
        $request->setRouteResolver(fn (): Route => $route);

        return $request;
    }
}
