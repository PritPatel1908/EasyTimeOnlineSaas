<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Tenant\OutDutyApplication;
use App\Jobs\Tenant\ApplyOutDutyApplication;
use App\Jobs\Tenant\CreateOutDutyApplicationApprovals;
use App\Jobs\Tenant\ProcessPendingLogsBatch;
use App\Jobs\Tenant\SendApplicationStatusEmails;
use App\Http\Requests\Tenant\StoreOutDutyApplicationRequest;
use App\Services\Tenant\OutDutyApplicationWorkflow;
use App\Services\Tenant\PendingApprovalQuery;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TenantOutDutyApplicationModuleTest extends TestCase
{
    public function test_application_stores_date_range_and_relates_employees_through_pivot(): void
    {
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->softDeletes();
        });

        $applicationMigration = require base_path(
            'database/migrations/tenant/2026_12_20_000000_create_out_duty_applications_table.php',
        );
        $pivotMigration = require base_path(
            'database/migrations/tenant/2026_12_20_000001_create_out_duty_application_users_table.php',
        );
        $applicationMigration->up();
        $pivotMigration->up();

        DB::table('users')->insert([
            ['id' => 101, 'name' => 'Employee One'],
            ['id' => 102, 'name' => 'Employee Two'],
        ]);
        DB::table('out_duty_applications')->insert([
            'id' => 1,
            'od_start_date_time' => '2026-12-20 09:00:00',
            'od_end_date_time' => '2026-12-20 17:00:00',
            'reason' => 'Client visit',
        ]);
        DB::table('out_duty_application_users')->insert([
            ['out_duty_application_id' => 1, 'user_id' => 101],
            ['out_duty_application_id' => 1, 'user_id' => 102],
        ]);

        $application = OutDutyApplication::with('Users')->findOrFail(1);

        $this->assertSame('out_duty_applications', $application->getTable());
        $this->assertSame('datetime', $application->getCasts()['od_start_date_time']);
        $this->assertSame('datetime', $application->getCasts()['od_end_date_time']);
        $this->assertSame([
            'employee_codes',
            'od_start_date_time',
            'od_end_date_time',
            'reason',
            'approval_status',
        ], OutDutyApplication::IMPORT_EXPORT_COLUMNS);
        $this->assertSame(['Employee One', 'Employee Two'], $application->Users->pluck('name')->all());
        $this->assertSame('Client visit', $application->reason);
        $this->assertTrue(method_exists($application, 'approval_status'));
    }

    public function test_create_dispatches_approval_for_employees_od_flow(): void
    {
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code')->nullable();
            $table->unsignedBigInteger('od_approval_flow_id')->nullable();
            $table->softDeletes();
        });
        Schema::create('approval_flows', function (Blueprint $table): void {
            $table->id();
            $table->string('approval_flow_code');
            $table->softDeletes();
        });
        Schema::create('approval_flow_details', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('approval_flow_id');
            $table->unsignedInteger('level');
        });
        Schema::create('approval_statuses', function (Blueprint $table): void {
            $table->id();
            $table->morphs('approvable');
            $table->string('approval_status');
            $table->unsignedBigInteger('approval_flow_id');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });
        Schema::create('approval_status_details', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('approval_status_id');
            $table->unsignedBigInteger('approval_flow_detail_id');
            $table->unsignedInteger('level');
            $table->string('approval_status');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        $applicationMigration = require base_path(
            'database/migrations/tenant/2026_12_20_000000_create_out_duty_applications_table.php',
        );
        $pivotMigration = require base_path(
            'database/migrations/tenant/2026_12_20_000001_create_out_duty_application_users_table.php',
        );
        $applicationMigration->up();
        $pivotMigration->up();

        DB::table('approval_flows')->insert(['id' => 10, 'approval_flow_code' => 'OD Flow']);
        DB::table('approval_flow_details')->insert([
            'id' => 20,
            'approval_flow_id' => 10,
            'level' => 1,
        ]);
        DB::table('users')->insert([
            ['id' => 101, 'name' => 'Employee One', 'code' => 'E001', 'od_approval_flow_id' => 10],
            ['id' => 102, 'name' => 'Employee Two', 'code' => 'E002', 'od_approval_flow_id' => 10],
        ]);

        Bus::fake();
        $application = app(OutDutyApplicationWorkflow::class)->create([
            'od_start_date_time' => '2026-12-20 09:00:00',
            'od_end_date_time' => '2026-12-20 17:00:00',
            'reason' => 'Client visit',
        ], [101, 102], 101);

        Bus::assertDispatched(CreateOutDutyApplicationApprovals::class, static fn ($job): bool => (
            $job->applicationId === (int) $application->id
            && $job->approvalFlowIds === [10]
            && $job->actorId === 101
        ));

        (new CreateOutDutyApplicationApprovals((int) $application->id, [10], 101))->handle();

        Bus::assertDispatched(SendApplicationStatusEmails::class, static fn ($job): bool => (
            $job->applicationClass === OutDutyApplication::class
            && $job->applicationId === (int) $application->id
            && $job->action === 'initial'
        ));
        $this->assertContains(OutDutyApplication::class, PendingApprovalQuery::APPROVABLE_TYPES);
        $this->assertDatabaseHas('approval_statuses', [
            'approvable_id' => $application->id,
            'approvable_type' => OutDutyApplication::class,
            'approval_status' => 'pending',
            'approval_flow_id' => 10,
        ]);
        $this->assertDatabaseHas('approval_status_details', [
            'approval_status_id' => DB::table('approval_statuses')
                ->where('approvable_id', $application->id)
                ->where('approvable_type', OutDutyApplication::class)
                ->value('id'),
            'approval_flow_detail_id' => 20,
            'level' => 1,
            'approval_status' => 'pending',
        ]);
    }

    public function test_approved_application_creates_start_in_and_end_out_punches_for_each_employee(): void
    {
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code')->nullable();
            $table->softDeletes();
        });
        Schema::create('attendance_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('referance_type')->nullable();
            $table->unsignedBigInteger('referance_id')->nullable();
            $table->string('user_code')->nullable();
            $table->dateTime('datetime')->nullable();
            $table->tinyInteger('punch_type')->nullable();
            $table->boolean('is_out')->default(false);
            $table->boolean('is_calculated')->default(false);
            $table->boolean('is_staged')->default(false);
            $table->boolean('is_manual')->default(false);
            $table->boolean('is_ignored')->default(false);
            $table->boolean('is_locked')->default(false);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('approval_statuses', function (Blueprint $table): void {
            $table->id();
            $table->morphs('approvable');
            $table->string('approval_status');
        });

        $applicationMigration = require base_path(
            'database/migrations/tenant/2026_12_20_000000_create_out_duty_applications_table.php',
        );
        $pivotMigration = require base_path(
            'database/migrations/tenant/2026_12_20_000001_create_out_duty_application_users_table.php',
        );
        $applicationMigration->up();
        $pivotMigration->up();

        DB::table('users')->insert([
            ['id' => 101, 'name' => 'Employee One', 'code' => 'E001'],
            ['id' => 102, 'name' => 'Employee Two', 'code' => 'E002'],
        ]);
        DB::table('out_duty_applications')->insert([
            'id' => 1,
            'od_start_date_time' => '2026-12-20 23:00:00',
            'od_end_date_time' => '2026-12-21 01:00:00',
            'reason' => 'Client visit',
        ]);
        DB::table('out_duty_application_users')->insert([
            ['out_duty_application_id' => 1, 'user_id' => 101],
            ['out_duty_application_id' => 1, 'user_id' => 102],
        ]);
        DB::table('approval_statuses')->insert([
            'approvable_id' => 1,
            'approvable_type' => OutDutyApplication::class,
            'approval_status' => 'approved',
        ]);

        Bus::fake();
        (new ApplyOutDutyApplication(1))->handle();

        $this->assertDatabaseCount('attendance_logs', 4);
        $this->assertDatabaseHas('attendance_logs', [
            'user_id' => 101,
            'referance_type' => 'out_duty_application_start',
            'referance_id' => 1,
            'datetime' => '2026-12-20 23:00:00',
            'punch_type' => 1,
            'is_out' => false,
            'is_manual' => true,
        ]);
        $this->assertDatabaseHas('attendance_logs', [
            'user_id' => 101,
            'referance_type' => 'out_duty_application_end',
            'referance_id' => 1,
            'datetime' => '2026-12-21 01:00:00',
            'punch_type' => 2,
            'is_out' => true,
            'is_manual' => true,
        ]);
        Bus::assertDispatched(ProcessPendingLogsBatch::class);
    }

    public function test_validation_rejects_an_end_time_before_the_start_time(): void
    {
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
        });
        DB::table('users')->insert(['id' => 101]);

        $validator = Validator::make([
            'users' => [101],
            'od_start_date_time' => '2026-12-20T17:00',
            'od_end_date_time' => '2026-12-20T09:00',
            'reason' => 'Client visit',
        ], (new StoreOutDutyApplicationRequest)->rules());

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('od_end_date_time', $validator->errors()->messages());
    }

    public function test_employee_filters_can_replace_explicit_employee_selection(): void
    {
        $request = new StoreOutDutyApplicationRequest;
        $request->merge(['company_ids' => [10]]);
        $validator = Validator::make([], []);
        $request->withValidator($validator);

        $this->assertFalse($validator->fails());

        $request = new StoreOutDutyApplicationRequest;
        $request->merge([]);
        $validator = Validator::make([], []);
        $request->withValidator($validator);

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('users', $validator->errors()->messages());
    }

    public function test_create_rejects_an_overlapping_pending_od_application_for_the_same_employee(): void
    {
        $this->setUpOdConflictSchema();
        $this->seedExistingOdApplication('pending');
        Bus::fake();

        $this->assertOverlappingApplicationIsRejectedWithMessage(
            'One or more selected employees already have a pending OD application that overlaps the selected period.',
        );
    }

    public function test_create_rejects_an_overlapping_approved_od_application_for_the_same_employee(): void
    {
        $this->setUpOdConflictSchema();
        $this->seedExistingOdApplication('approved');
        Bus::fake();

        $this->assertOverlappingApplicationIsRejectedWithMessage(
            'One or more selected employees already have an approved OD application that overlaps the selected period.',
        );
    }

    public function test_create_allows_a_period_starting_when_an_existing_application_ends(): void
    {
        $this->setUpOdConflictSchema();
        $this->seedExistingOdApplication('pending');
        Bus::fake();

        app(OutDutyApplicationWorkflow::class)->create([
            'od_start_date_time' => '2026-12-20T12:00',
            'od_end_date_time' => '2026-12-20T13:00',
            'reason' => 'Adjacent request',
        ], [101], 101);

        $this->assertDatabaseCount('out_duty_applications', 2);
    }

    public function test_update_ignores_its_own_application(): void
    {
        $this->setUpOdConflictSchema();
        $this->seedExistingOdApplication('pending');
        Bus::fake();

        $application = OutDutyApplication::query()->findOrFail(1);
        app(OutDutyApplicationWorkflow::class)->update($application, [
            'od_start_date_time' => '2026-12-20 09:00:00',
            'od_end_date_time' => '2026-12-20 12:00:00',
            'reason' => 'Updated request',
        ], [101], 101);

        $this->assertDatabaseHas('out_duty_applications', [
            'id' => 1,
            'od_start_date_time' => '2026-12-20 09:00:00',
            'od_end_date_time' => '2026-12-20 12:00:00',
        ]);
    }

    private function setUpOdConflictSchema(): void
    {
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code')->nullable();
            $table->unsignedBigInteger('od_approval_flow_id')->nullable();
            $table->softDeletes();
        });
        Schema::create('approval_flows', function (Blueprint $table): void {
            $table->id();
            $table->string('approval_flow_code');
            $table->softDeletes();
        });
        Schema::create('approval_flow_details', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('approval_flow_id');
            $table->unsignedInteger('level');
        });
        Schema::create('approval_statuses', function (Blueprint $table): void {
            $table->id();
            $table->morphs('approvable');
            $table->string('approval_status');
            $table->unsignedBigInteger('approval_flow_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        $applicationMigration = require base_path(
            'database/migrations/tenant/2026_12_20_000000_create_out_duty_applications_table.php',
        );
        $pivotMigration = require base_path(
            'database/migrations/tenant/2026_12_20_000001_create_out_duty_application_users_table.php',
        );
        $applicationMigration->up();
        $pivotMigration->up();

        DB::table('approval_flows')->insert(['id' => 10, 'approval_flow_code' => 'OD Flow']);
        DB::table('approval_flow_details')->insert([
            'id' => 20,
            'approval_flow_id' => 10,
            'level' => 1,
        ]);
        DB::table('users')->insert([
            ['id' => 101, 'name' => 'Employee One', 'code' => 'E001', 'od_approval_flow_id' => 10],
            ['id' => 102, 'name' => 'Employee Two', 'code' => 'E002', 'od_approval_flow_id' => 10],
        ]);
    }

    private function seedExistingOdApplication(string $status): void
    {
        DB::table('out_duty_applications')->insert([
            'id' => 1,
            'od_start_date_time' => '2026-12-20 09:00:00',
            'od_end_date_time' => '2026-12-20 12:00:00',
            'reason' => 'Existing request',
        ]);
        DB::table('out_duty_application_users')->insert([
            'out_duty_application_id' => 1,
            'user_id' => 101,
        ]);
        DB::table('approval_statuses')->insert([
            'approvable_id' => 1,
            'approvable_type' => OutDutyApplication::class,
            'approval_status' => $status,
            'approval_flow_id' => 10,
        ]);
    }

    private function assertOverlappingApplicationIsRejectedWithMessage(string $expectedMessage): void
    {
        try {
            app(OutDutyApplicationWorkflow::class)->create([
                'od_start_date_time' => '2026-12-20T11:00',
                'od_end_date_time' => '2026-12-20T13:00',
                'reason' => 'Overlapping request',
            ], [101], 101);

            $this->fail('Expected the overlapping OD application to be rejected.');
        } catch (ValidationException $exception) {
            $this->assertSame($expectedMessage, $exception->errors()['od_start_date_time'][0] ?? null);
        }
    }
}
