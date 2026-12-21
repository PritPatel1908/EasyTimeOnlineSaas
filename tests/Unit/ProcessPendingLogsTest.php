<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Attendance\AttCalculator;
use App\Jobs\Tenant\ProcessPendingLogs;
use App\Jobs\Tenant\ProcessPendingLogsBatch;
use App\Jobs\Tenant\ReprocessAttendanceLogs;
use App\Models\Tenant\AbsentRule;
use App\Models\Tenant\Attendance;
use App\Models\Tenant\AttendanceLog;
use App\Models\Tenant\Category;
use App\Models\Tenant\EarlyGoingRule;
use App\Models\Tenant\GeneralConfiguration;
use App\Models\Tenant\HalfDayRule;
use App\Models\Tenant\InOutMuster;
use App\Models\Tenant\LateComingRule;
use App\Models\Tenant\Machine;
use App\Models\Tenant\Shift;
use App\Models\Tenant\StatusMaster;
use App\Models\Tenant\StatusMuster;
use App\Models\Tenant\User;
use Illuminate\Contracts\Database\ModelIdentifier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class ProcessPendingLogsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('in_out_musters2026');
        Schema::dropIfExists('in_out_musters2025');
        Schema::create('users', function ($table): void {
            $table->id();
            $table->softDeletes();
        });
        Schema::create('general_configurations', function ($table): void {
            $table->id();
            $table->string('key')->unique();
            $table->string('value')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('shifts', function ($table): void {
            $table->id();
            $table->time('in_time')->nullable();
            $table->time('out_time')->nullable();
            $table->time('first_half_end_time')->nullable();
            $table->time('second_half_start_time')->nullable();
            $table->time('auto_from')->nullable();
            $table->time('auto_to')->nullable();
            $table->boolean('is_flaxible')->default(false);
            $table->boolean('is_night_shift')->default(false);
            $table->boolean('set_cutoff')->default(false);
            $table->string('cutoff_time', 8)->nullable();
            $table->softDeletes();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->unsignedBigInteger('deleted_by')->nullable();
            $table->timestamps();
        });
        Schema::create('attendance_logs', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_code')->nullable();
            $table->unsignedBigInteger('dms_device_id')->nullable();
            $table->dateTime('datetime')->nullable();
            $table->boolean('is_out')->default(false);
            $table->boolean('is_ignored')->default(false);
            $table->boolean('is_calculated')->default(false);
            $table->boolean('is_staged')->default(false);
            $table->boolean('is_manual')->default(false);
            $table->boolean('debug_me')->default(false);
            $table->boolean('has_error')->default(false);
            $table->boolean('is_locked')->default(false);
            $table->unsignedTinyInteger('status')->default(1);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->unsignedBigInteger('deleted_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('shift_musters', function ($table): void {
            $table->id();
            $table->date('date');
            $table->unsignedBigInteger('user_id');
            $table->boolean('is_locked')->default(false);
            $table->boolean('is_auto')->default(false);
            $table->json('shift')->nullable();
            $table->unsignedBigInteger('calculated_shift')->nullable();
            $table->boolean('is_calculated')->default(false);
            $table->timestamps();
        });
        Schema::create('status_masters', function ($table): void {
            $table->id();
            $table->string('code')->unique();
            $table->string('alias')->nullable();
            $table->string('description')->nullable();
            $table->timestamps();
        });
        Schema::create('status_musters', function ($table): void {
            $table->id();
            $table->date('date');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('status_master_id')->nullable();
            $table->float('day_count');
            $table->unsignedInteger('year');
            $table->boolean('is_locked');
            $table->timestamps();
        });
        Schema::create('week_off_musters', function ($table): void {
            $table->id();
            $table->date('date');
            $table->unsignedBigInteger('user_id');
            $table->unsignedTinyInteger('wo_type');
            $table->boolean('is_locked')->default(false);
        });
        Schema::create('leave_applications', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('leave_type_id')->nullable();
            $table->date('from_date');
            $table->date('to_date');
            $table->boolean('is_only_half')->default(false);
            $table->boolean('is_second_half')->default(false);
            $table->boolean('is_first_half')->default(false);
            $table->softDeletes();
        });
        Schema::create('leave_types', function ($table): void {
            $table->id();
            $table->string('code');
            $table->string('description')->nullable();
            $table->softDeletes();
        });
        Schema::create('leave_application_users', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('leave_application_id');
            $table->unsignedBigInteger('user_id');
            $table->timestamps();
        });
        Schema::create('approval_statuses', function ($table): void {
            $table->id();
            $table->string('approvable_type');
            $table->unsignedBigInteger('approvable_id');
            $table->string('approval_status');
            $table->timestamps();
        });
        Schema::create('coffs', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->date('from_date');
            $table->date('to_date');
            $table->softDeletes();
        });
        Schema::create('coff_applications', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->date('coff_from_date');
            $table->date('coff_to_date');
            $table->boolean('is_half_day')->default(false);
            $table->boolean('is_first_half')->default(false);
            $table->boolean('is_second_half')->default(false);
            $table->string('status');
            $table->softDeletes();
        });
        Schema::create('short_leave_applications', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->date('date');
            $table->tinyInteger('status')->default(1);
            $table->softDeletes();
        });
        Schema::create('process_tags', function ($table): void {
            $table->id();
            $table->string('taggable_type');
            $table->unsignedBigInteger('taggable_id');
            $table->string('name');
            $table->string('color')->nullable();
            $table->string('icon')->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('process_tags');
        Schema::dropIfExists('in_out_musters2026');
        Schema::dropIfExists('in_out_musters2025');
        Schema::dropIfExists('short_leave_applications');
        Schema::dropIfExists('coffs');
        Schema::dropIfExists('coff_applications');
        Schema::dropIfExists('leave_application_users');
        Schema::dropIfExists('leave_applications');
        Schema::dropIfExists('leave_types');
        Schema::dropIfExists('approval_statuses');
        Schema::dropIfExists('attendance_logs');
        Schema::dropIfExists('attendances2025');
        Schema::dropIfExists('attendances2026');
        Schema::dropIfExists('status_musters');
        Schema::dropIfExists('week_off_musters');
        Schema::dropIfExists('status_masters');
        Schema::dropIfExists('shift_musters');
        Schema::dropIfExists('shifts');
        Schema::dropIfExists('general_configurations');
        Schema::dropIfExists('users');

        parent::tearDown();
    }

    public function test_job_serializes_attendance_log_id_without_restoring_tenant_model(): void
    {
        $log = new AttendanceLog;
        $log->setAttribute('id', 42);

        $serializedJob = serialize(new ProcessPendingLogs($log));
        $restoredJob = unserialize($serializedJob);

        $this->assertStringNotContainsString(ModelIdentifier::class, $serializedJob);
        $this->assertSame('42', $restoredJob->uniqueId());
    }

    public function test_late_punch_dispatches_reprocessing_for_the_employee_and_later_logs(): void
    {
        Bus::fake();

        $latePunchId = DB::table('attendance_logs')->insertGetId([
            'user_id' => 7,
            'datetime' => '2026-03-10 08:00:00',
            'is_calculated' => true,
        ]);
        DB::table('attendance_logs')->insert([
            'user_id' => 7,
            'datetime' => '2026-03-12 08:00:00',
            'is_calculated' => true,
        ]);
        DB::table('attendance_logs')->insert([
            'user_id' => 8,
            'datetime' => '2026-03-13 08:00:00',
            'is_calculated' => true,
        ]);

        $log = AttendanceLog::query()->findOrFail($latePunchId);
        $method = new \ReflectionMethod(ProcessPendingLogs::class, 'dispatchChronologicalReprocessingIfNeeded');
        $method->invoke(new ProcessPendingLogs($latePunchId), $log);

        Bus::assertDispatched(ReprocessAttendanceLogs::class, static function (ReprocessAttendanceLogs $job): bool {
            return $job->startDateTime === '2026-03-09 00:00:00'
                && $job->endDateTime === '2026-03-12 08:00:00'
                && $job->employeeIds === [7]
                && $job->connection === 'database_tenant'
                && $job->queue === 'processing';
        });
    }

    public function test_late_punch_does_not_dispatch_reprocessing_when_no_later_calculated_punch_exists(): void
    {
        Bus::fake();

        $punchId = DB::table('attendance_logs')->insertGetId([
            'user_id' => 7,
            'datetime' => '2026-03-10 08:00:00',
            'is_calculated' => true,
        ]);
        DB::table('attendance_logs')->insert([
            'user_id' => 7,
            'datetime' => '2026-03-12 08:00:00',
            'is_calculated' => false,
        ]);

        $log = AttendanceLog::query()->findOrFail($punchId);
        $method = new \ReflectionMethod(ProcessPendingLogs::class, 'dispatchChronologicalReprocessingIfNeeded');
        $method->invoke(new ProcessPendingLogs($punchId), $log);

        Bus::assertNotDispatched(ReprocessAttendanceLogs::class);
    }

    public function test_range_reprocessing_does_not_dispatch_another_chronological_reprocess(): void
    {
        Bus::fake();

        $latePunchId = DB::table('attendance_logs')->insertGetId([
            'user_id' => 7,
            'datetime' => '2026-03-10 08:00:00',
            'is_calculated' => true,
        ]);
        DB::table('attendance_logs')->insert([
            'user_id' => 7,
            'datetime' => '2026-03-12 08:00:00',
            'is_calculated' => true,
        ]);

        $log = AttendanceLog::query()->findOrFail($latePunchId);
        $method = new \ReflectionMethod(ProcessPendingLogs::class, 'dispatchChronologicalReprocessingIfNeeded');
        $method->invoke(
            new ProcessPendingLogs($latePunchId, suppressChronologicalReprocessing: true),
            $log,
        );

        Bus::assertNotDispatched(ReprocessAttendanceLogs::class);
    }

    public function test_manual_punch_before_existing_attendance_reprocesses_through_last_out(): void
    {
        Bus::fake();
        $this->createExistingAttendanceForPunchReprocessing('2026-03-10 09:00:00', '2026-03-10 18:00:00');
        $punchId = DB::table('attendance_logs')->insertGetId([
            'user_id' => 7,
            'datetime' => '2026-03-10 08:30:00',
            'is_manual' => true,
            'is_calculated' => true,
        ]);

        $log = AttendanceLog::query()->findOrFail($punchId);
        $method = new \ReflectionMethod(ProcessPendingLogs::class, 'dispatchChronologicalReprocessingIfNeeded');
        $method->invoke(new ProcessPendingLogs($punchId), $log);

        Bus::assertDispatched(ReprocessAttendanceLogs::class, static function (ReprocessAttendanceLogs $job): bool {
            return $job->startDateTime === '2026-03-10 08:30:00'
                && $job->endDateTime === '2026-03-10 18:00:00'
                && $job->employeeIds === [7];
        });
    }

    public function test_manual_punch_between_existing_attendance_times_reprocesses_from_in_time(): void
    {
        Bus::fake();
        $this->createExistingAttendanceForPunchReprocessing('2026-03-10 09:00:00', '2026-03-10 18:00:00');
        $punchId = DB::table('attendance_logs')->insertGetId([
            'user_id' => 7,
            'datetime' => '2026-03-10 12:00:00',
            'is_manual' => true,
            'is_calculated' => true,
        ]);

        $log = AttendanceLog::query()->findOrFail($punchId);
        $method = new \ReflectionMethod(ProcessPendingLogs::class, 'dispatchChronologicalReprocessingIfNeeded');
        $method->invoke(new ProcessPendingLogs($punchId), $log);

        Bus::assertDispatched(ReprocessAttendanceLogs::class, static function (ReprocessAttendanceLogs $job): bool {
            return $job->startDateTime === '2026-03-10 09:00:00'
                && $job->endDateTime === '2026-03-10 18:00:00'
                && $job->employeeIds === [7];
        });
    }

    public function test_manual_punch_after_existing_attendance_does_not_reprocess_later_punches(): void
    {
        Bus::fake();
        $this->createExistingAttendanceForPunchReprocessing('2026-03-10 09:00:00', '2026-03-10 18:00:00');
        $punchId = DB::table('attendance_logs')->insertGetId([
            'user_id' => 7,
            'datetime' => '2026-03-10 19:00:00',
            'is_manual' => true,
            'is_calculated' => true,
        ]);
        DB::table('attendance_logs')->insert([
            'user_id' => 7,
            'datetime' => '2026-03-12 08:00:00',
            'is_calculated' => true,
        ]);

        $log = AttendanceLog::query()->findOrFail($punchId);
        $method = new \ReflectionMethod(ProcessPendingLogs::class, 'dispatchChronologicalReprocessingIfNeeded');
        $method->invoke(new ProcessPendingLogs($punchId), $log);

        Bus::assertNotDispatched(ReprocessAttendanceLogs::class);
    }

    public function test_debug_attendance_log_does_not_enable_persistent_query_logging(): void
    {
        $connection = DB::connection();
        $connection->disableQueryLog();

        $log = new AttendanceLog;
        $log->setAttribute('debug_me', true);
        new AttCalculator($log);

        $this->assertFalse($connection->logging());
    }

    public function test_direct_processing_skips_logs_with_status_zero_without_changing_them(): void
    {
        $logId = DB::table('attendance_logs')->insertGetId([
            'user_code' => 'DISABLED',
            'datetime' => '2026-03-10 09:00:00',
            'status' => 0,
            'is_calculated' => false,
            'is_staged' => false,
        ]);
        DB::table('process_tags')->insert([
            'taggable_type' => AttendanceLog::class,
            'taggable_id' => $logId,
            'name' => 'Existing tag',
        ]);

        (new ProcessPendingLogs($logId))->handle();

        $log = DB::table('attendance_logs')->where('id', $logId)->first();
        $this->assertSame(0, (int) $log->is_calculated);
        $this->assertSame(0, (int) $log->is_staged);
        $this->assertSame(1, DB::table('process_tags')->where('taggable_id', $logId)->count());
    }

    public function test_pending_batch_skips_logs_with_status_zero(): void
    {
        $logId = DB::table('attendance_logs')->insertGetId([
            'user_code' => 'DISABLED',
            'datetime' => '2026-03-10 09:00:00',
            'status' => 0,
            'is_calculated' => false,
            'is_staged' => false,
        ]);

        (new \App\Jobs\Tenant\ProcessPendingLogsBatch)->handle();

        $log = DB::table('attendance_logs')->where('id', $logId)->first();
        $this->assertSame(0, (int) $log->is_calculated);
        $this->assertSame(0, (int) $log->is_staged);
    }

    public function test_local_log_schedule_does_not_dispatch_when_there_are_no_eligible_pending_logs(): void
    {
        Bus::fake();
        DB::table('attendance_logs')->insert([
            'user_code' => 'DISABLED',
            'datetime' => '2026-03-10 09:00:00',
            'status' => 0,
            'is_calculated' => false,
            'is_staged' => false,
        ]);

        $this->artisan('app:process-log-schedule', ['--local-only' => true])
            ->assertExitCode(0);

        Bus::assertNotDispatched(ProcessPendingLogsBatch::class);
    }

    public function test_local_log_schedule_dispatches_when_pending_punches_exist(): void
    {
        Bus::fake();
        DB::table('attendance_logs')->insert([
            'user_code' => 'PENDING',
            'datetime' => '2026-03-10 09:00:00',
            'is_calculated' => false,
            'is_staged' => false,
        ]);

        $this->artisan('app:process-log-schedule', ['--local-only' => true])
            ->assertExitCode(0);

        Bus::assertDispatched(ProcessPendingLogsBatch::class, static fn (ProcessPendingLogsBatch $job): bool => ! $job->staged);
    }

    public function test_staging_log_schedule_dispatches_staged_punches_to_the_processing_queue(): void
    {
        Bus::fake();
        DB::table('attendance_logs')->insert([
            'user_id' => 1,
            'user_code' => 'STAGED',
            'datetime' => '2026-03-10 09:00:00',
            'is_calculated' => false,
            'is_staged' => true,
        ]);

        $this->artisan('app:process-staging-log-schedule')
            ->assertExitCode(0);

        Bus::assertDispatched(ProcessPendingLogsBatch::class, static fn (ProcessPendingLogsBatch $job): bool => (
            $job->staged
            && $job->connection === 'database_tenant'
            && $job->queue === 'processing'
        ));
    }

    public function test_pending_batch_marks_a_failed_log_and_continues_with_later_logs(): void
    {
        $failedLogId = DB::table('attendance_logs')->insertGetId([
            'user_code' => 'FAILED',
            'datetime' => '2026-03-10 09:00:00',
        ]);
        $nextLogId = DB::table('attendance_logs')->insertGetId([
            'user_code' => 'NEXT',
            'datetime' => '2026-03-10 09:01:00',
        ]);

        $job = new class($failedLogId) extends ProcessPendingLogsBatch
        {
            public function __construct(private int $failedLogId)
            {
                parent::__construct();
            }

            protected function processLog(int $logId): void
            {
                if ($logId === $this->failedLogId) {
                    throw new RuntimeException('Test processing failure');
                }

                AttendanceLog::query()->whereKey($logId)->update(['is_calculated' => true]);
            }
        };
        $job->handle();

        $failedLog = AttendanceLog::query()->findOrFail($failedLogId);
        $nextLog = AttendanceLog::query()->findOrFail($nextLogId);

        $this->assertTrue($failedLog->has_error);
        $this->assertSame(1, DB::table('process_tags')
            ->where('taggable_type', AttendanceLog::class)
            ->where('taggable_id', $failedLogId)
            ->where('name', 'Processing Error')
            ->count());
        $this->assertTrue($nextLog->is_calculated);
    }

    public function test_attendance_calculator_uses_only_fully_approved_leave_applications(): void
    {
        DB::table('users')->insert(['id' => 7]);
        DB::table('leave_types')->insert(['id' => 1, 'code' => 'PL']);

        $pendingId = DB::table('leave_applications')->insertGetId([
            'leave_type_id' => 1,
            'from_date' => '2026-03-10',
            'to_date' => '2026-03-10',
        ]);
        $approvedId = DB::table('leave_applications')->insertGetId([
            'leave_type_id' => 1,
            'from_date' => '2026-03-10',
            'to_date' => '2026-03-10',
        ]);
        $rejectedId = DB::table('leave_applications')->insertGetId([
            'leave_type_id' => 1,
            'from_date' => '2026-03-10',
            'to_date' => '2026-03-10',
        ]);

        foreach ([$pendingId, $approvedId, $rejectedId] as $applicationId) {
            DB::table('leave_application_users')->insert([
                'leave_application_id' => $applicationId,
                'user_id' => 7,
            ]);
        }
        DB::table('approval_statuses')->insert([
            [
                'approvable_type' => \App\Models\Tenant\LeaveApplication::class,
                'approvable_id' => $pendingId,
                'approval_status' => 'pending',
            ],
            [
                'approvable_type' => \App\Models\Tenant\LeaveApplication::class,
                'approvable_id' => $approvedId,
                'approval_status' => 'approved',
            ],
            [
                'approvable_type' => \App\Models\Tenant\LeaveApplication::class,
                'approvable_id' => $rejectedId,
                'approval_status' => 'rejected',
            ],
        ]);

        $log = new AttendanceLog;
        $log->setRelation('user', User::query()->findOrFail(7));
        $calculator = new AttCalculator($log);
        $method = new \ReflectionMethod(AttCalculator::class, 'approvedLeaveApplicationForDate');
        $method->setAccessible(true);

        $this->assertSame($approvedId, $method->invoke($calculator, '2026-03-10')->id);
        $this->assertNull($method->invoke($calculator, '2026-03-11'));
    }

    public function test_coff_status_requires_the_assigned_work_half_to_be_complete(): void
    {
        DB::table('users')->insert([['id' => 7], ['id' => 8], ['id' => 9]]);
        $incompleteCoffStatus = StatusMaster::create([
            'code' => 'COA',
            'alias' => 'C-off + Absent',
            'description' => 'Compensatory off with absent work half',
        ]);
        $workedCoffStatus = StatusMaster::create([
            'code' => 'COP',
            'alias' => 'C-off + Present',
            'description' => 'Compensatory off with present work half',
        ]);
        foreach ([7, 8, 9] as $userId) {
            DB::table('coff_applications')->insert([
                'user_id' => $userId,
                'coff_from_date' => '2026-11-11',
                'coff_to_date' => '2026-11-12',
                'is_second_half' => true,
                'is_first_half' => true,
                'status' => 'approved',
            ]);
        }

        $shiftId = DB::table('shifts')->insertGetId([
            'in_time' => '09:00:00',
            'out_time' => '21:00:00',
            'first_half_end_time' => '13:00:00',
            'second_half_start_time' => '15:00:00',
        ]);
        foreach ([7, 8, 9] as $userId) {
            DB::table('shift_musters')->insert([
                'date' => '2026-11-12',
                'user_id' => $userId,
                'is_locked' => false,
                'is_auto' => false,
                'shift' => json_encode([$shiftId], JSON_THROW_ON_ERROR),
            ]);
        }

        $attendances = [];
        foreach ([
            7 => [null, null],
            8 => ['2026-11-12 15:00:00', '2026-11-12 16:00:00'],
            9 => ['2026-11-12 15:00:00', '2026-11-12 21:00:00'],
        ] as $userId => [$inTime, $outTime]) {
            $attendance = Attendance::year(2026);
            $attendance->user_id = $userId;
            $attendance->date = '2026-11-12';
            $attendance->shift_id = $shiftId;
            $attendance->shift_in_time = '2026-11-12 09:00:00';
            $attendance->shift_out_time = '2026-11-12 21:00:00';
            $attendance->in_time = $inTime;
            $attendance->out_time = $outTime;
            $attendance->status_master_id = $incompleteCoffStatus->id;
            $attendances[$userId] = $attendance;
        }
        Schema::disableForeignKeyConstraints();
        foreach ($attendances as $attendance) {
            $attendance->save();
        }
        Schema::enableForeignKeyConstraints();

        $category = new Category;
        $category->setAttribute('single_punch_allowed_half_day', true);
        $category->setAttribute('single_punch_allowed_present', true);
        foreach ([
            7 => ['2026-11-12 09:30:00', false, $incompleteCoffStatus],
            8 => ['2026-11-12 16:05:00', true, $incompleteCoffStatus],
            9 => ['2026-11-12 21:05:00', true, $workedCoffStatus],
        ] as $userId => [$punchDateTime, $isOut, $expectedStatus]) {
            $user = new User;
            $user->setAttribute('id', $userId);
            $user->setAttribute('shift_type', 'auto');
            $user->setRelation('category', $category);
            $log = new AttendanceLog;
            $log->setAttribute('datetime', Carbon::parse($punchDateTime));
            $log->setAttribute('is_out', $isOut);
            $log->setRelation('user', $user);
            $calculator = new AttCalculator($log);
            $calculator->setFyears(2026);
            $calculator->retriveAttendance($attendances[$userId]);
            $calculator->syncAttendanceWorkTime();
            $calculator->checkHalfDayRule();
            $calculator->checkAbsentRule();

            $this->assertSame($expectedStatus->id, $attendances[$userId]->fresh()->status_master_id);
        }
    }

    public function test_half_leave_status_requires_the_assigned_work_half_to_be_complete(): void
    {
        DB::table('users')->insert([['id' => 7], ['id' => 8], ['id' => 9]]);
        DB::table('leave_types')->insert(['id' => 1, 'code' => 'LV']);
        $incompleteLeaveStatus = StatusMaster::create([
            'code' => 'LVA',
            'alias' => 'Leave + Absent',
            'description' => 'Half leave with absent work half',
        ]);
        $workedLeaveStatus = StatusMaster::create([
            'code' => 'LVP',
            'alias' => 'Leave + Present',
            'description' => 'Half leave with present work half',
        ]);

        foreach ([7, 8, 9] as $userId) {
            $leaveApplicationId = DB::table('leave_applications')->insertGetId([
                'leave_type_id' => 1,
                'from_date' => '2026-11-12',
                'to_date' => '2026-11-12',
                'is_first_half' => true,
            ]);
            DB::table('leave_application_users')->insert([
                'leave_application_id' => $leaveApplicationId,
                'user_id' => $userId,
            ]);
            DB::table('approval_statuses')->insert([
                'approvable_type' => \App\Models\Tenant\LeaveApplication::class,
                'approvable_id' => $leaveApplicationId,
                'approval_status' => 'approved',
            ]);
        }

        $shiftId = DB::table('shifts')->insertGetId([
            'in_time' => '09:00:00',
            'out_time' => '21:00:00',
            'first_half_end_time' => '13:00:00',
            'second_half_start_time' => '15:00:00',
        ]);
        foreach ([7, 8, 9] as $userId) {
            DB::table('shift_musters')->insert([
                'date' => '2026-11-12',
                'user_id' => $userId,
                'is_locked' => false,
                'is_auto' => false,
                'shift' => json_encode([$shiftId], JSON_THROW_ON_ERROR),
            ]);
        }

        $attendances = [];
        foreach ([
            7 => [null, null],
            8 => ['2026-11-12 15:00:00', '2026-11-12 16:00:00'],
            9 => ['2026-11-12 15:00:00', '2026-11-12 21:00:00'],
        ] as $userId => [$inTime, $outTime]) {
            $attendance = Attendance::year(2026);
            $attendance->user_id = $userId;
            $attendance->date = '2026-11-12';
            $attendance->shift_id = $shiftId;
            $attendance->shift_in_time = '2026-11-12 09:00:00';
            $attendance->shift_out_time = '2026-11-12 21:00:00';
            $attendance->in_time = $inTime;
            $attendance->out_time = $outTime;
            $attendance->status_master_id = $incompleteLeaveStatus->id;
            $attendances[$userId] = $attendance;
        }
        Schema::disableForeignKeyConstraints();
        foreach ($attendances as $attendance) {
            $attendance->save();
        }
        Schema::enableForeignKeyConstraints();

        $category = new Category;
        $category->setAttribute('single_punch_allowed_half_day', true);
        $category->setAttribute('single_punch_allowed_present', true);
        foreach ([
            7 => ['2026-11-12 09:30:00', false, $incompleteLeaveStatus],
            8 => ['2026-11-12 16:05:00', true, $incompleteLeaveStatus],
            9 => ['2026-11-12 21:05:00', true, $workedLeaveStatus],
        ] as $userId => [$punchDateTime, $isOut, $expectedStatus]) {
            $user = new User;
            $user->setAttribute('id', $userId);
            $user->setAttribute('shift_type', 'auto');
            $user->setRelation('category', $category);
            $log = new AttendanceLog;
            $log->setAttribute('datetime', Carbon::parse($punchDateTime));
            $log->setAttribute('is_out', $isOut);
            $log->setRelation('user', $user);
            $calculator = new AttCalculator($log);
            $calculator->setFyears(2026);
            $calculator->retriveAttendance($attendances[$userId]);
            $calculator->syncAttendanceWorkTime();
            $calculator->checkHalfDayRule();
            $calculator->checkAbsentRule();

            $this->assertSame($expectedStatus->id, $attendances[$userId]->fresh()->status_master_id);
        }
    }

    public function test_holiday_and_week_off_attendance_use_their_worked_status_codes(): void
    {
        $attendance = new Attendance;
        $attendance->is_weekoff = true;
        $log = new AttendanceLog;
        $calculator = new AttCalculator($log);
        $currentAttendance = new \ReflectionProperty(AttCalculator::class, 'curatt');
        $currentAttendance->setValue($calculator, $attendance);
        $method = new \ReflectionMethod(AttCalculator::class, 'presentStatusCode');
        $method->setAccessible(true);

        $this->assertSame('WOP', $method->invoke($calculator));

        $attendance->is_holiday = true;
        $this->assertSame('WHP', $method->invoke($calculator));
    }

    public function test_manual_punch_direction_does_not_require_a_machine(): void
    {
        $scenarios = [
            ['punch_type' => 1, 'stored_is_out' => true, 'expected_is_out' => false],
            ['punch_type' => 2, 'stored_is_out' => false, 'expected_is_out' => true],
            ['punch_type' => null, 'stored_is_out' => true, 'expected_is_out' => true],
        ];

        foreach ($scenarios as $scenario) {
            $log = new AttendanceLog;
            $log->setAttribute('is_manual', true);
            $log->setAttribute('punch_type', $scenario['punch_type']);
            $log->setAttribute('is_out', $scenario['stored_is_out']);

            $calculator = new AttCalculator($log);
            $calculator->checkInOrOut();

            $this->assertSame($scenario['expected_is_out'], $log->is_out);
        }
    }

    public function test_shift_assignment_uses_muster_type_instead_of_user_shift_type(): void
    {
        $shift = Shift::create([
            'auto_from' => null,
            'auto_to' => null,
        ]);

        $scenarios = [
            ['user_shift_type' => 'auto', 'muster_is_auto' => true, 'expected_shift_id' => null],
            ['user_shift_type' => 'rotational', 'muster_is_auto' => false, 'expected_shift_id' => $shift->id],
            ['user_shift_type' => 'auto', 'muster_is_auto' => false, 'expected_shift_id' => $shift->id],
        ];

        foreach ($scenarios as $index => $scenario) {
            $userId = 20 + $index;
            DB::table('shift_musters')->insert([
                'date' => '2026-01-01',
                'user_id' => $userId,
                'is_locked' => false,
                'is_auto' => $scenario['muster_is_auto'],
                'shift' => json_encode([$shift->id], JSON_THROW_ON_ERROR),
            ]);

            $user = new User;
            $user->setAttribute('id', $userId);
            $user->setAttribute('shift_type', $scenario['user_shift_type']);

            $log = new AttendanceLog;
            $log->setAttribute('id', $userId);
            $log->setAttribute('datetime', Carbon::parse('2026-01-01 09:00:00'));
            $log->setRelation('user', $user);

            $calculator = new AttCalculator($log, true);
            $calculator->retriveAssignedShift();

            $this->assertSame($scenario['expected_shift_id'], $calculator->shift?->id);

            if ($scenario['muster_is_auto']) {
                $this->assertStringContainsString('No automatic shift matched; leaving shift unassigned', implode(PHP_EOL, $calculator->getReturnLogs()));
                $this->assertStringContainsString('automatic shift window is incomplete', implode(PHP_EOL, $calculator->getReturnLogs()));
            } else {
                $this->assertStringContainsString('Assigned shift from non-automatic shift muster', implode(PHP_EOL, $calculator->getReturnLogs()));
            }
        }
    }

    public function test_automatic_shift_outside_its_muster_window_stays_unassigned(): void
    {
        $shift = Shift::create([
            'auto_from' => '10:00:00',
            'auto_to' => '18:00:00',
        ]);
        Shift::create([
            'auto_from' => '08:00:00',
            'auto_to' => '16:00:00',
        ]);
        DB::table('shift_musters')->insert([
            'date' => '2026-01-01',
            'user_id' => 22,
            'is_locked' => false,
            'is_auto' => true,
            'shift' => json_encode([$shift->id], JSON_THROW_ON_ERROR),
        ]);

        $user = new User;
        $user->setAttribute('id', 22);
        $user->setAttribute('shift_type', 'auto');

        $log = new AttendanceLog;
        $log->setAttribute('datetime', Carbon::parse('2026-01-01 09:00:00'));
        $log->setRelation('user', $user);

        $calculator = new AttCalculator($log, true);
        $calculator->retriveAssignedShift();

        $this->assertNull($calculator->shift);
        $this->assertStringContainsString('No automatic shift matched; leaving shift unassigned', implode(PHP_EOL, $calculator->getReturnLogs()));
    }

    public function test_fixed_shift_without_a_muster_does_not_use_a_global_shift(): void
    {
        Shift::create([
            'in_time' => '09:00:00',
            'out_time' => '18:00:00',
        ]);

        $user = new User;
        $user->setAttribute('id', 23);
        $user->setAttribute('shift_type', 'fixed');

        $log = new AttendanceLog;
        $log->setAttribute('datetime', Carbon::parse('2026-01-01 09:00:00'));
        $log->setRelation('user', $user);

        $calculator = new AttCalculator($log, true);
        $calculator->retriveAssignedShift();

        $this->assertNull($calculator->shift);
    }

    public function test_unmatched_shift_resets_calculated_shift_on_unlocked_muster(): void
    {
        DB::table('shift_musters')->insert([
            [
                'date' => '2026-01-01',
                'user_id' => 24,
                'is_locked' => false,
                'is_auto' => true,
                'shift' => json_encode([1, 2], JSON_THROW_ON_ERROR),
                'calculated_shift' => 4,
                'is_calculated' => true,
            ],
            [
                'date' => '2026-01-01',
                'user_id' => 25,
                'is_locked' => true,
                'is_auto' => true,
                'shift' => json_encode([1, 2], JSON_THROW_ON_ERROR),
                'calculated_shift' => 4,
                'is_calculated' => true,
            ],
        ]);

        $user = new User;
        $user->setAttribute('id', 24);
        $log = new AttendanceLog;
        $log->setAttribute('datetime', Carbon::parse('2026-01-01 09:00:00'));
        $log->setRelation('user', $user);

        (new AttCalculator($log))->resetCalculatedShiftMuster();

        $unlockedMuster = DB::table('shift_musters')->where('user_id', 24)->first();
        $lockedMuster = DB::table('shift_musters')->where('user_id', 25)->first();
        $this->assertNull($unlockedMuster->calculated_shift);
        $this->assertFalse((bool) $unlockedMuster->is_calculated);
        $this->assertSame(4, (int) $lockedMuster->calculated_shift);
        $this->assertTrue((bool) $lockedMuster->is_calculated);
    }

    public function test_in_punch_after_a_shift_cutoff_stays_on_its_own_attendance_date(): void
    {
        $log = new AttendanceLog;
        $log->setAttribute('datetime', Carbon::parse('2026-11-04 09:00:00'));
        $log->setAttribute('is_out', false);
        $user = new User;
        $user->setAttribute('id', 7);
        $log->setRelation('user', $user);

        $calculator = new AttCalculator($log, true);
        $previousLog = new AttendanceLog;
        $previousLog->setAttribute('id', 14);
        $previousLog->setAttribute('datetime', Carbon::parse('2026-11-03 22:05:00'));
        (new \ReflectionProperty(AttCalculator::class, 'prv_log'))->setValue($calculator, $previousLog);

        (new \ReflectionMethod(AttCalculator::class, 'setPunchAttendanceDateFromCutoff'))->invoke($calculator);

        $this->assertStringContainsString(
            'Keeping In punch on its own date',
            implode(PHP_EOL, $calculator->getReturnLogs()),
        );
    }

    public function test_attendance_persists_late_early_and_overtime_minutes(): void
    {
        DB::table('users')->insert(['id' => 7]);
        $attendance = Attendance::year(2026);
        $attendance->user_id = 7;
        $attendance->date = '2026-01-01';
        $attendance->shift_in_time = '2026-01-01 09:00:00';
        $attendance->in_time = '2026-01-01 09:17:00';
        $attendance->shift_out_time = '2026-01-01 18:00:00';
        $attendance->out_time = '2026-01-01 17:45:00';
        $attendance->is_late = true;
        $attendance->is_early = true;
        $attendance->row_overtime_minutes = 75;
        $attendance->total_overtime_minutes = 75;

        Schema::disableForeignKeyConstraints();
        $attendance->save();
        Schema::enableForeignKeyConstraints();

        $savedAttendance = $attendance->fresh();
        $this->assertSame(17, $savedAttendance->late_minutes);
        $this->assertSame(15, $savedAttendance->early_minutes);
        $this->assertSame(75, $savedAttendance->row_overtime_minutes);
        $this->assertSame(75, $savedAttendance->total_overtime_minutes);
        $this->assertSame(0, $savedAttendance->approved_overtime_minutes);

        $savedAttendance->is_early = false;
        $savedAttendance->save();
        $this->assertSame(0, $savedAttendance->fresh()->early_minutes);
    }

    public function test_late_coming_calculates_when_half_day_setting_is_disabled(): void
    {
        DB::table('users')->insert(['id' => 7]);
        $statusMaster = StatusMaster::create([
            'code' => 'PP',
            'alias' => 'Present',
            'description' => 'Present',
        ]);
        $rule = new LateComingRule;
        $rule->setAttribute('status', 1);
        $rule->setAttribute('ignore_late_coming_minutes', 0);

        $user = new User;
        $user->setAttribute('id', 7);
        $user->setRelation('late_coming_rule', $rule);

        $log = new AttendanceLog;
        $log->setAttribute('datetime', Carbon::parse('2026-01-01 09:30:00'));
        $log->setRelation('user', $user);

        $attendance = Attendance::year(2026);
        $attendance->user_id = 7;
        $attendance->date = '2026-01-01';
        $attendance->shift_in_time = '2026-01-01 09:00:00';
        $attendance->in_time = '2026-01-01 09:30:00';
        Schema::disableForeignKeyConstraints();
        $attendance->save();
        Schema::enableForeignKeyConstraints();

        $calculator = new AttCalculator($log);
        (new \ReflectionProperty(AttCalculator::class, 'curatt'))->setValue($calculator, $attendance);

        $calculator->checkLateComingRule();

        $savedAttendance = $attendance->fresh();
        $this->assertTrue($savedAttendance->is_late);
        $this->assertSame(30, $savedAttendance->late_minutes);
        $this->assertSame($statusMaster->id, $savedAttendance->status_master_id);
    }

    public function test_marking_overtime_persists_total_minutes_without_approving_them(): void
    {
        DB::table('users')->insert(['id' => 7]);
        $overtimeStatus = StatusMaster::create([
            'code' => 'PPO',
            'alias' => 'Present + Overtime',
            'description' => 'Present with overtime',
        ]);
        $attendance = Attendance::year(2026);
        $attendance->user_id = 7;
        $attendance->date = '2026-01-01';
        Schema::disableForeignKeyConstraints();
        $attendance->save();
        Schema::enableForeignKeyConstraints();

        $user = new User;
        $user->setAttribute('id', 7);
        $log = new AttendanceLog;
        $log->setAttribute('datetime', Carbon::parse('2026-01-01 18:00:00'));
        $log->setRelation('user', $user);
        $calculator = new AttCalculator($log);
        (new \ReflectionProperty(AttCalculator::class, 'curatt'))->setValue($calculator, $attendance);

        (new \ReflectionMethod(AttCalculator::class, 'markOvertime'))->invoke($calculator, 75);

        $savedAttendance = $attendance->fresh();
        $this->assertSame($overtimeStatus->id, $savedAttendance->status_master_id);
        $this->assertTrue($savedAttendance->is_over_time);
        $this->assertSame(0, $savedAttendance->row_overtime_minutes);
        $this->assertSame(75, $savedAttendance->total_overtime_minutes);
        $this->assertSame(0, $savedAttendance->approved_overtime_minutes);
    }

    public function test_marking_overtime_auto_approves_it_when_category_does_not_require_approval(): void
    {
        DB::table('users')->insert(['id' => 7]);
        StatusMaster::create([
            'code' => 'PPO',
            'alias' => 'Present + Overtime',
            'description' => 'Present with overtime',
        ]);
        $attendance = Attendance::year(2026);
        $attendance->user_id = 7;
        $attendance->date = '2026-01-01';
        Schema::disableForeignKeyConstraints();
        $attendance->save();
        Schema::enableForeignKeyConstraints();

        $user = new User;
        $user->setAttribute('id', 7);
        $category = new Category;
        $category->need_approval_for_overtime = false;
        $user->setRelation('category', $category);
        $log = new AttendanceLog;
        $log->setAttribute('datetime', Carbon::parse('2026-01-01 18:00:00'));
        $log->setRelation('user', $user);
        $calculator = new AttCalculator($log);
        (new \ReflectionProperty(AttCalculator::class, 'curatt'))->setValue($calculator, $attendance);

        (new \ReflectionMethod(AttCalculator::class, 'markOvertime'))->invoke($calculator, 75);

        $savedAttendance = $attendance->fresh();
        $this->assertSame(75, $savedAttendance->total_overtime_minutes);
        $this->assertSame(75, $savedAttendance->approved_overtime_minutes);
    }

    public function test_attendance_duration_migration_upgrades_existing_year_tables(): void
    {
        Schema::dropIfExists('attendances2025');
        Schema::create('attendances2025', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->date('date');
            $table->dateTime('in_time')->nullable();
            $table->dateTime('out_time')->nullable();
        });
        Schema::create('in_out_musters2025', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->date('date');
            $table->unsignedInteger('work_time')->nullable();
            $table->boolean('is_locked')->default(false);
        });
        DB::table('attendances2025')->insert([
            'user_id' => 7,
            'date' => '2025-01-01',
            'in_time' => '2025-01-01 08:00:00',
            'out_time' => '2025-01-01 18:00:00',
        ]);
        DB::table('in_out_musters2025')->insert([
            ['user_id' => 7, 'date' => '2025-01-01', 'work_time' => 180, 'is_locked' => false],
            ['user_id' => 7, 'date' => '2025-01-01', 'work_time' => 90, 'is_locked' => true],
        ]);
        $durationMigration = require database_path('migrations/tenant/2026_10_28_000001_add_attendance_duration_fields.php');
        $workTimeMigration = require database_path('migrations/tenant/2026_10_29_000002_add_work_time_to_attendances.php');

        $durationMigration->up();
        $workTimeMigration->up();
        foreach (['late_minutes', 'early_minutes', 'total_overtime_minutes', 'approved_overtime_minutes'] as $column) {
            $this->assertTrue(Schema::hasColumn('attendances2025', $column));
        }
        $this->assertTrue(Schema::hasColumn('attendances2025', 'work_time'));
        $this->assertSame(600, (int) DB::table('attendances2025')->value('work_time'));
    }

    public function test_row_overtime_migration_upgrades_existing_year_tables(): void
    {
        Schema::dropIfExists('attendances2025');
        Schema::create('attendances2025', function ($table): void {
            $table->id();
        });
        $migration = require database_path('migrations/tenant/2026_10_28_000002_add_row_overtime_minutes_to_attendances.php');

        $migration->up();

        $this->assertTrue(Schema::hasColumn('attendances2025', 'row_overtime_minutes'));
    }

    public function test_cutoff_duration_keeps_day_shift_punches_in_previous_shift_window(): void
    {
        $shift = Shift::create([
            'in_time' => '08:00:00',
            'out_time' => '20:00:00',
            'set_cutoff' => true,
            'cutoff_time' => '24:00:00',
            'is_night_shift' => false,
        ]);
        DB::table('shift_musters')->insert([
            'user_id' => 7,
            'date' => '2026-01-01',
            'is_locked' => false,
            'calculated_shift' => $shift->id,
        ]);

        $calculator = $this->calculatorWithPreviousPunch(
            '2026-01-01 08:00:00',
            false,
            '2026-01-02 08:00:00',
        );
        $this->createPreviousAttendanceForPunch($calculator, $shift, '2026-01-01');
        $calculator->checkInOrOut();

        $this->assertTrue($this->getCalculatorLog($calculator)->is_out, implode(PHP_EOL, $calculator->getReturnLogs()));
        $this->assertSame('2026-01-01', (new \ReflectionProperty(AttCalculator::class, 'punchAttendanceDate'))->getValue($calculator));
    }

    public function test_out_punch_reuses_cutoff_attendance_shift_when_automatic_window_does_not_match(): void
    {
        $shift = Shift::create([
            'in_time' => '09:00:00',
            'out_time' => '18:00:00',
            'auto_from' => '09:00:00',
            'auto_to' => '18:00:00',
            'set_cutoff' => true,
            'cutoff_time' => '06:00:00',
            'is_night_shift' => false,
        ]);
        DB::table('shift_musters')->insert([
            'user_id' => 7,
            'date' => '2026-01-01',
            'is_locked' => false,
            'is_auto' => true,
            'shift' => json_encode([$shift->id], JSON_THROW_ON_ERROR),
        ]);

        $calculator = $this->calculatorWithPreviousPunch(
            '2026-01-01 09:30:00',
            false,
            '2026-01-01 23:00:00',
        );
        $log = $this->getCalculatorLog($calculator);
        $log->setAttribute('is_manual', true);
        $log->setAttribute('punch_type', 2);
        $this->createPreviousAttendanceForPunch($calculator, $shift, '2026-01-01');

        $calculator->checkInOrOut();
        $calculator->retriveAssignedShift();

        $this->assertSame($shift->id, $calculator->shift?->id, implode(PHP_EOL, $calculator->getReturnLogs()));
        $this->assertSame('2026-01-01', $calculator->attendance_date);
        $this->assertStringContainsString('Reusing shift #'.$shift->id.' from cutoff-window attendance', implode(PHP_EOL, $calculator->getReturnLogs()));
    }

    public function test_36_hour_cutoff_takes_precedence_over_an_automatic_shift_on_punch_date(): void
    {
        $previousShift = Shift::create([
            'in_time' => '09:00:00',
            'out_time' => '21:00:00',
            'set_cutoff' => true,
            'cutoff_time' => '36:00:00',
            'is_night_shift' => false,
        ]);
        $automaticShift = Shift::create([
            'in_time' => '07:00:00',
            'out_time' => '16:00:00',
            'auto_from' => '07:00:00',
            'auto_to' => '16:00:00',
            'is_night_shift' => false,
        ]);
        DB::table('shift_musters')->insert([
            'user_id' => 7,
            'date' => '2026-11-11',
            'is_locked' => false,
            'is_auto' => true,
            'shift' => json_encode([$automaticShift->id], JSON_THROW_ON_ERROR),
        ]);

        $calculator = $this->calculatorWithPreviousPunch(
            '2026-11-10 23:49:48',
            true,
            '2026-11-11 13:32:28',
        );
        $log = $this->getCalculatorLog($calculator);
        $log->setAttribute('id', 2007);
        $log->setAttribute('is_manual', true);
        $log->setAttribute('punch_type', 2);
        $this->createPreviousAttendanceForPunch($calculator, $previousShift, '2026-11-10');

        $calculator->checkInOrOut();
        $calculator->retriveAssignedShift();

        $this->assertSame($previousShift->id, $calculator->shift?->id, implode(PHP_EOL, $calculator->getReturnLogs()));
        $this->assertSame('2026-11-10', $calculator->attendance_date);
        $this->assertSame(
            '2026-11-10',
            (new \ReflectionProperty(AttCalculator::class, 'punchAttendanceDate'))->getValue($calculator),
        );
        $this->assertStringContainsString('Reusing shift #'.$previousShift->id.' from cutoff-window attendance', implode(PHP_EOL, $calculator->getReturnLogs()));

        $calculator->curatt = $calculator->queryCrrAttendance(2026);
        $calculator->handleCutoffTime();

        $this->assertSame('2026-11-11 13:32:28', $calculator->curatt->fresh()->out_time->format('Y-m-d H:i:s'));
        $this->assertSame(2007, (int) $calculator->curatt->fresh()->out_log_id);
    }

    public function test_same_day_open_in_muster_takes_precedence_over_previous_shift_cutoff(): void
    {
        $previousShift = Shift::create([
            'in_time' => '09:00:00',
            'out_time' => '21:00:00',
            'set_cutoff' => true,
            'cutoff_time' => '36:00:00',
            'is_night_shift' => false,
        ]);
        $sameDayShift = Shift::create([
            'in_time' => '09:00:00',
            'out_time' => '21:00:00',
            'auto_from' => '07:00:00',
            'auto_to' => '10:00:00',
            'is_night_shift' => false,
        ]);
        DB::table('shift_musters')->insert([
            'user_id' => 7,
            'date' => '2026-11-11',
            'is_locked' => false,
            'is_auto' => true,
            'shift' => json_encode([$sameDayShift->id], JSON_THROW_ON_ERROR),
        ]);
        Schema::create('in_out_musters2026', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->date('date');
            $table->unsignedBigInteger('shift_id')->nullable();
            $table->unsignedBigInteger('area_id')->nullable();
            $table->dateTime('check_time')->nullable();
            $table->dateTime('in_time')->nullable();
            $table->dateTime('out_time')->nullable();
            $table->boolean('is_locked')->default(false);
        });
        DB::table('in_out_musters2026')->insert([
            'user_id' => 7,
            'date' => '2026-11-11',
            'shift_id' => $sameDayShift->id,
            'check_time' => '2026-11-11 09:00:00',
            'in_time' => '2026-11-11 09:00:00',
            'out_time' => null,
            'is_locked' => false,
        ]);

        $calculator = $this->calculatorWithPreviousPunch(
            '2026-11-10 23:49:48',
            true,
            '2026-11-11 20:55:00',
        );
        $log = $this->getCalculatorLog($calculator);
        $log->setAttribute('is_manual', true);
        $log->setAttribute('punch_type', 2);
        $this->createPreviousAttendanceForPunch($calculator, $previousShift, '2026-11-10');

        $calculator->checkInOrOut();
        $calculator->retriveAssignedShift();

        $this->assertSame($sameDayShift->id, $calculator->shift?->id);
        $this->assertSame('2026-11-11', $calculator->attendance_date);
        $this->assertNull((new \ReflectionProperty(AttCalculator::class, 'punchAttendanceDate'))->getValue($calculator));
        $this->assertStringContainsString(
            'keeping attendance on 2026-11-11',
            implode(PHP_EOL, $calculator->getReturnLogs()),
        );
    }

    public function test_cutoff_duration_also_keeps_night_shift_punches_in_previous_shift_window(): void
    {
        $shift = Shift::create([
            'in_time' => '20:00:00',
            'out_time' => '08:00:00',
            'set_cutoff' => true,
            'cutoff_time' => '24:00:00',
            'is_night_shift' => true,
        ]);
        DB::table('shift_musters')->insert([
            'user_id' => 8,
            'date' => '2026-01-01',
            'is_locked' => false,
            'calculated_shift' => $shift->id,
        ]);

        $calculator = $this->calculatorWithPreviousPunch(
            '2026-01-02 02:00:00',
            false,
            '2026-01-02 07:00:00',
            8,
        );
        $this->createPreviousAttendanceForPunch($calculator, $shift, '2026-01-01', 8);
        $calculator->checkInOrOut();

        $this->assertTrue($this->getCalculatorLog($calculator)->is_out);
        $this->assertSame('2026-01-01', (new \ReflectionProperty(AttCalculator::class, 'punchAttendanceDate'))->getValue($calculator));
    }

    public function test_fixed_direction_punch_uses_previous_attendance_cutoff_before_new_shift(): void
    {
        $nightShift = Shift::create([
            'in_time' => '20:00:00',
            'out_time' => '08:00:00',
            'set_cutoff' => true,
            'cutoff_time' => '24:00:00',
            'is_night_shift' => true,
        ]);
        $dayShift = Shift::create([
            'in_time' => '09:00:00',
            'out_time' => '21:00:00',
            'set_cutoff' => true,
            'cutoff_time' => '24:00:00',
            'is_night_shift' => false,
        ]);
        DB::table('shift_musters')->insert([
            'user_id' => 8,
            'date' => '2026-01-01',
            'is_locked' => false,
            'shift' => json_encode([$nightShift->id]),
            'calculated_shift' => null,
        ]);
        DB::table('shift_musters')->insert([
            'user_id' => 8,
            'date' => '2026-01-02',
            'is_locked' => false,
            'shift' => json_encode([$dayShift->id]),
            'calculated_shift' => null,
        ]);
        DB::table('users')->insert(['id' => 8]);

        $calculator = $this->calculatorWithPreviousPunch(
            '2026-01-02 02:00:00',
            false,
            '2026-01-02 18:35:00',
            8,
        );
        $log = $this->getCalculatorLog($calculator);
        $log->setAttribute('is_manual', true);
        $this->createPreviousAttendanceForPunch($calculator, $nightShift, '2026-01-01', 8);

        $calculator->setFyears();
        $calculator->checkInOrOut();
        Schema::disableForeignKeyConstraints();
        try {
            $attendance = $calculator->queryCrrAttendance($calculator->f_years);
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        $this->assertFalse($log->is_out);
        $this->assertSame('2026-01-01', (new \ReflectionProperty(AttCalculator::class, 'punchAttendanceDate'))->getValue($calculator));
        $this->assertSame('2026-01-01', $calculator->attendance_date);
        $this->assertSame(2026, $calculator->f_years);
        $this->assertSame('2026-01-01', $attendance->date->format('Y-m-d'));
        $this->assertDatabaseMissing('attendances2026', [
            'user_id' => 8,
            'date' => '2026-01-02',
        ]);

        $automaticCalculator = $this->calculatorWithPreviousPunch(
            '2026-01-02 02:00:00',
            false,
            '2026-01-02 18:36:00',
            8,
        );
        $this->createPreviousAttendanceForPunch($automaticCalculator, $nightShift, '2026-01-01', 8);
        $automaticLog = $this->getCalculatorLog($automaticCalculator);
        $automaticCalculator->setFyears();
        $automaticCalculator->checkInOrOut();

        $this->assertTrue($automaticLog->is_out);
        $this->assertSame('2026-01-01', $automaticCalculator->attendance_date);
    }

    public function test_assigned_shift_on_punch_date_takes_precedence_over_previous_shift_cutoff(): void
    {
        $shift = Shift::create([
            'in_time' => '09:00:00',
            'out_time' => '21:00:00',
            'set_cutoff' => true,
            'cutoff_time' => '18:00:00',
            'is_night_shift' => false,
        ]);
        DB::table('shift_musters')->insert([
            'user_id' => 8,
            'date' => '2026-11-05',
            'is_locked' => false,
            'is_auto' => false,
            'shift' => json_encode([$shift->id]),
        ]);
        DB::table('users')->insert(['id' => 8]);

        $calculator = $this->calculatorWithPreviousPunch(
            '2026-11-04 22:05:00',
            false,
            '2026-11-05 09:00:00',
            8,
        );
        $log = $this->getCalculatorLog($calculator);
        $log->setAttribute('is_manual', true);
        $log->setAttribute('is_out', true);
        $this->createPreviousAttendanceForPunch($calculator, $shift, '2026-11-04', 8);

        $calculator->setFyears();
        $calculator->checkInOrOut();
        $calculator->retriveAssignedShift();

        $this->assertNull((new \ReflectionProperty(AttCalculator::class, 'punchAttendanceDate'))->getValue($calculator));
        $this->assertSame('2026-11-05', $calculator->attendance_date);
        $this->assertSame($shift->id, $calculator->shift->id);

        $currentAttendance = new Attendance;
        $currentAttendance->setAttribute('date', Carbon::parse('2026-11-05'));
        $calculator->curatt = $currentAttendance;
        $calculator->handleCutoffTime();

        $this->assertSame($currentAttendance, $calculator->curatt);
    }

    public function test_cutoff_is_not_applied_when_the_previous_attendance_cutoff_has_expired(): void
    {
        $shift = Shift::create([
            'in_time' => '08:00:00',
            'out_time' => '20:00:00',
            'set_cutoff' => true,
            'cutoff_time' => '24:00:00',
            'is_night_shift' => false,
        ]);
        $calculator = $this->calculatorWithPreviousPunch(
            '2026-01-01 08:00:00',
            false,
            '2026-01-04 08:00:00',
        );
        $this->getCalculatorLog($calculator)->setAttribute('is_manual', true);
        $this->createPreviousAttendanceForPunch($calculator, $shift, '2026-01-01');

        $calculator->setFyears();
        $calculator->checkInOrOut();

        $this->assertSame('2026-01-04', $calculator->attendance_date);
        $this->assertNull((new \ReflectionProperty(AttCalculator::class, 'punchAttendanceDate'))->getValue($calculator));
    }

    public function test_maximum_gap_classifies_a_later_punch_as_out_within_configured_duration(): void
    {
        GeneralConfiguration::create([
            'key' => 'max_gap_btwn_prv_in_and_curtt_out',
            'value' => '24:00',
        ]);
        $shift = Shift::create([
            'in_time' => '08:00:00',
            'out_time' => '20:00:00',
            'set_cutoff' => false,
            'is_night_shift' => false,
        ]);
        DB::table('shift_musters')->insert([
            'user_id' => 7,
            'date' => '2026-01-01',
            'is_locked' => false,
            'calculated_shift' => $shift->id,
        ]);

        $calculator = $this->calculatorWithPreviousPunch(
            '2026-01-01 08:00:00',
            false,
            '2026-01-02 07:59:00',
        );
        $calculator->checkInOrOut();

        $this->assertTrue($this->getCalculatorLog($calculator)->is_out, implode(PHP_EOL, $calculator->getReturnLogs()));
        $this->assertSame('2026-01-01', (new \ReflectionProperty(AttCalculator::class, 'punchAttendanceDate'))->getValue($calculator));
    }

    public function test_both_direction_keeps_repeated_punches_out_until_configured_gap_expires(): void
    {
        GeneralConfiguration::create([
            'key' => 'max_gap_btwn_prv_in_and_curtt_out',
            'value' => '04:00',
        ]);
        $shift = Shift::create([
            'in_time' => '08:00:00',
            'out_time' => '20:00:00',
            'set_cutoff' => false,
            'is_night_shift' => false,
        ]);
        DB::table('shift_musters')->insert([
            'user_id' => 7,
            'date' => '2026-01-01',
            'is_locked' => false,
            'calculated_shift' => $shift->id,
        ]);

        $withinGap = $this->calculatorWithPreviousPunch(
            '2026-01-01 11:00:00',
            true,
            '2026-01-01 11:30:00',
        );
        $this->setCalculatorMachineDirection($withinGap, 'both');
        $this->createPreviousAttendanceForPunch($withinGap, $shift, '2026-01-01', 7, '2026-01-01 08:00:00');
        $withinGap->checkInOrOut();

        $this->assertTrue($this->getCalculatorLog($withinGap)->is_out, implode(PHP_EOL, $withinGap->getReturnLogs()));

        $afterGap = $this->calculatorWithPreviousPunch(
            '2026-01-01 12:00:00',
            true,
            '2026-01-01 12:01:00',
        );
        $this->setCalculatorMachineDirection($afterGap, 'both');
        $this->createPreviousAttendanceForPunch($afterGap, $shift, '2026-01-01', 7, '2026-01-01 08:00:00');
        $afterGap->checkInOrOut();

        $this->assertFalse($this->getCalculatorLog($afterGap)->is_out, implode(PHP_EOL, $afterGap->getReturnLogs()));
    }

    public function test_both_direction_starts_with_in_then_marks_the_next_punch_out(): void
    {
        $shift = Shift::create([
            'in_time' => '08:00:00',
            'out_time' => '20:00:00',
            'set_cutoff' => false,
            'is_night_shift' => false,
        ]);
        DB::table('shift_musters')->insert([
            'user_id' => 7,
            'date' => '2026-01-01',
            'is_locked' => false,
            'calculated_shift' => $shift->id,
        ]);

        $user = new User;
        $user->setAttribute('id', 7);
        $firstLog = new AttendanceLog;
        $firstLog->setAttribute('datetime', Carbon::parse('2026-01-01 08:00:00'));
        $firstLog->setRelation('user', $user);
        $firstPunch = new AttCalculator($firstLog, true);
        $this->setCalculatorMachineDirection($firstPunch, 'both');
        $firstPunch->checkInOrOut();

        $nextPunch = $this->calculatorWithPreviousPunch(
            '2026-01-01 08:00:00',
            false,
            '2026-01-01 09:00:00',
        );
        $this->setCalculatorMachineDirection($nextPunch, 'both');
        $nextPunch->checkInOrOut();

        $this->assertFalse($this->getCalculatorLog($firstPunch)->is_out);
        $this->assertTrue($this->getCalculatorLog($nextPunch)->is_out, implode(PHP_EOL, $nextPunch->getReturnLogs()));
    }

    public function test_both_direction_uses_punch_type_zero_as_in_and_one_as_out(): void
    {
        foreach ([0 => false, 1 => true] as $punchType => $expectedIsOut) {
            $log = new AttendanceLog;
            $log->setAttribute('punch_type', $punchType);
            $calculator = new AttCalculator($log);
            $this->setCalculatorMachineDirection($calculator, 'both');

            $calculator->checkInOrOut();

            $this->assertSame(
                $expectedIsOut,
                $this->getCalculatorLog($calculator)->is_out,
                implode(PHP_EOL, $calculator->getReturnLogs()),
            );
        }
    }

    public function test_both_direction_with_unknown_punch_type_keeps_sequential_direction_logic(): void
    {
        $firstLog = new AttendanceLog;
        $firstLog->setAttribute('punch_type', 255);
        $firstPunch = new AttCalculator($firstLog);
        $this->setCalculatorMachineDirection($firstPunch, 'both');
        $firstPunch->checkInOrOut();

        $nextPunch = $this->calculatorWithPreviousPunch(
            '2026-01-01 08:00:00',
            false,
            '2026-01-01 09:00:00',
        );
        $this->getCalculatorLog($nextPunch)->setAttribute('punch_type', 255);
        $this->setCalculatorMachineDirection($nextPunch, 'both');
        $nextPunch->checkInOrOut();

        $this->assertFalse($this->getCalculatorLog($firstPunch)->is_out);
        $this->assertTrue($this->getCalculatorLog($nextPunch)->is_out, implode(PHP_EOL, $nextPunch->getReturnLogs()));
    }

    public function test_both_direction_keeps_repeated_punches_out_inside_cutoff_window(): void
    {
        $shift = Shift::create([
            'in_time' => '08:00:00',
            'out_time' => '20:00:00',
            'set_cutoff' => true,
            'cutoff_time' => '24:00:00',
            'is_night_shift' => false,
        ]);
        DB::table('shift_musters')->insert([
            'user_id' => 7,
            'date' => '2026-01-01',
            'is_locked' => false,
            'calculated_shift' => $shift->id,
        ]);
        $calculator = $this->calculatorWithPreviousPunch(
            '2026-01-01 18:00:00',
            true,
            '2026-01-02 07:00:00',
        );
        $this->setCalculatorMachineDirection($calculator, 'both');
        $this->createPreviousAttendanceForPunch($calculator, $shift, '2026-01-01');

        $calculator->checkInOrOut();

        $this->assertTrue($this->getCalculatorLog($calculator)->is_out, implode(PHP_EOL, $calculator->getReturnLogs()));
        $this->assertSame('2026-01-01', (new \ReflectionProperty(AttCalculator::class, 'punchAttendanceDate'))->getValue($calculator));
    }

    public function test_minimum_gap_ignores_a_quick_in_punch_and_accepts_in_after_gap(): void
    {
        GeneralConfiguration::create([
            'key' => 'min_gap_btwn_prv_out_and_curtt_in',
            'value' => '04:00',
        ]);
        $shift = Shift::create([
            'in_time' => '08:00:00',
            'out_time' => '20:00:00',
            'set_cutoff' => false,
            'is_night_shift' => false,
        ]);
        DB::table('shift_musters')->insert([
            'user_id' => 7,
            'date' => '2026-01-01',
            'is_locked' => false,
            'calculated_shift' => $shift->id,
        ]);

        $tooSoon = $this->calculatorWithPreviousPunch(
            '2026-01-01 20:00:00',
            true,
            '2026-01-01 23:59:00',
        );
        $tooSoon->checkInOrOut();
        $this->assertFalse($this->getCalculatorLog($tooSoon)->is_out);
        $this->assertTrue($this->getCalculatorLog($tooSoon)->is_ignored);
        $this->assertDatabaseHas('process_tags', [
            'taggable_type' => AttendanceLog::class,
            'name' => 'Punch Within Minimum Gap',
        ]);

        $gapElapsed = $this->calculatorWithPreviousPunch(
            '2026-01-01 20:00:00',
            true,
            '2026-01-02 00:00:00',
        );
        $gapElapsed->checkInOrOut();
        $this->assertFalse($this->getCalculatorLog($gapElapsed)->is_out);
    }

    public function test_minimum_gap_applies_to_fixed_in_devices(): void
    {
        GeneralConfiguration::create([
            'key' => 'min_gap_btwn_prv_out_and_curtt_in',
            'value' => '00:30',
        ]);
        $shift = Shift::create([
            'set_cutoff' => false,
            'is_night_shift' => false,
        ]);
        DB::table('shift_musters')->insert([
            'user_id' => 7,
            'date' => '2026-01-01',
            'is_locked' => false,
            'calculated_shift' => $shift->id,
        ]);
        $calculator = $this->calculatorWithPreviousPunch(
            '2026-01-01 16:00:00',
            true,
            '2026-01-01 16:10:00',
        );
        $machine = new Machine;
        $machine->setAttribute('access_direction', 'in');
        (new \ReflectionProperty(AttCalculator::class, 'machine'))->setValue($calculator, $machine);

        $calculator->checkInOrOut();

        $this->assertTrue($this->getCalculatorLog($calculator)->is_ignored);
        $this->assertFalse($this->getCalculatorLog($calculator)->is_out);
    }

    public function test_minimum_gap_is_skipped_when_assigned_shift_has_cutoff_enabled(): void
    {
        GeneralConfiguration::create([
            'key' => 'min_gap_btwn_prv_out_and_curtt_in',
            'value' => '00:30',
        ]);
        $shift = Shift::create([
            'set_cutoff' => true,
            'cutoff_time' => '24:00:00',
            'is_night_shift' => false,
        ]);
        DB::table('shift_musters')->insert([
            'user_id' => 7,
            'date' => '2026-01-01',
            'is_locked' => false,
            'calculated_shift' => $shift->id,
        ]);

        $calculator = $this->calculatorWithPreviousPunch(
            '2026-01-01 16:00:00',
            true,
            '2026-01-01 16:10:00',
        );
        $machine = new Machine;
        $machine->setAttribute('access_direction', 'in');
        (new \ReflectionProperty(AttCalculator::class, 'machine'))->setValue($calculator, $machine);

        $calculator->checkInOrOut();

        $this->assertNotTrue($this->getCalculatorLog($calculator)->is_ignored);
    }

    public function test_maximum_gap_expiration_starts_a_new_in_punch(): void
    {
        GeneralConfiguration::create([
            'key' => 'max_gap_btwn_prv_in_and_curtt_out',
            'value' => '24:00',
        ]);
        $shift = Shift::create([
            'in_time' => '08:00:00',
            'out_time' => '20:00:00',
            'set_cutoff' => false,
            'is_night_shift' => false,
        ]);
        DB::table('shift_musters')->insert([
            'user_id' => 7,
            'date' => '2026-01-01',
            'is_locked' => false,
            'calculated_shift' => $shift->id,
        ]);

        $calculator = $this->calculatorWithPreviousPunch(
            '2026-01-01 08:00:00',
            false,
            '2026-01-02 08:01:00',
        );
        $calculator->checkInOrOut();

        $this->assertFalse($this->getCalculatorLog($calculator)->is_out);
        $this->assertDatabaseHas('process_tags', [
            'taggable_type' => AttendanceLog::class,
            'name' => 'Missed Out Punch',
        ]);
    }

    public function test_maximum_gap_applies_to_fixed_out_devices(): void
    {
        GeneralConfiguration::create([
            'key' => 'max_gap_btwn_prv_in_and_curtt_out',
            'value' => '16:00',
        ]);
        $shift = Shift::create([
            'set_cutoff' => false,
            'is_night_shift' => false,
        ]);
        DB::table('shift_musters')->insert([
            'user_id' => 7,
            'date' => '2026-01-01',
            'is_locked' => false,
            'calculated_shift' => $shift->id,
        ]);
        $calculator = $this->calculatorWithPreviousPunch(
            '2026-01-01 22:00:00',
            false,
            '2026-01-02 17:00:00',
        );
        $machine = new Machine;
        $machine->setAttribute('access_direction', 'out');
        (new \ReflectionProperty(AttCalculator::class, 'machine'))->setValue($calculator, $machine);

        $calculator->checkInOrOut();

        $this->assertFalse($this->getCalculatorLog($calculator)->is_out);
        $this->assertDatabaseHas('process_tags', [
            'taggable_type' => AttendanceLog::class,
            'name' => 'Missed Out Punch',
        ]);
    }

    public function test_maximum_gap_is_skipped_when_assigned_shift_has_cutoff_enabled(): void
    {
        GeneralConfiguration::create([
            'key' => 'max_gap_btwn_prv_in_and_curtt_out',
            'value' => '16:00',
        ]);
        $shift = Shift::create([
            'set_cutoff' => true,
            'cutoff_time' => '24:00:00',
            'is_night_shift' => false,
        ]);
        DB::table('shift_musters')->insert([
            'user_id' => 7,
            'date' => '2026-01-01',
            'is_locked' => false,
            'calculated_shift' => $shift->id,
        ]);
        $calculator = $this->calculatorWithPreviousPunch(
            '2026-01-01 22:00:00',
            false,
            '2026-01-02 17:00:00',
        );
        $machine = new Machine;
        $machine->setAttribute('access_direction', 'out');
        (new \ReflectionProperty(AttCalculator::class, 'machine'))->setValue($calculator, $machine);

        $calculator->checkInOrOut();

        $this->assertNotTrue($this->getCalculatorLog($calculator)->is_ignored);
        $this->assertDatabaseMissing('process_tags', [
            'taggable_type' => AttendanceLog::class,
            'name' => 'Missed Out Punch',
        ]);
    }

    public function test_same_direction_setting_remains_a_minute_threshold(): void
    {
        GeneralConfiguration::create([
            'key' => 'punch_direction_consider_same',
            'value' => '2',
        ]);

        $duplicate = $this->calculatorWithPreviousPunch(
            '2026-01-01 08:00:00',
            false,
            '2026-01-01 08:01:00',
        );
        $duplicate->checkInOrOut();
        $this->assertFalse($this->getCalculatorLog($duplicate)->is_out);

        $regularPunch = $this->calculatorWithPreviousPunch(
            '2026-01-01 08:00:00',
            false,
            '2026-01-01 08:03:00',
        );
        $regularPunch->checkInOrOut();
        $this->assertTrue($this->getCalculatorLog($regularPunch)->is_out);
    }

    public function test_manual_punches_with_null_device_ids_are_not_duplicate_device_punches(): void
    {
        GeneralConfiguration::create([
            'key' => 'punch_direction_consider_same',
            'value' => '30',
        ]);
        $calculator = $this->calculatorWithPreviousPunch(
            '2026-01-01 21:00:00',
            false,
            '2026-01-01 21:25:00',
        );
        $log = $this->getCalculatorLog($calculator);
        $log->is_manual = true;

        $previousLog = (new \ReflectionProperty(AttCalculator::class, 'prv_log'))
            ->getValue($calculator);
        $previousLog->is_manual = true;
        $previousLog->dms_device_id = null;
        $log->dms_device_id = null;

        $this->assertFalse($calculator->checkIsDuplicatePunch());
        $this->assertNotTrue($log->is_ignored);
    }

    public function test_attendance_shift_fields_remain_empty_when_no_shift_is_configured(): void
    {
        $calculator = new AttCalculator(new AttendanceLog);
        $attendance = new Attendance;

        $currentAttendance = new \ReflectionProperty(AttCalculator::class, 'curatt');
        $currentAttendance->setValue($calculator, $attendance);

        $attendanceDate = new \ReflectionProperty(AttCalculator::class, 'attendance_date');
        $attendanceDate->setValue($calculator, '2026-10-26');

        $applyShift = new \ReflectionMethod(AttCalculator::class, 'applyCurrentShiftToAttendance');
        $applyShift->invoke($calculator);

        $this->assertNull($attendance->shift_id);
        $this->assertNull($attendance->shift_code);
        $this->assertNull($attendance->shift_in_time);
        $this->assertNull($attendance->shift_out_time);
        $this->assertFalse($attendance->is_night_shift);
    }

    public function test_flexible_shift_boundaries_follow_the_first_and_last_punches(): void
    {
        DB::table('users')->insert(['id' => 7]);
        $shift = new Shift;
        $shift->is_flaxible = true;
        $attendance = Attendance::year(2026);
        $attendance->user_id = 7;
        $attendance->date = '2026-10-26';
        $attendance->in_time = '2026-10-26 09:15:00';
        $attendance->out_time = '2026-10-26 17:45:00';
        $attendance->setRelation('shift', $shift);

        $calculator = new AttCalculator(new AttendanceLog);
        (new \ReflectionProperty(AttCalculator::class, 'curatt'))->setValue($calculator, $attendance);
        (new \ReflectionProperty(AttCalculator::class, 'shift'))->setValue($calculator, $shift);

        Schema::disableForeignKeyConstraints();
        try {
            (new \ReflectionMethod(AttCalculator::class, 'applyFlexibleShiftTimesToAttendance'))->invoke($calculator);
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        $this->assertSame('2026-10-26 09:15:00', $attendance->fresh()->shift_in_time->format('Y-m-d H:i:s'));
        $this->assertSame('2026-10-26 17:45:00', $attendance->fresh()->shift_out_time->format('Y-m-d H:i:s'));
    }

    public function test_flexible_shift_cutoff_uses_attendance_boundaries_when_shift_times_are_not_configured(): void
    {
        $shift = new Shift;
        $shift->is_flaxible = true;
        $attendance = new Attendance;
        $attendance->shift_in_time = '2026-10-26 09:15:00';
        $attendance->shift_out_time = '2026-10-26 17:45:00';
        $attendance->is_night_shift = false;
        $attendance->setRelation('shift', $shift);

        $calculator = new AttCalculator(new AttendanceLog);
        $cutoffWindow = (new \ReflectionMethod(AttCalculator::class, 'getAttendanceCutoffWindow'))
            ->invoke($calculator, $attendance, 3600);

        $this->assertSame('2026-10-26 09:15:00', $cutoffWindow['start']->format('Y-m-d H:i:s'));
        $this->assertSame('2026-10-26 18:45:00', $cutoffWindow['end']->format('Y-m-d H:i:s'));
    }

    public function test_attendance_work_time_uses_first_to_last_punch_span(): void
    {
        DB::table('users')->insert(['id' => 7]);
        $attendance = Attendance::year(2026);
        $attendance->user_id = 7;
        $attendance->date = '2026-10-26';
        $attendance->in_time = '2026-10-26 08:00:00';
        $attendance->out_time = '2026-10-26 21:25:00';
        Schema::disableForeignKeyConstraints();
        try {
            $attendance->save();
            InOutMuster::year(2026)->create([
                'user_id' => 7,
                'date' => '2026-10-26',
                'work_time' => 120,
                'is_locked' => false,
            ]);
            InOutMuster::year(2026)->create([
                'user_id' => 7,
                'date' => '2026-10-26',
                'work_time' => 240,
                'is_locked' => false,
            ]);
            InOutMuster::year(2026)->create([
                'user_id' => 7,
                'date' => '2026-10-26',
                'work_time' => 90,
                'is_locked' => true,
            ]);
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        $log = new AttendanceLog;
        $log->setAttribute('datetime', Carbon::parse('2026-10-26 17:00:00'));
        $user = new User;
        $user->setAttribute('id', 7);
        $log->setRelation('user', $user);
        $calculator = new AttCalculator($log);
        (new \ReflectionProperty(AttCalculator::class, 'curatt'))->setValue($calculator, $attendance);

        $calculator->syncAttendanceWorkTime();

        $this->assertSame(805, $attendance->fresh()->work_time);
    }

    public function test_flexible_shift_skips_late_early_and_overtime_rules(): void
    {
        DB::table('users')->insert(['id' => 7]);
        $user = new User;
        $user->setAttribute('id', 7);
        $shift = new Shift;
        $shift->is_flaxible = true;
        $attendance = Attendance::year(2026);
        $attendance->user_id = 7;
        $attendance->date = '2026-10-26';
        $attendance->shift_in_time = '2026-10-26 09:00:00';
        $attendance->shift_out_time = '2026-10-26 17:00:00';
        $attendance->in_time = '2026-10-26 09:00:00';
        $attendance->out_time = '2026-10-26 17:00:00';
        $attendance->is_late = true;
        $attendance->is_early = true;
        $attendance->is_over_time = true;
        $attendance->row_overtime_minutes = 60;
        $attendance->total_overtime_minutes = 60;
        Schema::disableForeignKeyConstraints();
        $attendance->save();
        Schema::enableForeignKeyConstraints();
        $attendance->setRelation('shift', $shift);

        $log = new AttendanceLog;
        $log->setAttribute('datetime', Carbon::parse('2026-10-26 17:00:00'));
        $log->setRelation('user', $user);
        $calculator = new AttCalculator($log);
        (new \ReflectionProperty(AttCalculator::class, 'curatt'))->setValue($calculator, $attendance);

        $calculator->checkLateComingRule();
        $calculator->checkEarlyGoingRule();
        $calculator->checkOverTimeRule();

        $savedAttendance = $attendance->fresh();
        $this->assertFalse($savedAttendance->is_late);
        $this->assertFalse($savedAttendance->is_early);
        $this->assertFalse($savedAttendance->is_over_time);
        $this->assertSame(0, $savedAttendance->row_overtime_minutes);
        $this->assertSame(0, $savedAttendance->total_overtime_minutes);
    }

    public function test_flexible_shift_half_day_rule_uses_work_hours_and_ignores_late_and_early_settings(): void
    {
        $halfDayStatus = StatusMaster::create([
            'code' => 'PA',
            'alias' => 'Present + Absent',
            'description' => 'Half-day present',
        ]);
        DB::table('users')->insert(['id' => 7]);
        $user = new User;
        $user->setAttribute('id', 7);
        $rule = new HalfDayRule;
        $rule->setAttribute('status', 1);
        $rule->setAttribute('single_punch_allowed', false);
        $rule->setAttribute('work_hr_less_than_minutes', 360);
        $rule->setAttribute('late_coming_minutes', 1);
        $rule->setAttribute('no_of_late', 1);
        $rule->setAttribute('consecutive_late_coming', 1);
        $rule->setAttribute('early_going_minutes', 1);
        $rule->setAttribute('no_of_early', 1);
        $rule->setAttribute('consecutive_early_going', 1);
        $user->setRelation('half_day_rule', $rule);

        $shift = new Shift;
        $shift->is_flaxible = true;
        $attendance = Attendance::year(2026);
        $attendance->user_id = 7;
        $attendance->date = '2026-10-26';
        $attendance->shift_in_time = '2026-10-26 09:00:00';
        $attendance->shift_out_time = '2026-10-26 13:00:00';
        $attendance->in_time = '2026-10-26 09:00:00';
        $attendance->out_time = '2026-10-26 13:00:00';
        $attendance->work_time = 240;
        $attendance->setRelation('shift', $shift);
        Schema::disableForeignKeyConstraints();
        $attendance->save();
        Schema::enableForeignKeyConstraints();

        $log = new AttendanceLog;
        $log->setAttribute('datetime', Carbon::parse('2026-10-26 13:00:00'));
        $log->setRelation('user', $user);
        $calculator = new AttCalculator($log);
        (new \ReflectionProperty(AttCalculator::class, 'curatt'))->setValue($calculator, $attendance);

        $calculator->checkHalfDayRule();

        $savedAttendance = $attendance->fresh();
        $this->assertTrue($savedAttendance->is_half_day);
        $this->assertSame($halfDayStatus->id, $savedAttendance->status_master_id);
        $this->assertDatabaseHas('process_tags', [
            'taggable_type' => Attendance::class,
            'taggable_id' => $attendance->id,
            'name' => 'Half Day',
        ]);
    }

    public function test_flexible_shift_absent_rule_uses_minimum_work_time_without_late_or_early_rules(): void
    {
        $absentStatus = StatusMaster::create([
            'code' => 'AA',
            'alias' => 'Absent',
            'description' => 'Absent',
        ]);
        DB::table('users')->insert(['id' => 7]);
        $user = new User;
        $user->setAttribute('id', 7);
        $rule = new AbsentRule;
        $rule->setAttribute('status', 1);
        $rule->setAttribute('allow_single_punch', false);
        $rule->setAttribute('work_hr_less_than_minutes', 360);
        $rule->setAttribute('late_coming_minutes', 1);
        $rule->setAttribute('consecutive_late_coming', 1);
        $rule->setAttribute('early_going_minutes', 1);
        $rule->setAttribute('consecutive_early_going', 1);
        $user->setRelation('absent_rule', $rule);

        $shift = new Shift;
        $shift->is_flaxible = true;
        $attendance = Attendance::year(2026);
        $attendance->user_id = 7;
        $attendance->date = '2026-10-26';
        $attendance->shift_in_time = '2026-10-26 09:00:00';
        $attendance->shift_out_time = '2026-10-26 14:00:00';
        $attendance->in_time = '2026-10-26 09:00:00';
        $attendance->out_time = '2026-10-26 14:00:00';
        $attendance->work_time = 300;
        $attendance->setRelation('shift', $shift);
        Schema::disableForeignKeyConstraints();
        $attendance->save();
        Schema::enableForeignKeyConstraints();

        $log = new AttendanceLog;
        $log->setAttribute('datetime', Carbon::parse('2026-10-26 14:00:00'));
        $log->setRelation('user', $user);
        $calculator = new AttCalculator($log);
        (new \ReflectionProperty(AttCalculator::class, 'curatt'))->setValue($calculator, $attendance);

        $calculator->checkAbsentRule();

        $savedAttendance = $attendance->fresh();
        $this->assertTrue($savedAttendance->is_absent);
        $this->assertFalse($savedAttendance->is_half_day);
        $this->assertSame($absentStatus->id, $savedAttendance->status_master_id);
    }

    public function test_night_shift_end_time_moves_to_next_day_without_changing_attendance_date(): void
    {
        $calculator = new AttCalculator(new AttendanceLog);
        $attendance = new Attendance;
        $shift = new Shift;
        $shift->in_time = Carbon::parse('21:00:00');
        $shift->out_time = Carbon::parse('09:00:00');
        $shift->is_night_shift = true;

        $currentAttendance = new \ReflectionProperty(AttCalculator::class, 'curatt');
        $currentAttendance->setValue($calculator, $attendance);
        $assignedShift = new \ReflectionProperty(AttCalculator::class, 'shift');
        $assignedShift->setValue($calculator, $shift);
        $attendanceDate = new \ReflectionProperty(AttCalculator::class, 'attendance_date');
        $attendanceDate->setValue($calculator, '2026-10-25');

        $applyShift = new \ReflectionMethod(AttCalculator::class, 'applyCurrentShiftToAttendance');
        $applyShift->invoke($calculator);

        $this->assertSame('2026-10-25', $attendanceDate->getValue($calculator));
        $this->assertSame('2026-10-25 21:00:00', $attendance->shift_in_time->format('Y-m-d H:i:s'));
        $this->assertSame('2026-10-26 09:00:00', $attendance->shift_out_time->format('Y-m-d H:i:s'));

        $attendance->shift_out_time = Carbon::parse('2026-10-25 09:00:00');
        $normalizeShiftEnd = new \ReflectionMethod(AttCalculator::class, 'normalizeNightShiftEndTime');
        $normalizeShiftEnd->invoke($calculator);

        $this->assertSame('2026-10-26 09:00:00', $attendance->shift_out_time->format('Y-m-d H:i:s'));
    }

    public function test_half_day_check_skips_when_attendance_context_is_incomplete(): void
    {
        $calculator = new AttCalculator(new AttendanceLog, true);

        $calculator->checkHalfDayRule();

        $this->assertStringContainsString('Skipping half-day check', implode(PHP_EOL, $calculator->getReturnLogs()));
    }

    public function test_month_end_check_uses_the_supplied_date(): void
    {
        $calculator = new AttCalculator(new AttendanceLog);

        $this->assertTrue($calculator->isMonthEnd('2026-03-31'));
        $this->assertTrue($calculator->isMonthEnd('2026-04-01'));
        $this->assertFalse($calculator->isMonthEnd('2026-04-15'));
    }

    public function test_half_day_work_period_classifies_first_second_and_unassigned_halves(): void
    {
        $this->assertSame(
            ['PA', 'Half Day | Is First Half'],
            $this->halfDayWorkPeriod('2026-04-15 08:00:00', '2026-04-15 12:00:00', '2026-04-15 08:00:00', '12:00:00', '13:00:00'),
        );
        $this->assertSame(
            ['AP', 'Half Day | Is Second Half'],
            $this->halfDayWorkPeriod('2026-04-15 13:00:00', '2026-04-15 17:00:00', '2026-04-15 08:00:00', '12:00:00', '13:00:00'),
        );
        $this->assertSame(
            ['PA', 'Half Day'],
            $this->halfDayWorkPeriod('2026-04-15 12:15:00', '2026-04-15 12:45:00', '2026-04-15 08:00:00', '12:00:00', '13:00:00'),
        );
    }

    public function test_half_day_work_period_handles_overnight_shift_boundaries(): void
    {
        $this->assertSame(
            ['PA', 'Half Day | Is First Half'],
            $this->halfDayWorkPeriod('2026-04-16 00:00:00', '2026-04-16 02:00:00', '2026-04-15 20:00:00', '02:00:00', '03:00:00'),
        );
        $this->assertSame(
            ['AP', 'Half Day | Is Second Half'],
            $this->halfDayWorkPeriod('2026-04-16 03:00:00', '2026-04-16 06:00:00', '2026-04-15 20:00:00', '02:00:00', '03:00:00'),
        );
    }

    public function test_assigned_half_day_rule_controls_single_punch_behavior(): void
    {
        DB::table('users')->insert(['id' => 7]);
        $statusMaster = StatusMaster::create([
            'code' => 'PP',
            'alias' => 'Present',
            'description' => 'Present',
        ]);
        StatusMaster::create([
            'code' => 'PA',
            'alias' => 'Present + Absent',
            'description' => 'Half-day present',
        ]);
        $shift = new Shift;
        $shift->setAttribute('first_half_end_time', '12:00:00');
        $shift->setAttribute('second_half_start_time', '13:00:00');

        $scenarios = [
            ['rule_status' => 1, 'single_punch_allowed' => true, 'expected_half_day' => false],
            ['rule_status' => 1, 'single_punch_allowed' => false, 'expected_half_day' => true],
            ['rule_status' => 0, 'single_punch_allowed' => false, 'expected_half_day' => false],
        ];

        foreach ($scenarios as $scenario) {
            $rule = new HalfDayRule;
            $rule->setAttribute('status', $scenario['rule_status']);
            $rule->setAttribute('single_punch_allowed', $scenario['single_punch_allowed']);
            $rule->setAttribute('work_hr_less_than_minutes', 0);
            $rule->setAttribute('late_coming_minutes', 0);
            $rule->setAttribute('early_going_minutes', 0);

            $user = new User;
            $user->setAttribute('id', 7);
            $user->setRelation('half_day_rule', $rule);

            $log = new AttendanceLog;
            $log->setAttribute('datetime', Carbon::parse('2026-04-15 08:00:00'));
            $log->setRelation('user', $user);

            $attendance = Attendance::year(2026);
            $attendance->user_id = 7;
            $attendance->date = '2026-04-15';
            $attendance->shift_id = null;
            $attendance->shift_in_time = '2026-04-15 08:00:00';
            $attendance->shift_out_time = '2026-04-15 17:00:00';
            $attendance->in_time = '2026-04-15 08:00:00';
            $attendance->out_time = null;
            $attendance->is_night_shift = false;
            $attendance->is_half_day = false;
            Schema::disableForeignKeyConstraints();
            $attendance->save();
            Schema::enableForeignKeyConstraints();
            $attendance->setRelation('shift', $shift);

            $calculator = new AttCalculator($log);
            (new \ReflectionProperty(AttCalculator::class, 'curatt'))->setValue($calculator, $attendance);

            $calculator->checkHalfDayRule();

            $this->assertSame($scenario['expected_half_day'], $attendance->fresh()->is_half_day);
        }
    }

    public function test_absent_rule_handles_missing_punches_without_crashing(): void
    {
        StatusMaster::create([
            'code' => 'AA',
            'alias' => 'Absent',
            'description' => 'Absent',
        ]);
        [$calculator, $attendance] = $this->calculatorWithAbsentRule();

        $calculator->checkAbsentRule();

        $this->assertTrue($attendance->fresh()->is_absent);
    }

    public function test_absent_rule_flags_control_late_and_early_attendance_markers(): void
    {
        DB::table('status_masters')->insert([
            'code' => 'AA',
            'alias' => 'Absent',
            'description' => 'Absent',
        ]);

        foreach ([
            [
                'date' => '2026-04-15',
                'mark_late' => true,
                'mark_early' => false,
                'expected_late' => true,
                'expected_early' => false,
            ],
            [
                'date' => '2026-04-16',
                'mark_late' => false,
                'mark_early' => true,
                'expected_late' => false,
                'expected_early' => true,
            ],
        ] as $case) {
            [$calculator, $attendance] = $this->calculatorWithAbsentRule(
                ruleAttributes: [
                    'mark_late_on_absent' => $case['mark_late'],
                    'mark_early_on_absent' => $case['mark_early'],
                ],
                attendanceDate: $case['date'],
            );
            $attendance->is_late = true;
            $attendance->is_early = true;
            $attendance->save();
            $attendance->process_tags()->create(['name' => 'Late Coming', 'color' => 'danger']);
            $attendance->process_tags()->create(['name' => 'Early Going', 'color' => 'danger']);

            $calculator->checkAbsentRule();

            $savedAttendance = $attendance->fresh();
            $this->assertTrue((bool) $savedAttendance->is_absent);
            $this->assertSame($case['expected_late'], (bool) $savedAttendance->is_late);
            $this->assertSame($case['expected_early'], (bool) $savedAttendance->is_early);
            $this->assertSame(
                $case['expected_late'],
                DB::table('process_tags')
                    ->where('taggable_type', Attendance::class)
                    ->where('taggable_id', $attendance->id)
                    ->where('name', 'Late Coming')
                    ->exists(),
            );
            $this->assertSame(
                $case['expected_early'],
                DB::table('process_tags')
                    ->where('taggable_type', Attendance::class)
                    ->where('taggable_id', $attendance->id)
                    ->where('name', 'Early Going')
                    ->exists(),
            );
        }
    }

    public function test_absent_rule_skips_single_punch_even_when_rule_allows_it(): void
    {
        StatusMaster::create([
            'code' => 'PP',
            'alias' => 'Present',
            'description' => 'Present',
        ]);
        [$calculator, $attendance] = $this->calculatorWithAbsentRule(7, true, true);

        $calculator->checkAbsentRule();

        $this->assertFalse($attendance->fresh()->is_absent);
        $this->assertNull($attendance->fresh()->status_master_id);
    }

    public function test_absent_rule_requires_positive_work_time_for_two_punches(): void
    {
        StatusMaster::create([
            'code' => 'AA',
            'alias' => 'Absent',
            'description' => 'Absent',
        ]);
        [$calculator, $attendance] = $this->calculatorWithAbsentRule(
            ruleAttributes: ['work_hr_less_than_minutes' => 500],
            punchInTime: '2026-04-15 08:00:00',
            punchOutTime: '2026-04-15 17:00:00',
        );
        $attendance->work_time = 0;
        $attendance->save();

        $calculator->checkAbsentRule();

        $this->assertFalse($attendance->fresh()->is_absent);
    }

    public function test_single_punch_half_day_still_checks_late_and_early_rules(): void
    {
        $halfDayStatus = StatusMaster::create([
            'code' => 'PA',
            'alias' => 'Present + Absent',
            'description' => 'Half-day present',
        ]);
        StatusMaster::create([
            'code' => 'PP',
            'alias' => 'Present',
            'description' => 'Present',
        ]);

        $category = new Category([
            'single_punch_allowed_present' => false,
            'single_punch_allowed_half_day' => true,
        ]);
        $scenarios = [
            [
                'date' => '2026-10-26',
                'in_time' => '2026-10-26 10:00:00',
                'out_time' => null,
                'is_late' => true,
                'is_early' => false,
                'timing_tag' => 'Late Coming',
            ],
            [
                'date' => '2026-10-27',
                'in_time' => null,
                'out_time' => '2026-10-27 15:00:00',
                'is_late' => false,
                'is_early' => true,
                'timing_tag' => 'Early Going',
            ],
        ];

        foreach ($scenarios as $scenario) {
            $user = new User;
            $user->setAttribute('id', 7);
            $user->setRelation('category', $category);

            $lateRule = new LateComingRule;
            $lateRule->setAttribute('status', 1);
            $lateRule->setAttribute('ignore_late_coming_minutes', 0);
            $user->setRelation('late_coming_rule', $lateRule);

            $earlyRule = new EarlyGoingRule;
            $earlyRule->setAttribute('status', 1);
            $earlyRule->setAttribute('ignore_early_going_minutes', 0);
            $user->setRelation('early_going_rule', $earlyRule);

            $attendance = Attendance::year(2026);
            $attendance->user_id = 7;
            $attendance->date = $scenario['date'];
            $attendance->shift_in_time = $scenario['date'].' 09:00:00';
            $attendance->shift_out_time = $scenario['date'].' 17:00:00';
            $attendance->in_time = $scenario['in_time'];
            $attendance->out_time = $scenario['out_time'];
            $attendance->work_time = 0;
            $attendance->is_half_day = false;
            $attendance->is_late = false;
            $attendance->is_early = false;
            $attendance->is_absent = false;
            $attendance->setRelation('shift', new Shift);
            Schema::disableForeignKeyConstraints();
            $attendance->save();
            Schema::enableForeignKeyConstraints();

            DB::table('status_musters')->insert([
                'date' => $scenario['date'],
                'user_id' => 7,
                'day_count' => 0,
                'year' => 2026,
                'is_locked' => false,
            ]);

            $log = new AttendanceLog;
            $log->setAttribute('datetime', Carbon::parse($scenario['date'].' 12:00:00'));
            $log->setRelation('user', $user);
            $calculator = new AttCalculator($log);
            (new \ReflectionProperty(AttCalculator::class, 'curatt'))->setValue($calculator, $attendance);

            $calculator->checkLateComingRule();
            $calculator->checkEarlyGoingRule();
            $calculator->checkHalfDayRule();
            $calculator->checkAbsentRule();

            $savedAttendance = $attendance->fresh();
            $this->assertTrue($savedAttendance->is_half_day);
            $this->assertSame($scenario['is_late'], $savedAttendance->is_late);
            $this->assertSame($scenario['is_early'], $savedAttendance->is_early);
            $this->assertFalse($savedAttendance->is_absent);
            $this->assertSame($halfDayStatus->id, $savedAttendance->status_master_id);
            $this->assertDatabaseHas('process_tags', [
                'taggable_type' => Attendance::class,
                'taggable_id' => $attendance->id,
                'name' => $scenario['timing_tag'],
            ]);
            $this->assertSame(0.5, (float) DB::table('status_musters')
                ->where('user_id', 7)
                ->whereDate('date', $scenario['date'])
                ->value('day_count'));
        }
    }

    public function test_absent_rule_restores_present_status_when_previous_absence_no_longer_applies(): void
    {
        $absentStatus = StatusMaster::create([
            'code' => 'AA',
            'alias' => 'Absent',
            'description' => 'Absent',
        ]);
        $presentStatus = StatusMaster::create([
            'code' => 'PP',
            'alias' => 'Present',
            'description' => 'Present',
        ]);
        [$calculator, $attendance] = $this->calculatorWithAbsentRule(
            punchInTime: '2026-04-15 08:00:00',
            punchOutTime: '2026-04-15 17:00:00',
        );
        $attendance->is_absent = true;
        $attendance->status_master_id = $absentStatus->id;
        $attendance->save();
        $statusMuster = StatusMuster::create([
            'date' => '2026-04-15',
            'user_id' => 7,
            'status_master_id' => $absentStatus->id,
            'day_count' => 0,
            'year' => 2026,
            'is_locked' => false,
        ]);

        $calculator->checkAbsentRule();

        $this->assertFalse($attendance->fresh()->is_absent);
        $this->assertSame($presentStatus->id, $attendance->fresh()->status_master_id);
        $this->assertSame($presentStatus->id, $statusMuster->fresh()->status_master_id);
        $this->assertSame(1.0, $statusMuster->fresh()->day_count);
    }

    public function test_absent_rule_clears_half_day_status_from_attendance_and_muster(): void
    {
        $presentStatus = StatusMaster::create([
            'code' => 'PP',
            'alias' => 'Present',
            'description' => 'Present',
        ]);
        $halfDayStatus = StatusMaster::create([
            'code' => 'PA',
            'alias' => 'Present + Absent',
            'description' => 'Half-day present',
        ]);
        [$calculator, $attendance] = $this->calculatorWithAbsentRule(
            punchInTime: '2026-04-15 08:00:00',
            punchOutTime: '2026-04-15 17:00:00',
        );
        $attendance->is_half_day = true;
        $attendance->status_master_id = $halfDayStatus->id;
        $attendance->save();
        $statusMuster = StatusMuster::create([
            'date' => '2026-04-15',
            'user_id' => 7,
            'status_master_id' => $halfDayStatus->id,
            'day_count' => 0.5,
            'year' => 2026,
            'is_locked' => false,
        ]);

        $calculator->checkAbsentRule();

        $this->assertFalse($attendance->fresh()->is_half_day);
        $this->assertSame($presentStatus->id, $attendance->fresh()->status_master_id);
        $this->assertSame($presentStatus->id, $statusMuster->fresh()->status_master_id);
        $this->assertSame(1.0, $statusMuster->fresh()->day_count);
    }

    public function test_clearing_half_day_status_preserves_overtime_status_in_attendance_and_muster(): void
    {
        $presentStatusId = DB::table('status_masters')->insertGetId([
            'code' => 'PP',
            'alias' => 'Present',
            'description' => 'Present',
        ]);
        $halfDayStatusId = DB::table('status_masters')->insertGetId([
            'code' => 'PA',
            'alias' => 'Present + Absent',
            'description' => 'Half-day present',
        ]);
        $overtimeStatusId = DB::table('status_masters')->insertGetId([
            'code' => 'PPO',
            'alias' => 'Present + Overtime',
            'description' => 'Present with overtime',
        ]);
        [$calculator, $attendance] = $this->calculatorWithAbsentRule(
            punchInTime: '2026-04-15 08:00:00',
            punchOutTime: '2026-04-15 17:00:00',
        );
        $attendance->is_half_day = true;
        $attendance->is_over_time = true;
        $attendance->total_overtime_minutes = 60;
        $attendance->status_master_id = $halfDayStatusId;
        $attendance->save();
        $statusMuster = StatusMuster::create([
            'date' => '2026-04-15',
            'user_id' => 7,
            'status_master_id' => $halfDayStatusId,
            'day_count' => 0.5,
            'year' => 2026,
            'is_locked' => false,
        ]);

        $calculator->checkAbsentRule();

        $this->assertFalse($attendance->fresh()->is_half_day);
        $this->assertSame($overtimeStatusId, $attendance->fresh()->status_master_id);
        $this->assertSame($overtimeStatusId, $statusMuster->fresh()->status_master_id);
        $this->assertSame(1.0, $statusMuster->fresh()->day_count);
        $this->assertNotSame($presentStatusId, $attendance->fresh()->status_master_id);
    }

    public function test_absent_work_hour_threshold_overrides_half_day_rule_result(): void
    {
        $absentStatus = StatusMaster::create([
            'code' => 'AA',
            'alias' => 'Absent',
            'description' => 'Absent',
        ]);
        $halfDayStatus = StatusMaster::create([
            'code' => 'PA',
            'alias' => 'Present + Absent',
            'description' => 'Half-day present',
        ]);
        [$calculator, $attendance] = $this->calculatorWithAbsentRule(
            punchInTime: '2026-04-15 08:00:00',
            punchOutTime: '2026-04-15 09:30:00',
            ruleAttributes: ['work_hr_less_than_minutes' => 200],
        );
        $attendance->is_half_day = true;
        $attendance->status_master_id = $halfDayStatus->id;
        $attendance->save();
        $statusMuster = StatusMuster::create([
            'date' => '2026-04-15',
            'user_id' => 7,
            'status_master_id' => $halfDayStatus->id,
            'day_count' => 0.5,
            'year' => 2026,
            'is_locked' => false,
        ]);
        $calculator->halfdayRuleWorkHourFlag = true;

        $calculator->checkAbsentRule();

        $savedAttendance = $attendance->fresh();
        $this->assertTrue($savedAttendance->is_absent);
        $this->assertFalse($savedAttendance->is_half_day);
        $this->assertSame($absentStatus->id, $savedAttendance->status_master_id);
        $this->assertSame($absentStatus->id, $statusMuster->fresh()->status_master_id);
        $this->assertSame(0.0, $statusMuster->fresh()->day_count);
        $this->assertDatabaseHas('process_tags', [
            'taggable_type' => Attendance::class,
            'taggable_id' => $attendance->id,
            'name' => 'Absent',
        ]);
        $this->assertDatabaseMissing('process_tags', [
            'taggable_type' => Attendance::class,
            'taggable_id' => $attendance->id,
            'name' => 'Half Day',
        ]);
    }

    public function test_absent_rule_does_not_count_early_arrival_as_late(): void
    {
        [$calculator, $attendance] = $this->calculatorWithAbsentRule(
            7,
            punchInTime: '2026-04-15 07:30:00',
            punchOutTime: '2026-04-15 17:00:00',
            ruleAttributes: ['late_coming_minutes' => 5, 'consecutive_late_coming' => 1],
        );

        $calculator->checkAbsentRule();

        $this->assertFalse($attendance->fresh()->is_absent);
    }

    public function test_absent_rule_does_not_count_late_departure_as_early(): void
    {
        [$calculator, $attendance] = $this->calculatorWithAbsentRule(
            7,
            punchInTime: '2026-04-15 08:00:00',
            punchOutTime: '2026-04-15 17:30:00',
            ruleAttributes: ['early_going_minutes' => 5, 'consecutive_early_going' => 1],
        );

        $calculator->checkAbsentRule();

        $this->assertFalse($attendance->fresh()->is_absent);
    }

    public function test_inactive_absent_rule_is_not_applied(): void
    {
        [$calculator, $attendance] = $this->calculatorWithAbsentRule(
            ruleAttributes: ['status' => 0],
        );

        $calculator->checkAbsentRule();

        $this->assertFalse($attendance->fresh()->is_absent);
    }

    public function test_consecutive_late_rule_skips_weekoffs_between_workdays(): void
    {
        StatusMaster::create([
            'code' => 'AA',
            'alias' => 'Absent',
            'description' => 'Absent',
        ]);
        [$calculator, $attendance] = $this->calculatorWithAbsentRule(
            punchInTime: '2026-04-21 08:15:00',
            punchOutTime: '2026-04-21 17:00:00',
            ruleAttributes: ['late_coming_minutes' => 5, 'consecutive_late_coming' => 3],
            attendanceDate: '2026-04-21',
        );
        $this->seedAttendanceDays([
            ['date' => '2026-04-17', 'is_late' => true],
            ['date' => '2026-04-18', 'is_weekoff' => true],
            ['date' => '2026-04-19', 'is_weekoff' => true],
            ['date' => '2026-04-20', 'is_late' => true],
        ]);

        $calculator->checkAbsentRule();

        $this->assertTrue($attendance->fresh()->is_absent);
    }

    public function test_consecutive_early_rule_skips_holidays_between_workdays(): void
    {
        StatusMaster::create([
            'code' => 'AA',
            'alias' => 'Absent',
            'description' => 'Absent',
        ]);
        [$calculator, $attendance] = $this->calculatorWithAbsentRule(
            punchInTime: '2026-04-21 08:00:00',
            punchOutTime: '2026-04-21 16:45:00',
            ruleAttributes: ['early_going_minutes' => 5, 'consecutive_early_going' => 3],
            attendanceDate: '2026-04-21',
        );
        $this->seedAttendanceDays([
            ['date' => '2026-04-17', 'is_early' => true],
            ['date' => '2026-04-18', 'is_holiday' => true],
            ['date' => '2026-04-19', 'is_weekoff' => true],
            ['date' => '2026-04-20', 'is_early' => true],
        ]);

        $calculator->checkAbsentRule();

        $this->assertTrue($attendance->fresh()->is_absent);
    }

    public function test_consecutive_late_rule_is_broken_by_an_on_time_workday(): void
    {
        StatusMaster::create([
            'code' => 'AA',
            'alias' => 'Absent',
            'description' => 'Absent',
        ]);
        [$calculator, $attendance] = $this->calculatorWithAbsentRule(
            punchInTime: '2026-04-21 08:15:00',
            punchOutTime: '2026-04-21 17:00:00',
            ruleAttributes: ['late_coming_minutes' => 5, 'consecutive_late_coming' => 3],
            attendanceDate: '2026-04-21',
        );
        $this->seedAttendanceDays([
            ['date' => '2026-04-17', 'is_late' => true],
            ['date' => '2026-04-18', 'is_weekoff' => true],
            ['date' => '2026-04-19', 'is_weekoff' => true],
            ['date' => '2026-04-20', 'is_late' => false],
        ]);

        $calculator->checkAbsentRule();

        $this->assertFalse($attendance->fresh()->is_absent);
    }

    public function test_absent_rule_is_skipped_when_leave_or_comp_off_is_active(): void
    {
        DB::table('users')->insert(['id' => 7]);
        $leaveId = DB::table('leave_applications')->insertGetId([
            'from_date' => '2026-04-15',
            'to_date' => '2026-04-15',
        ]);
        DB::table('leave_application_users')->insert([
            'leave_application_id' => $leaveId,
            'user_id' => 7,
        ]);
        DB::table('coffs')->insert([
            'user_id' => 8,
            'from_date' => '2026-04-15',
            'to_date' => '2026-04-15',
        ]);

        [$leaveCalculator, $leaveAttendance] = $this->calculatorWithAbsentRule(7);
        [$coffCalculator, $coffAttendance] = $this->calculatorWithAbsentRule(8);

        $leaveCalculator->checkAbsentRule();
        $coffCalculator->checkAbsentRule();

        $this->assertFalse($leaveAttendance->fresh()->is_absent);
        $this->assertFalse($coffAttendance->fresh()->is_absent);
    }

    public function test_short_workday_sets_half_day_attendance_muster_and_first_half_tag(): void
    {
        DB::table('users')->insert(['id' => 7]);
        $statusMaster = StatusMaster::create([
            'code' => 'PA',
            'alias' => 'Present + Absent',
            'description' => 'Half-day present',
        ]);
        $statusMuster = StatusMuster::create([
            'date' => '2026-04-15',
            'user_id' => 7,
            'day_count' => 1,
            'year' => 2026,
            'is_locked' => false,
        ]);

        $rule = new HalfDayRule;
        $rule->setAttribute('status', 1);
        $rule->setAttribute('single_punch_allowed', false);
        $rule->setAttribute('work_hr_less_than_minutes', 300);
        $rule->setAttribute('late_coming_minutes', 0);
        $rule->setAttribute('early_going_minutes', 0);
        $user = new User;
        $user->setAttribute('id', 7);
        $user->setRelation('half_day_rule', $rule);

        $log = new AttendanceLog;
        $log->setAttribute('datetime', Carbon::parse('2026-04-15 08:00:00'));
        $log->setRelation('user', $user);

        $shift = new Shift;
        $shift->setAttribute('first_half_end_time', '12:00:00');
        $shift->setAttribute('second_half_start_time', '13:00:00');
        $attendance = Attendance::year(2026);
        $attendance->user_id = 7;
        $attendance->date = '2026-04-15';
        $attendance->shift_in_time = '2026-04-15 08:00:00';
        $attendance->shift_out_time = '2026-04-15 17:00:00';
        $attendance->in_time = '2026-04-15 08:00:00';
        $attendance->out_time = '2026-04-15 12:00:00';
        $attendance->is_night_shift = false;
        $attendance->is_half_day = false;
        Schema::disableForeignKeyConstraints();
        $attendance->save();
        Schema::enableForeignKeyConstraints();
        $attendance->setRelation('shift', $shift);

        $calculator = new AttCalculator($log);
        (new \ReflectionProperty(AttCalculator::class, 'curatt'))->setValue($calculator, $attendance);

        $calculator->checkHalfDayRule();

        $this->assertTrue($attendance->fresh()->is_half_day);
        $this->assertSame($statusMaster->id, $attendance->fresh()->status_master_id);
        $this->assertSame(0.5, $statusMuster->fresh()->day_count);
        $this->assertSame($statusMaster->id, $statusMuster->fresh()->status_master_id);
        $this->assertDatabaseHas('process_tags', [
            'taggable_type' => Attendance::class,
            'taggable_id' => $attendance->id,
            'name' => 'Half Day | Is First Half',
        ]);
    }

    public function test_half_day_clears_the_timing_flag_for_the_absent_half(): void
    {
        DB::table('users')->insert(['id' => 7]);
        DB::table('status_masters')->insert([
            ['code' => 'PA', 'alias' => 'Present + Absent'],
            ['code' => 'AP', 'alias' => 'Absent + Present'],
        ]);

        $rule = new HalfDayRule;
        $rule->setAttribute('status', 1);
        $rule->setAttribute('single_punch_allowed', false);
        $rule->setAttribute('work_hr_less_than_minutes', 300);
        $rule->setAttribute('late_coming_minutes', 0);
        $rule->setAttribute('early_going_minutes', 0);
        $user = new User;
        $user->setAttribute('id', 7);
        $user->setRelation('half_day_rule', $rule);

        foreach ([
            [
                'date' => '2026-04-15',
                'in' => '08:00:00',
                'out' => '12:00:00',
                'half_day_tag' => 'Half Day | Is First Half',
                'mark_late' => true,
                'mark_early' => false,
                'expected_late' => true,
                'expected_early' => false,
                'cleared_tag' => 'Early Going',
            ],
            [
                'date' => '2026-04-16',
                'in' => '13:00:00',
                'out' => '17:00:00',
                'half_day_tag' => 'Half Day | Is Second Half',
                'mark_late' => false,
                'mark_early' => true,
                'expected_late' => false,
                'expected_early' => true,
                'cleared_tag' => 'Late Coming',
            ],
        ] as $case) {
            $rule->setAttribute('mark_late_on_half_day', $case['mark_late']);
            $rule->setAttribute('mark_early_on_half_day', $case['mark_early']);

            StatusMuster::create([
                'date' => $case['date'],
                'user_id' => 7,
                'day_count' => 1,
                'year' => 2026,
                'is_locked' => false,
            ]);

            $log = new AttendanceLog;
            $log->setAttribute('datetime', Carbon::parse($case['date'].' '.$case['in']));
            $log->setRelation('user', $user);

            $shift = new Shift;
            $shift->setAttribute('first_half_end_time', '12:00:00');
            $shift->setAttribute('second_half_start_time', '13:00:00');
            $attendance = Attendance::year(2026);
            $attendance->user_id = 7;
            $attendance->date = $case['date'];
            $attendance->shift_in_time = $case['date'].' 08:00:00';
            $attendance->shift_out_time = $case['date'].' 17:00:00';
            $attendance->in_time = $case['date'].' '.$case['in'];
            $attendance->out_time = $case['date'].' '.$case['out'];
            $attendance->is_late = true;
            $attendance->is_early = true;
            Schema::disableForeignKeyConstraints();
            $attendance->save();
            Schema::enableForeignKeyConstraints();
            $attendance->setRelation('shift', $shift);
            $attendance->process_tags()->create([
                'name' => 'Late Coming',
                'color' => 'danger',
            ]);
            $attendance->process_tags()->create([
                'name' => 'Early Going',
                'color' => 'danger',
            ]);

            $calculator = new AttCalculator($log);
            (new \ReflectionProperty(AttCalculator::class, 'curatt'))->setValue($calculator, $attendance);

            $calculator->checkHalfDayRule();

            $calculatedAttendance = $attendance->fresh();
            $this->assertTrue((bool) $calculatedAttendance->is_half_day);
            $this->assertSame($case['expected_late'], (bool) $calculatedAttendance->is_late);
            $this->assertSame($case['expected_early'], (bool) $calculatedAttendance->is_early);
            $this->assertDatabaseHas('process_tags', [
                'taggable_type' => Attendance::class,
                'taggable_id' => $attendance->id,
                'name' => $case['half_day_tag'],
            ]);
            $this->assertDatabaseMissing('process_tags', [
                'taggable_type' => Attendance::class,
                'taggable_id' => $attendance->id,
                'name' => $case['cleared_tag'],
            ]);
        }
    }

    public function test_half_day_applies_on_the_configured_late_occurrence(): void
    {
        DB::table('users')->insert(['id' => 7]);
        $statusMaster = StatusMaster::create([
            'code' => 'PA',
            'alias' => 'Present + Absent',
            'description' => 'Half-day present',
        ]);
        Attendance::year(2026);
        Schema::disableForeignKeyConstraints();
        DB::table('attendances2026')->insert([
            [
                'user_id' => 7,
                'date' => '2026-11-06',
                'is_late' => true,
                'is_locked' => false,
            ],
            [
                'user_id' => 7,
                'date' => '2026-11-07',
                'is_half_day' => true,
                'is_locked' => false,
            ],
            [
                'user_id' => 7,
                'date' => '2026-11-09',
                'is_late' => true,
                'is_locked' => false,
            ],
        ]);
        Schema::enableForeignKeyConstraints();

        $rule = new HalfDayRule;
        $rule->setAttribute('status', 1);
        $rule->setAttribute('single_punch_allowed', false);
        $rule->setAttribute('work_hr_less_than_minutes', 0);
        $rule->setAttribute('late_coming_minutes', 5);
        $rule->setAttribute('no_of_late', 3);
        $rule->setAttribute('consecutive_late_coming', 0);
        $rule->setAttribute('early_going_minutes', 0);
        $user = new User;
        $user->setAttribute('id', 7);
        $user->setRelation('half_day_rule', $rule);
        $category = new Category;
        $category->setAttribute('single_punch_allowed_present', false);
        $category->setAttribute('single_punch_allowed_half_day', false);
        $category->setAttribute('reset_halfday_rule_cycle', true);
        $user->setRelation('category', $category);

        $log = new AttendanceLog;
        $log->setAttribute('datetime', Carbon::parse('2026-11-10 08:30:00'));
        $log->setRelation('user', $user);

        $shift = new Shift;
        $shift->setAttribute('first_half_end_time', '12:00:00');
        $shift->setAttribute('second_half_start_time', '13:00:00');
        $attendance = Attendance::year(2026);
        $attendance->user_id = 7;
        $attendance->date = '2026-11-10';
        $attendance->shift_in_time = '2026-11-10 08:00:00';
        $attendance->shift_out_time = '2026-11-10 17:00:00';
        $attendance->in_time = '2026-11-10 08:30:00';
        $attendance->out_time = null;
        $attendance->is_late = true;
        $attendance->is_early = false;
        $attendance->is_night_shift = false;
        $attendance->is_half_day = false;
        Schema::disableForeignKeyConstraints();
        $attendance->save();
        Schema::enableForeignKeyConstraints();
        $attendance->setRelation('shift', $shift);

        $calculator = new AttCalculator($log);
        (new \ReflectionProperty(AttCalculator::class, 'curatt'))->setValue($calculator, $attendance);

        $calculator->checkHalfDayRule();

        $this->assertTrue($attendance->fresh()->is_half_day);
        $this->assertSame($statusMaster->id, $attendance->fresh()->status_master_id);
    }

    public function test_status_muster_half_day_increment_is_idempotent(): void
    {
        $statusMaster = StatusMaster::create([
            'code' => 'PCO',
            'alias' => 'Present + C-off',
            'description' => 'Present with compensatory off',
        ]);
        $statusMuster = StatusMuster::create([
            'date' => '2026-01-02',
            'user_id' => 7,
            'day_count' => 0,
            'year' => 2026,
            'is_locked' => false,
        ]);

        $user = new User;
        $user->setAttribute('id', 7);
        $log = new AttendanceLog;
        $log->setAttribute('datetime', Carbon::parse('2026-01-02 08:00:00'));
        $log->setRelation('user', $user);
        $calculator = new AttCalculator($log);
        $updateStatusMuster = new \ReflectionMethod(AttCalculator::class, 'updateStatusMuster');

        $updateStatusMuster->invoke($calculator, 'PCO', 0.5, true);
        $updateStatusMuster->invoke($calculator, 'PCO', 0.5, true);

        $this->assertSame(0.5, $statusMuster->fresh()->day_count);
        $this->assertSame($statusMaster->id, $statusMuster->fresh()->status_master_id);
    }

    public function test_status_muster_update_skips_when_unlocked_muster_is_missing(): void
    {
        StatusMaster::create([
            'code' => 'PCO',
            'alias' => 'Present + C-off',
            'description' => 'Present with compensatory off',
        ]);

        $user = new User;
        $user->setAttribute('id', 7);
        $log = new AttendanceLog;
        $log->setAttribute('datetime', Carbon::parse('2026-01-02 08:00:00'));
        $log->setRelation('user', $user);
        $calculator = new AttCalculator($log);
        $updateStatusMuster = new \ReflectionMethod(AttCalculator::class, 'updateStatusMuster');

        $updateStatusMuster->invoke($calculator, 'PCO', 0.5, true);

        $this->assertDatabaseCount('status_musters', 0);
    }

    private function createExistingAttendanceForPunchReprocessing(string $inTime, string $outTime): void
    {
        DB::table('users')->insert(['id' => 7]);

        Schema::create('attendances2026', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->date('date');
            $table->dateTime('in_time')->nullable();
            $table->dateTime('out_time')->nullable();
            $table->boolean('is_locked')->default(false);
            $table->timestamps();
        });
        Schema::create('in_out_musters2026', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->date('date');
            $table->dateTime('in_time')->nullable();
            $table->dateTime('out_time')->nullable();
            $table->boolean('is_locked')->default(false);
            $table->timestamps();
        });

        Attendance::year(2026);
        InOutMuster::year(2026);

        DB::table('attendances2026')->insert([
            'user_id' => 7,
            'date' => '2026-03-10',
            'in_time' => $inTime,
            'out_time' => $outTime,
            'is_locked' => false,
        ]);
        DB::table('in_out_musters2026')->insert([
            'user_id' => 7,
            'date' => '2026-03-10',
            'in_time' => $inTime,
            'out_time' => $outTime,
            'is_locked' => false,
        ]);
    }

    private function calculatorWithPreviousPunch(string $previousDatetime, bool $previousIsOut, string $currentDatetime, int $userId = 7): AttCalculator
    {
        $user = new User;
        $user->setAttribute('id', $userId);
        $log = new AttendanceLog;
        $log->setAttribute('is_manual', false);
        $log->setAttribute('debug_me', true);
        $log->setAttribute('datetime', Carbon::parse($currentDatetime));
        $log->setRelation('user', $user);

        $previousLog = new AttendanceLog;
        $previousLog->setAttribute('id', 1000 + $userId);
        $previousLog->setAttribute('datetime', Carbon::parse($previousDatetime));
        $previousLog->setAttribute('is_out', $previousIsOut);

        $calculator = new AttCalculator($log, true);
        (new \ReflectionProperty(AttCalculator::class, 'prv_log'))->setValue($calculator, $previousLog);

        return $calculator;
    }

    private function createPreviousAttendanceForPunch(
        AttCalculator $calculator,
        Shift $shift,
        string $attendanceDate,
        int $userId = 7,
        ?string $inTime = null,
    ): void
    {
        $year = Carbon::parse($attendanceDate)->year;
        $table = 'attendances'.$year;

        if (! Schema::hasTable($table)) {
            Schema::create($table, function ($table): void {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->date('date');
                $table->unsignedBigInteger('shift_id')->nullable();
                $table->dateTime('shift_in_time')->nullable();
                $table->dateTime('shift_out_time')->nullable();
                $table->dateTime('in_time')->nullable();
                $table->dateTime('out_time')->nullable();
                $table->unsignedBigInteger('out_log_id')->nullable();
                $table->unsignedInteger('late_minutes')->default(0);
                $table->unsignedInteger('early_minutes')->default(0);
                $table->boolean('is_night_shift')->default(false);
                $table->unsignedBigInteger('in_log_id')->nullable();
                $table->boolean('is_locked')->default(false);
                $table->timestamps();
            });
        }

        $shiftStart = Carbon::parse($attendanceDate)
            ->setTimeFromTimeString($shift->in_time->format('H:i:s'));
        $shiftEnd = Carbon::parse($attendanceDate)
            ->setTimeFromTimeString($shift->out_time->format('H:i:s'));

        if ($shift->is_night_shift && $shiftEnd->lessThanOrEqualTo($shiftStart)) {
            $shiftEnd->addDay();
        }

        $previousLog = (new \ReflectionProperty(AttCalculator::class, 'prv_log'))->getValue($calculator);
        DB::table($table)->insert([
            'user_id' => $userId,
            'date' => $attendanceDate,
            'shift_id' => $shift->id,
            'shift_in_time' => $shiftStart,
            'shift_out_time' => $shiftEnd,
            'is_night_shift' => $shift->is_night_shift,
            'in_time' => $inTime === null ? $previousLog->datetime : Carbon::parse($inTime),
            'in_log_id' => $previousLog->id,
            'is_locked' => false,
        ]);
    }

    private function setCalculatorMachineDirection(AttCalculator $calculator, string $direction): void
    {
        $machine = new Machine;
        $machine->setAttribute('access_direction', $direction);
        (new \ReflectionProperty(AttCalculator::class, 'machine'))->setValue($calculator, $machine);
    }

    private function calculatorWithAbsentRule(
        int $userId = 7,
        bool $allowSinglePunch = false,
        bool $withPunchIn = false,
        ?string $punchInTime = null,
        ?string $punchOutTime = null,
        array $ruleAttributes = [],
        string $attendanceDate = '2026-04-15',
    ): array {
        if (! DB::table('users')->where('id', $userId)->exists()) {
            DB::table('users')->insert(['id' => $userId]);
        }

        $user = new User;
        $user->setAttribute('id', $userId);
        $absentRule = new AbsentRule;
        $absentRule->setAttribute('status', 1);
        $absentRule->setAttribute('allow_single_punch', $allowSinglePunch);
        $absentRule->setAttribute('work_hr_less_than_minutes', 0);
        $absentRule->setAttribute('late_coming_minutes', 0);
        $absentRule->setAttribute('early_going_minutes', 0);
        foreach ($ruleAttributes as $attribute => $value) {
            $absentRule->setAttribute($attribute, $value);
        }
        $user->setRelation('absent_rule', $absentRule);

        $log = new AttendanceLog;
        $log->setAttribute('datetime', Carbon::parse($attendanceDate.' 08:00:00'));
        $log->setRelation('user', $user);

        $attendance = Attendance::year(2026);
        $attendance->user_id = $userId;
        $attendance->date = $attendanceDate;
        $attendance->shift_in_time = $attendanceDate.' 08:00:00';
        $attendance->shift_out_time = $attendanceDate.' 17:00:00';
        $attendance->in_time = $withPunchIn ? ($punchInTime ?? $attendanceDate.' 08:00:00') : $punchInTime;
        $attendance->out_time = $punchOutTime;
        $attendance->is_absent = false;
        $attendance->is_half_day = false;
        $attendance->work_time = $punchInTime !== null && $punchOutTime !== null
            ? Carbon::parse($punchInTime)->diffInMinutes(Carbon::parse($punchOutTime))
            : 0;
        Schema::disableForeignKeyConstraints();
        $attendance->save();
        Schema::enableForeignKeyConstraints();

        $shift = new Shift;
        $attendance->setRelation('shift', $shift);

        $calculator = new AttCalculator($log);
        (new \ReflectionProperty(AttCalculator::class, 'curatt'))->setValue($calculator, $attendance);

        return [$calculator, $attendance];
    }

    private function seedAttendanceDays(array $days, int $userId = 7): void
    {
        Schema::disableForeignKeyConstraints();
        try {
            foreach ($days as $day) {
                DB::table('attendances2026')->insert(array_merge([
                    'user_id' => $userId,
                    'is_locked' => false,
                    'is_weekoff' => false,
                    'is_holiday' => false,
                    'is_late' => false,
                    'is_early' => false,
                ], $day));
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }

    private function getCalculatorLog(AttCalculator $calculator): AttendanceLog
    {
        return (new \ReflectionProperty(AttCalculator::class, 'log'))->getValue($calculator);
    }

    private function halfDayWorkPeriod(
        string $punchIn,
        string $punchOut,
        string $shiftIn,
        string $firstHalfEnd,
        string $secondHalfStart,
    ): array {
        $calculator = new AttCalculator(new AttendanceLog);
        $shift = new Shift;
        $shift->setAttribute('first_half_end_time', $firstHalfEnd);
        $shift->setAttribute('second_half_start_time', $secondHalfStart);

        $attendanceContext = new \stdClass;
        $attendanceContext->shift = $shift;
        (new \ReflectionProperty(AttCalculator::class, 'curatt'))->setValue($calculator, $attendanceContext);

        $method = new \ReflectionMethod(AttCalculator::class, 'halfDayWorkPeriod');

        return $method->invoke(
            $calculator,
            Carbon::parse($punchIn),
            Carbon::parse($punchOut),
            Carbon::parse($shiftIn),
        );
    }
}
