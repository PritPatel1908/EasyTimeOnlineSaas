<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Attendance\AttCalculator;
use App\Http\Requests\Tenant\CategoryRequestRules;
use App\Jobs\Tenant\ApproveUserManualAttendance;
use App\Models\Tenant\AbsentRule;
use App\Models\Tenant\Attendance;
use App\Models\Tenant\AttendanceLog;
use App\Models\Tenant\Category;
use App\Models\Tenant\EarlyGoingRule;
use App\Models\Tenant\HalfDayRule;
use App\Models\Tenant\LateComingRule;
use App\Models\Tenant\OvertimeRule;
use App\Models\Tenant\Shift;
use App\Models\Tenant\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use ReflectionMethod;
use ReflectionProperty;
use Tests\TestCase;

class AttendanceCategoryCalculationTest extends TestCase
{
    private string $originalDefaultConnection;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalDefaultConnection = (string) config('database.default');
        config([
            'database.connections.attendance_category_test' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => false,
            ],
            'database.default' => 'attendance_category_test',
        ]);
        DB::purge('attendance_category_test');

        DB::statement('PRAGMA foreign_keys = OFF');
        Schema::dropIfExists('attendances2025');
        Schema::dropIfExists('attendances2026');
        Schema::dropIfExists('attendance_logs');
        Schema::dropIfExists('c_off_against_wo_hl_slabs');
        Schema::dropIfExists('c_off_against_ot_slabs');
        Schema::dropIfExists('overtime_slabs');
        Schema::dropIfExists('status_masters');
        Schema::dropIfExists('status_musters');
        Schema::dropIfExists('week_off_musters');
        Schema::dropIfExists('process_tags');
        Schema::create('attendance_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->dateTime('datetime')->nullable();
            $table->boolean('is_out')->default(false);
            $table->boolean('is_ignored')->default(false);
            $table->softDeletes();
        });
        Schema::create('c_off_against_wo_hl_slabs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('category_id');
            $table->decimal('credit_days', 10, 2)->nullable();
            $table->time('from_time')->nullable();
            $table->time('to_time')->nullable();
            $table->timestamps();
        });
        Schema::create('c_off_against_ot_slabs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('category_id');
            $table->decimal('credit_days', 10, 2)->nullable();
            $table->decimal('from_hours', 10, 2)->nullable();
            $table->decimal('to_hours', 10, 2)->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        DB::purge('attendance_category_test');
        config(['database.default' => $this->originalDefaultConnection]);
        config()->offsetUnset('database.connections.attendance_category_test');

        parent::tearDown();
    }

    public function test_worked_time_on_paid_week_off_is_converted_to_c_off_credit_days(): void
    {
        $category = $this->category([
            'is_eligible_for_c_off' => true,
            'is_week_off_paid' => true,
        ]);
        DB::table('c_off_against_wo_hl_slabs')->insert([
            'category_id' => $category->id,
            'credit_days' => 1.25,
            'from_time' => '07:00:00',
            'to_time' => '09:00:00',
        ]);

        $attendance = $this->attendance([
            'is_weekoff' => true,
            'in_time' => '2026-10-25 09:00:00',
            'out_time' => '2026-10-25 17:00:00',
        ]);
        $calculator = $this->calculator($category, $attendance);

        $calculator->syncAttendanceWorkTime();

        $this->assertSame(480, $attendance->fresh()->work_time);
        $this->assertSame('1.25', $attendance->fresh()->c_off_days);
        $this->assertTrue($attendance->fresh()->is_coff);
        $this->assertSame('1.25', $attendance->fresh()->coff_credit_dayes);
        $this->assertTrue(Schema::hasColumn('attendances2026', 'c_off_days'));
        $this->assertTrue(Schema::hasColumn('attendances2026', 'is_coff'));
        $this->assertTrue(Schema::hasColumn('attendances2026', 'coff_credit_dayes'));
    }

    public function test_public_holiday_c_off_slab_credit_is_doubled_when_enabled(): void
    {
        $category = $this->category([
            'is_eligible_for_c_off' => true,
            'is_holiday_paid' => true,
            'give_double_coff_in_public_holiday' => true,
        ]);
        DB::table('c_off_against_wo_hl_slabs')->insert([
            'category_id' => $category->id,
            'credit_days' => 0.5,
            'from_time' => '04:00:00',
            'to_time' => '08:00:00',
        ]);

        $attendance = $this->attendance([
            'is_holiday' => true,
            'in_time' => '2026-10-26 09:00:00',
            'out_time' => '2026-10-26 17:00:00',
        ]);
        $calculator = $this->calculator($category, $attendance);

        $calculator->syncAttendanceWorkTime();

        $this->assertSame('1.00', $attendance->fresh()->c_off_days);
    }

    public function test_ignored_before_and_after_shift_punches_are_clipped_to_shift_boundaries(): void
    {
        $category = $this->category(['ignore_before_after_shift_punch' => true]);
        $attendance = $this->attendance([
            'in_time' => '2026-10-25 08:00:00',
            'out_time' => '2026-10-25 18:00:00',
        ]);
        $calculator = $this->calculator($category, $attendance);

        $calculator->syncAttendanceWorkTime();

        $attendance->refresh();
        $this->assertSame('2026-10-25 09:00:00', $attendance->in_time->format('Y-m-d H:i:s'));
        $this->assertSame('2026-10-25 17:00:00', $attendance->out_time->format('Y-m-d H:i:s'));
        $this->assertSame(480, $attendance->work_time);
    }

    public function test_fix_work_hours_value_is_used_only_when_punch_duration_exceeds_shift_duration(): void
    {
        $category = $this->category([
            'fix_work_hours' => true,
            'fix_work_hours_value' => '07:30',
        ]);
        $attendance = $this->attendance([
            'in_time' => '2026-10-25 08:00:00',
            'out_time' => '2026-10-25 18:00:00',
        ]);

        $this->assertSame(450, $this->fixedWorkTime($category, $attendance, 600));
    }

    public function test_custom_fix_work_hours_caps_attendance_when_work_time_exceeds_custom_value_but_not_shift(): void
    {
        $category = $this->category([
            'fix_work_hours' => true,
            'fix_work_hours_value' => '06:00',
        ]);
        $attendance = $this->attendance([
            'in_time' => '2026-10-25 09:00:00',
            'out_time' => '2026-10-25 16:00:00',
        ]);

        $this->assertSame(360, $this->fixedWorkTime($category, $attendance, 420));
    }

    public function test_sync_attendance_work_time_rounds_to_the_nearest_minute(): void
    {
        $category = $this->category();
        $attendance = $this->attendance([
            'in_time' => '2026-10-25 09:00:30',
            'out_time' => '2026-10-25 17:00:29',
        ]);
        $calculator = $this->calculator($category, $attendance);

        $calculator->syncAttendanceWorkTime();

        $this->assertSame(480, $attendance->fresh()->work_time);
    }

    public function test_fix_work_hours_value_accepts_hhmm_and_decimal_hours(): void
    {
        $rules = CategoryRequestRules::rules();
        $valueRule = ['fix_work_hours_value' => $rules['fix_work_hours_value']];
        foreach (['07:30', '7.5'] as $value) {
            $validator = Validator::make([
                'fix_work_hours' => '1',
                'fix_work_hours_as_per_shift' => '0',
                'fix_work_hours_value' => $value,
            ], $valueRule);

            $this->assertTrue($validator->passes(), $value);
        }

        $invalid = Validator::make([
            'fix_work_hours' => '1',
            'fix_work_hours_as_per_shift' => '0',
            'fix_work_hours_value' => '07:90',
        ], $valueRule);
        $this->assertFalse($invalid->passes());
    }

    public function test_female_short_leave_extra_limit_fields_are_required_when_enabled(): void
    {
        $rules = CategoryRequestRules::rules();
        $validator = Validator::make([
            'add_extra_limit_for_female_employees' => '1',
        ], array_intersect_key($rules, array_flip([
            'extra_maximum_hours_of_short_leaves',
            'extra_maximum_hours_of_short_leaves_allowed_per_application',
            'extra_maximum_occurrence_of_short_leave_in_a_month',
        ])));

        $this->assertFalse($validator->passes());
        $this->assertArrayHasKey('extra_maximum_hours_of_short_leaves', $validator->errors()->toArray());
        $this->assertArrayHasKey('extra_maximum_hours_of_short_leaves_allowed_per_application', $validator->errors()->toArray());
        $this->assertArrayHasKey('extra_maximum_occurrence_of_short_leave_in_a_month', $validator->errors()->toArray());
    }

    public function test_break_punches_override_the_scheduled_break_duration(): void
    {
        $category = $this->category(['ignore_break_in_attendance' => true]);
        $attendance = $this->attendance([
            'in_time' => '2026-10-25 09:00:00',
            'out_time' => '2026-10-25 17:00:00',
        ]);
        $shift = new Shift([
            'brack_start_time' => '13:00:00',
            'brack_end_time' => '14:00:00',
        ]);
        $attendance->setRelation('shift', $shift);
        DB::table('attendance_logs')->insert([
            ['user_id' => 25, 'datetime' => '2026-10-25 13:15:00', 'is_out' => true],
            ['user_id' => 25, 'datetime' => '2026-10-25 13:45:00', 'is_out' => false],
        ]);
        $calculator = $this->calculator($category, $attendance);

        $calculator->syncAttendanceWorkTime();

        $this->assertSame(450, $attendance->fresh()->work_time);
    }

    public function test_scheduled_break_is_deducted_when_no_break_punches_are_recorded(): void
    {
        $category = $this->category(['ignore_break_in_attendance' => true]);
        $attendance = $this->attendance([
            'in_time' => '2026-10-25 09:00:00',
            'out_time' => '2026-10-25 17:00:00',
        ]);
        $attendance->setRelation('shift', new Shift([
            'brack_start_time' => '13:00:00',
            'brack_end_time' => '14:00:00',
        ]));
        $calculator = $this->calculator($category, $attendance);

        $calculator->syncAttendanceWorkTime();

        $this->assertSame(420, $attendance->fresh()->work_time);
    }

    public function test_fix_work_hours_as_per_shift_caps_long_work_time_to_shift_duration(): void
    {
        $category = $this->category([
            'fix_work_hours' => true,
            'fix_work_hours_as_per_shift' => true,
            'fix_work_hours_value' => '06:00',
        ]);
        $attendance = $this->attendance([
            'in_time' => '2026-10-25 08:00:00',
            'out_time' => '2026-10-25 18:00:00',
        ]);

        $this->assertSame(480, $this->fixedWorkTime($category, $attendance, 600));
    }

    public function test_fix_work_hours_as_per_shift_skips_overtime(): void
    {
        Schema::create('process_tags', function (Blueprint $table): void {
            $table->id();
            $table->morphs('taggable');
            $table->string('name');
            $table->string('color')->nullable();
            $table->string('icon')->nullable();
            $table->timestamps();
        });

        $category = $this->category([
            'fix_work_hours' => true,
            'fix_work_hours_as_per_shift' => true,
        ]);
        $attendance = $this->attendance([
            'in_time' => '2026-10-25 08:00:00',
            'out_time' => '2026-10-25 18:00:00',
            'is_over_time' => true,
            'row_overtime_minutes' => 60,
            'total_overtime_minutes' => 60,
        ]);
        $attendance->process_tags()->create([
            'name' => 'Overtime',
            'color' => 'danger',
            'icon' => 'heroicon-o-document-duplicate',
        ]);
        $calculator = $this->calculator($category, $attendance);

        $calculator->checkOverTimeRule();

        $attendance->refresh();
        $this->assertFalse($attendance->is_over_time);
        $this->assertSame(0, $attendance->row_overtime_minutes);
        $this->assertSame(0, $attendance->total_overtime_minutes);
        $this->assertSame(0, $attendance->process_tags()->where('name', 'Overtime')->count());
    }

    public function test_week_off_work_time_is_overtime_and_public_holiday_ot_is_doubled(): void
    {
        Schema::create('overtime_slabs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('overtime_rule_id');
            $table->string('value_from')->nullable();
            $table->string('value_to')->nullable();
            $table->string('head_value')->nullable();
            $table->decimal('decimal_value', 10, 2)->nullable();
        });
        Schema::create('status_masters', function (Blueprint $table): void {
            $table->id();
            $table->string('code');
            $table->string('alias')->nullable();
            $table->string('description')->nullable();
            $table->timestamps();
        });
        Schema::create('status_musters', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->date('date');
            $table->unsignedBigInteger('status_master_id')->nullable();
            $table->decimal('day_count', 5, 2)->default(0);
            $table->boolean('is_locked')->default(false);
            $table->timestamps();
        });
        Schema::create('process_tags', function (Blueprint $table): void {
            $table->id();
            $table->morphs('taggable');
            $table->string('name');
            $table->string('color')->nullable();
            $table->string('icon')->nullable();
            $table->timestamps();
        });
        DB::table('status_masters')->insert([
            'code' => 'PPO',
            'alias' => 'Overtime',
            'description' => 'Overtime',
        ]);
        DB::table('status_musters')->insert([
            'user_id' => 25,
            'date' => '2026-10-25',
            'day_count' => 0,
            'is_locked' => false,
        ]);

        $category = $this->category([
            'is_eligible_for_c_off' => true,
            'is_week_off_paid' => true,
            'is_holiday_paid' => true,
            'regular_ot_on_wo' => true,
            'give_double_ot_in_public_holiday' => true,
        ]);
        DB::table('c_off_against_wo_hl_slabs')->insert([
            'category_id' => $category->id,
            'credit_days' => 0.25,
            'from_time' => '04:00:00',
            'to_time' => '08:00:00',
        ]);
        $attendance = $this->attendance([
            'is_weekoff' => true,
            'is_holiday' => true,
            'work_time' => 480,
        ]);
        $calculator = $this->calculator($category, $attendance);

        $calculator->checkOverTimeRule();

        $attendance->refresh();
        $this->assertSame(480, $attendance->row_overtime_minutes);
        $this->assertSame(960, $attendance->total_overtime_minutes);
        $this->assertTrue($attendance->is_over_time);
        $this->assertTrue($attendance->is_coff);
        $this->assertSame('0.50', $attendance->coff_credit_dayes);
    }

    public function test_regular_overtime_awards_c_off_from_the_matching_category_slab(): void
    {
        Schema::create('status_masters', function (Blueprint $table): void {
            $table->id();
            $table->string('code');
        });
        Schema::create('status_musters', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->date('date');
            $table->unsignedBigInteger('status_master_id')->nullable();
            $table->decimal('day_count', 5, 2)->default(0);
            $table->boolean('is_locked')->default(false);
        });
        Schema::create('process_tags', function (Blueprint $table): void {
            $table->id();
            $table->morphs('taggable');
            $table->string('name');
            $table->string('color')->nullable();
            $table->string('icon')->nullable();
            $table->timestamps();
        });
        DB::table('status_masters')->insert(['code' => 'PPO']);

        $category = $this->category(['is_eligible_for_c_off' => true]);
        DB::table('c_off_against_ot_slabs')->insert([
            'category_id' => $category->id,
            'credit_days' => 0.5,
            'from_hours' => 1,
            'to_hours' => 2,
        ]);
        $attendance = $this->attendance([
            'in_time' => '2026-10-25 09:00:00',
            'out_time' => '2026-10-25 18:00:00',
        ]);
        $calculator = $this->calculator($category, $attendance);

        $calculator->checkOverTimeRule();

        $attendance->refresh();
        $this->assertSame(60, $attendance->row_overtime_minutes);
        $this->assertSame(60, $attendance->total_overtime_minutes);
        $this->assertTrue($attendance->is_over_time);
        $this->assertTrue($attendance->is_coff);
        $this->assertSame('0.50', $attendance->coff_credit_dayes);
    }

    public function test_week_off_overtime_uses_all_work_minutes_with_and_without_slabs(): void
    {
        Schema::create('overtime_slabs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('overtime_rule_id');
            $table->string('value_from')->nullable();
            $table->string('value_to')->nullable();
            $table->string('head_value')->nullable();
            $table->decimal('decimal_value', 10, 2)->nullable();
        });
        Schema::create('status_masters', function (Blueprint $table): void {
            $table->id();
            $table->string('code');
            $table->string('alias')->nullable();
            $table->string('description')->nullable();
            $table->timestamps();
        });
        Schema::create('status_musters', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->date('date');
            $table->unsignedBigInteger('status_master_id')->nullable();
            $table->decimal('day_count', 5, 2)->default(0);
            $table->boolean('is_locked')->default(false);
            $table->timestamps();
        });
        Schema::create('process_tags', function (Blueprint $table): void {
            $table->id();
            $table->morphs('taggable');
            $table->string('name');
            $table->string('color')->nullable();
            $table->string('icon')->nullable();
            $table->timestamps();
        });
        DB::table('status_masters')->insert([
            'code' => 'PPO',
            'alias' => 'Overtime',
            'description' => 'Overtime',
        ]);
        DB::table('status_musters')->insert([
            'user_id' => 25,
            'date' => '2026-10-25',
            'day_count' => 0,
            'is_locked' => false,
        ]);

        $category = $this->category(['regular_ot_on_wo' => true]);
        $attendance = $this->attendance([
            'is_weekoff' => true,
            'work_time' => 480,
        ]);
        $overtimeRule = new OvertimeRule([
            'ignore_late_going' => true,
            'ignore_late_going_overtime' => 60,
            'ignore_overtime' => 120,
        ]);
        $overtimeRule->id = 7;
        DB::table('overtime_slabs')->insert([
            'overtime_rule_id' => $overtimeRule->id,
            'value_from' => '04:00:00',
            'value_to' => '08:00:00',
            'head_value' => '03:00:00',
        ]);

        $calculator = $this->calculator($category, $attendance, $overtimeRule);
        $calculator->checkOverTimeRule();

        $attendance->refresh();
        $this->assertSame(480, $attendance->row_overtime_minutes);
        $this->assertSame(180, $attendance->total_overtime_minutes);
        $this->assertTrue($attendance->is_over_time);

        DB::table('overtime_slabs')->delete();
        $calculator->checkOverTimeRule();

        $attendance->refresh();
        $this->assertSame(480, $attendance->row_overtime_minutes);
        $this->assertSame(480, $attendance->total_overtime_minutes);
        $this->assertTrue($attendance->is_over_time);
    }

    public function test_zero_value_overtime_slab_does_not_credit_calculated_overtime(): void
    {
        Schema::create('overtime_slabs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('overtime_rule_id');
            $table->string('value_from')->nullable();
            $table->string('value_to')->nullable();
            $table->string('head_value')->nullable();
            $table->decimal('decimal_value', 10, 2)->nullable();
        });
        Schema::create('process_tags', function (Blueprint $table): void {
            $table->id();
            $table->morphs('taggable');
            $table->string('name');
            $table->string('color')->nullable();
            $table->string('icon')->nullable();
            $table->timestamps();
        });
        DB::table('overtime_slabs')->insert([
            'overtime_rule_id' => 7,
            'value_from' => '00:01:00',
            'value_to' => '01:00:00',
            'head_value' => '00:00:00',
        ]);

        $attendance = $this->attendance([
            'shift_in_time' => '2026-10-25 09:00:00',
            'shift_out_time' => '2026-10-25 17:00:00',
            'in_time' => '2026-10-25 08:00:00',
            'out_time' => '2026-10-25 17:00:00',
        ]);
        $overtimeRule = new OvertimeRule([
            'ignore_early_come_minutes' => 30,
        ]);
        $overtimeRule->id = 7;
        $calculator = $this->calculator($this->category(), $attendance, $overtimeRule);

        $calculator->checkOverTimeRule();

        $attendance->refresh();
        $this->assertSame(30, $attendance->row_overtime_minutes);
        $this->assertSame(0, $attendance->total_overtime_minutes);
        $this->assertFalse($attendance->is_over_time);
        $this->assertSame(0, $attendance->process_tags()->where('name', 'Overtime')->count());
    }

    public function test_manual_attendance_zero_value_overtime_slab_does_not_credit_calculated_overtime(): void
    {
        Schema::create('overtime_slabs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('overtime_rule_id');
            $table->string('value_from')->nullable();
            $table->string('value_to')->nullable();
            $table->string('head_value')->nullable();
            $table->decimal('decimal_value', 10, 2)->nullable();
        });
        Schema::create('process_tags', function (Blueprint $table): void {
            $table->id();
            $table->morphs('taggable');
            $table->string('name');
            $table->string('color')->nullable();
            $table->string('icon')->nullable();
            $table->timestamps();
        });
        Schema::create('status_musters', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->date('date');
            $table->boolean('is_locked')->default(false);
            $table->unsignedBigInteger('status_master_id')->nullable();
            $table->decimal('day_count', 5, 2)->default(0);
        });
        DB::table('overtime_slabs')->insert([
            'overtime_rule_id' => 7,
            'value_from' => '00:01:00',
            'value_to' => '01:00:00',
            'head_value' => '00:00:00',
        ]);

        $attendance = $this->attendance([
            'shift_in_time' => '2026-10-25 09:00:00',
            'shift_out_time' => '2026-10-25 17:00:00',
            'in_time' => '2026-10-25 08:00:00',
            'out_time' => '2026-10-25 17:00:00',
        ]);
        $overtimeRule = new OvertimeRule([
            'ignore_early_come_minutes' => 30,
        ]);
        $overtimeRule->id = 7;
        $user = new User;
        $user->id = 25;
        $user->setRelation('overtime_rule', $overtimeRule);
        $manualAttendance = (object) [
            'id' => 1,
            'in_time' => Carbon::parse('2026-10-25 08:00:00'),
        ];
        $job = new ApproveUserManualAttendance($manualAttendance);
        $job->curatt = $attendance;
        $userProperty = new ReflectionProperty(ApproveUserManualAttendance::class, 'user');
        $userProperty->setAccessible(true);
        $userProperty->setValue($job, $user);

        $job->checkOverTimeRule();

        $attendance->refresh();
        $this->assertSame(30, $attendance->row_overtime_minutes);
        $this->assertSame(0, $attendance->total_overtime_minutes);
        $this->assertFalse($attendance->is_over_time);
        $this->assertSame(0, $attendance->process_tags()->where('name', 'Overtime')->count());
    }

    public function test_week_off_work_time_is_not_overtime_when_the_category_setting_is_disabled(): void
    {
        Schema::create('process_tags', function (Blueprint $table): void {
            $table->id();
            $table->morphs('taggable');
            $table->string('name');
            $table->string('color')->nullable();
            $table->string('icon')->nullable();
            $table->timestamps();
        });

        $category = $this->category(['regular_ot_on_wo' => false]);
        $attendance = $this->attendance([
            'is_weekoff' => true,
            'work_time' => 480,
        ]);
        $calculator = $this->calculator($category, $attendance);

        $calculator->checkOverTimeRule();

        $attendance->refresh();
        $this->assertFalse($attendance->is_over_time);
        $this->assertSame(0, $attendance->total_overtime_minutes);
    }

    public function test_active_second_half_week_off_muster_sets_half_day_attendance_status(): void
    {
        Schema::create('status_masters', function (Blueprint $table): void {
            $table->id();
            $table->string('code');
        });
        Schema::create('week_off_musters', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->date('date');
            $table->boolean('is_locked')->default(false);
            $table->unsignedTinyInteger('wo_type');
        });
        Schema::create('status_musters', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->date('date');
            $table->boolean('is_locked')->default(false);
            $table->unsignedBigInteger('status_master_id')->nullable();
            $table->decimal('day_count', 5, 2)->default(0);
        });
        Schema::create('status_musters', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->date('date');
            $table->unsignedBigInteger('status_master_id')->nullable();
            $table->decimal('day_count', 5, 2)->default(0);
            $table->boolean('is_locked')->default(false);
            $table->timestamps();
        });
        Schema::create('process_tags', function (Blueprint $table): void {
            $table->id();
            $table->morphs('taggable');
            $table->string('name');
            $table->string('color')->nullable();
            $table->string('icon')->nullable();
            $table->timestamps();
        });

        DB::table('status_masters')->insert([
            ['code' => 'PP'],
            ['code' => 'WOP'],
            ['code' => 'PWO'],
            ['code' => 'AWO'],
        ]);
        DB::table('week_off_musters')->insert([
            'user_id' => 25,
            'date' => '2026-10-25',
            'is_locked' => false,
            'wo_type' => 3,
        ]);
        DB::table('status_musters')->insert([
            'user_id' => 25,
            'date' => '2026-10-25',
            'is_locked' => false,
            'day_count' => 0,
        ]);
        DB::table('status_musters')->insert([
            'user_id' => 25,
            'date' => '2026-10-25',
            'status_master_id' => DB::table('status_masters')->where('code', 'PP')->value('id'),
            'day_count' => 1,
            'is_locked' => false,
        ]);

        $category = $this->category();
        $attendance = $this->attendance(['is_weekoff' => false]);
        $calculator = $this->calculator($category, $attendance);
        $syncWeekOffFlag = new ReflectionMethod(AttCalculator::class, 'syncWeekOffFlagFromMuster');
        $syncWeekOffFlag->setAccessible(true);
        $method = new ReflectionMethod(AttCalculator::class, 'updateLateComingStatus');
        $method->setAccessible(true);

        $syncWeekOffFlag->invoke($calculator);
        $absentWeekOffStatusId = DB::table('status_masters')->where('code', 'AWO')->value('id');
        $this->assertTrue((bool) $attendance->fresh()->is_half_day);
        $this->assertSame($absentWeekOffStatusId, $attendance->fresh()->status_master_id);

        $method->invoke($calculator, true);

        $pwoStatusId = DB::table('status_masters')->where('code', 'PWO')->value('id');
        $this->assertTrue((bool) $attendance->fresh()->is_weekoff);
        $this->assertTrue((bool) $attendance->fresh()->is_half_day);
        $this->assertSame($pwoStatusId, $attendance->fresh()->status_master_id);
        $this->assertSame(
            $pwoStatusId,
            DB::table('status_musters')->where('user_id', 25)->value('status_master_id'),
        );
    }

    public function test_half_day_week_off_removes_half_day_flag_when_present_in_working_half(): void
    {
        Schema::create('status_masters', function (Blueprint $table): void {
            $table->id();
            $table->string('code');
        });
        Schema::create('week_off_musters', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->date('date');
            $table->boolean('is_locked')->default(false);
            $table->unsignedTinyInteger('wo_type');
        });
        Schema::create('status_musters', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->date('date');
            $table->boolean('is_locked')->default(false);
            $table->unsignedBigInteger('status_master_id')->nullable();
            $table->decimal('day_count', 5, 2)->default(0);
            $table->timestamps();
        });
        Schema::create('process_tags', function (Blueprint $table): void {
            $table->id();
            $table->morphs('taggable');
            $table->string('name');
            $table->string('color')->nullable();
            $table->string('icon')->nullable();
            $table->timestamps();
        });
        DB::table('status_masters')->insert([
            ['code' => 'PWO'],
            ['code' => 'AWO'],
            ['code' => 'PPO'],
        ]);
        DB::table('week_off_musters')->insert([
            'user_id' => 25,
            'date' => '2026-10-25',
            'is_locked' => false,
            'wo_type' => 3,
        ]);
        DB::table('status_musters')->insert([
            'user_id' => 25,
            'date' => '2026-10-25',
            'is_locked' => false,
            'day_count' => 0,
        ]);

        $category = $this->category(['regular_ot_on_wo' => true]);
        $attendance = $this->attendance([
            'is_weekoff' => true,
            'is_half_day' => true,
            'work_time' => 510,
            'in_time' => Carbon::parse('2026-10-25 08:30:00'),
            'out_time' => Carbon::parse('2026-10-25 17:30:00'),
        ]);
        $shift = new Shift;
        $shift->setAttribute('first_half_end_time', '12:00:00');
        $shift->setAttribute('second_half_start_time', '13:00:00');
        $attendance->setRelation('shift', $shift);
        $attendance->process_tags()->create([
            'name' => 'Half Day',
            'color' => 'danger',
        ]);

        $user = new User;
        $user->id = 25;
        $user->setRelation('category', $category);
        $user->setRelation('overtime_rule', null);
        $log = new AttendanceLog;
        $log->datetime = Carbon::parse('2026-10-25 12:00:00');
        $log->setRelation('user', $user);
        $calculator = new AttCalculator($log);
        $calculator->curatt = $attendance;
        $halfDayRule = new HalfDayRule;
        $halfDayRule->setAttribute('status', 1);
        $halfDayRule->setAttribute('work_hr_less_than_minutes', 300);
        $user->setRelation('half_day_rule', $halfDayRule);

        $syncStatus = new ReflectionMethod(AttCalculator::class, 'syncHalfWeekOffAttendanceStatus');
        $syncStatus->setAccessible(true);
        $syncStatus->invoke($calculator);

        $attendance->refresh();
        $this->assertTrue((bool) $attendance->is_weekoff);
        $this->assertFalse((bool) $attendance->is_half_day);
        $this->assertFalse((bool) $attendance->is_absent);
        $this->assertSame(
            DB::table('status_masters')->where('code', 'PWO')->value('id'),
            $attendance->status_master_id,
        );
        $this->assertSame(0.5, (float) DB::table('status_musters')->where('user_id', 25)->value('day_count'));
        $this->assertDatabaseMissing('process_tags', [
            'taggable_type' => Attendance::class,
            'taggable_id' => $attendance->id,
            'name' => 'Half Day',
        ]);

        $calculator->checkOverTimeRule();

        $attendance->refresh();
        $this->assertSame(240, $attendance->row_overtime_minutes);
        $this->assertSame(240, $attendance->total_overtime_minutes);
        $this->assertTrue((bool) $attendance->is_over_time);
        $this->assertSame(0.5, (float) DB::table('status_musters')->where('user_id', 25)->value('day_count'));

        $category->regular_ot_on_wo = false;
        $calculator->checkOverTimeRule();
        $attendance->refresh();
        $this->assertSame(0, $attendance->row_overtime_minutes);
        $this->assertSame(0, $attendance->total_overtime_minutes);
        $this->assertFalse((bool) $attendance->is_over_time);
    }

    public function test_half_week_off_does_not_mark_timing_flag_during_week_off_half(): void
    {
        Schema::create('week_off_musters', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->date('date');
            $table->boolean('is_locked')->default(false);
            $table->unsignedTinyInteger('wo_type');
        });
        Schema::create('process_tags', function (Blueprint $table): void {
            $table->id();
            $table->morphs('taggable');
            $table->string('name');
            $table->string('color')->nullable();
            $table->string('icon')->nullable();
            $table->timestamps();
        });
        Schema::create('coffs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->date('from_date');
            $table->date('to_date');
            $table->softDeletes();
        });
        Schema::create('short_leave_applications', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->date('date');
            $table->tinyInteger('status')->default(1);
            $table->softDeletes();
        });
        Schema::create('approval_statuses', function (Blueprint $table): void {
            $table->id();
            $table->string('approvable_type');
            $table->unsignedBigInteger('approvable_id');
            $table->string('approval_status');
            $table->timestamps();
        });
        foreach ([
            [
                'date' => '2026-10-25',
                'week_off_type' => 3,
                'timing' => 'early',
                'rule_relation' => 'early_going_rule',
                'flag' => 'is_early',
                'tag' => 'Early Going',
                'shift_in' => '09:00:00',
                'shift_out' => '21:00:00',
                'punch_in' => '09:00:00',
                'punch_out' => '17:00:00',
            ],
            [
                'date' => '2026-10-26',
                'week_off_type' => 2,
                'timing' => 'late',
                'rule_relation' => 'late_coming_rule',
                'flag' => 'is_late',
                'tag' => 'Late Coming',
                'shift_in' => '08:00:00',
                'shift_out' => '17:00:00',
                'punch_in' => '13:00:00',
                'punch_out' => '17:00:00',
            ],
        ] as $case) {
            DB::table('week_off_musters')->insert([
                'user_id' => 25,
                'date' => $case['date'],
                'is_locked' => false,
                'wo_type' => $case['week_off_type'],
            ]);

            $attendance = $this->attendance([
                'date' => $case['date'],
                'is_weekoff' => true,
                'is_half_day' => true,
                'shift_in_time' => Carbon::parse($case['date'].' '.$case['shift_in']),
                'shift_out_time' => Carbon::parse($case['date'].' '.$case['shift_out']),
                'in_time' => Carbon::parse($case['date'].' '.$case['punch_in']),
                'out_time' => Carbon::parse($case['date'].' '.$case['punch_out']),
                $case['flag'] => true,
            ]);
            $attendance->setRelation('shift', new Shift);
            $calculator = $this->calculator($this->category(), $attendance);
            $calculator->log->user->setRelation($case['rule_relation'], null);
            $attendance->process_tags()->create([
                'name' => $case['tag'],
                'color' => 'danger',
            ]);

            if ($case['timing'] === 'early') {
                $calculator->checkEarlyGoingRule();
            } else {
                $calculator->checkLateComingRule();
            }

            $this->assertFalse((bool) $attendance->fresh()->{$case['flag']});
            $this->assertDatabaseMissing('process_tags', [
                'taggable_type' => Attendance::class,
                'taggable_id' => $attendance->id,
                'name' => $case['tag'],
            ]);
        }
    }

    public function test_regular_day_without_a_half_day_rule_uses_shift_boundaries_for_pa_and_ap(): void
    {
        Schema::create('status_masters', function (Blueprint $table): void {
            $table->id();
            $table->string('code');
        });
        Schema::create('status_musters', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->date('date');
            $table->boolean('is_locked')->default(false);
            $table->unsignedBigInteger('status_master_id')->nullable();
            $table->decimal('day_count', 5, 2)->default(0);
        });
        Schema::create('process_tags', function (Blueprint $table): void {
            $table->id();
            $table->morphs('taggable');
            $table->string('name');
            $table->string('color')->nullable();
            $table->string('icon')->nullable();
            $table->timestamps();
        });
        Schema::create('coffs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->date('from_date');
            $table->date('to_date');
            $table->softDeletes();
        });
        DB::table('status_masters')->insert([
            ['code' => 'PA'],
            ['code' => 'AP'],
            ['code' => 'PP'],
        ]);

        foreach ([
            ['date' => '2026-10-25', 'in' => '09:00:00', 'out' => '12:00:00', 'status' => 'PA'],
            ['date' => '2026-10-26', 'in' => '13:00:00', 'out' => '17:00:00', 'status' => 'AP'],
        ] as $case) {
            $attendance = $this->attendance([
                'date' => $case['date'],
                'shift_in_time' => Carbon::parse($case['date'].' 09:00:00'),
                'shift_out_time' => Carbon::parse($case['date'].' 17:00:00'),
                'in_time' => Carbon::parse($case['date'].' '.$case['in']),
                'out_time' => Carbon::parse($case['date'].' '.$case['out']),
            ]);
            $shift = new Shift;
            $shift->setAttribute('first_half_end_time', '12:00:00');
            $shift->setAttribute('second_half_start_time', '13:00:00');
            $attendance->setRelation('shift', $shift);

            $user = new User;
            $user->id = 25;
            $user->setRelation('category', $this->category());
            $user->setRelation('half_day_rule', null);
            $log = new AttendanceLog;
            $log->datetime = Carbon::parse($case['date'].' 12:00:00');
            $log->setRelation('user', $user);
            $calculator = new AttCalculator($log);
            $calculator->curatt = $attendance;
            $approvedLeaveCache = new ReflectionProperty(AttCalculator::class, 'approvedLeaveApplicationsByDate');
            $approvedLeaveCache->setAccessible(true);
            $approvedLeaveCache->setValue($calculator, [$case['date'] => null]);

            DB::table('status_musters')->insert([
                'user_id' => 25,
                'date' => $case['date'],
                'is_locked' => false,
                'day_count' => 1,
            ]);

            $calculator->checkHalfDayRule();

            $attendance->refresh();
            $this->assertTrue((bool) $attendance->is_half_day);
            $this->assertSame(
                DB::table('status_masters')->where('code', $case['status'])->value('id'),
                $attendance->status_master_id,
            );
            $this->assertSame(
                0.5,
                (float) DB::table('status_musters')->where('date', $case['date'])->value('day_count'),
            );
        }
    }

    public function test_fix_work_hours_skips_week_off_overtime(): void
    {
        Schema::create('process_tags', function (Blueprint $table): void {
            $table->id();
            $table->morphs('taggable');
            $table->string('name');
            $table->string('color')->nullable();
            $table->string('icon')->nullable();
            $table->timestamps();
        });

        $category = $this->category([
            'fix_work_hours' => true,
            'regular_ot_on_wo' => true,
        ]);
        $attendance = $this->attendance([
            'is_weekoff' => true,
            'work_time' => 480,
            'is_over_time' => true,
            'row_overtime_minutes' => 480,
            'total_overtime_minutes' => 480,
        ]);
        $calculator = $this->calculator($category, $attendance);

        $calculator->checkOverTimeRule();

        $attendance->refresh();
        $this->assertFalse($attendance->is_over_time);
        $this->assertSame(0, $attendance->row_overtime_minutes);
        $this->assertSame(0, $attendance->total_overtime_minutes);
    }

    public function test_existing_dynamic_attendance_tables_are_extended_with_c_off_column(): void
    {
        Schema::create('attendances2025', function (Blueprint $table): void {
            $table->id();
        });

        Attendance::year(2025);

        $this->assertTrue(Schema::hasColumn('attendances2025', 'c_off_days'));
    }

    public function test_timing_rules_are_bypassed_for_categories_with_the_setting_enabled(): void
    {
        $category = $this->category(['bypass_timing_rule' => true]);
        $attendance = $this->attendance();
        $calculator = $this->calculator($category, $attendance);

        $calculator->checkLateComingRule();
        $calculator->checkEarlyGoingRule();
        $calculator->checkHalfDayRule();
        $calculator->checkAbsentRule();

        $this->assertFalse((bool) $attendance->is_late);
        $this->assertFalse((bool) $attendance->is_early);
        $this->assertFalse((bool) $attendance->is_half_day);
        $this->assertFalse((bool) $attendance->is_absent);
    }

    public function test_category_single_punch_present_skips_timing_rules_and_sets_present_status(): void
    {
        Schema::create('status_masters', function (Blueprint $table): void {
            $table->id();
            $table->string('code');
        });
        Schema::create('status_musters', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->date('date');
            $table->unsignedBigInteger('status_master_id')->nullable();
            $table->decimal('day_count', 5, 2)->default(0);
            $table->boolean('is_locked')->default(false);
            $table->timestamps();
        });
        Schema::create('week_off_musters', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->date('date');
            $table->unsignedTinyInteger('wo_type');
            $table->boolean('is_locked')->default(false);
        });
        Schema::create('process_tags', function (Blueprint $table): void {
            $table->id();
            $table->morphs('taggable');
            $table->string('name');
            $table->string('color')->nullable();
            $table->string('icon')->nullable();
            $table->timestamps();
        });
        $presentStatusId = DB::table('status_masters')->insertGetId(['code' => 'PP']);
        DB::table('status_musters')->insert([
            'user_id' => 25,
            'date' => '2026-10-25',
            'day_count' => 0,
            'is_locked' => false,
        ]);

        $category = $this->category(['single_punch_allowed_present' => true]);
        $attendance = $this->attendance([
            'in_time' => Carbon::parse('2026-10-25 10:00:00'),
            'is_late' => true,
            'is_early' => true,
            'is_half_day' => true,
            'is_absent' => true,
        ]);
        foreach (['Late Coming', 'Early Going', 'Half Day', 'Absent'] as $tag) {
            $attendance->process_tags()->create(['name' => $tag]);
        }

        $user = new User;
        $user->id = 25;
        $user->setRelation('category', $category);
        $user->setRelation('late_coming_rule', new LateComingRule);
        $user->setRelation('early_going_rule', new EarlyGoingRule);
        $user->setRelation('half_day_rule', new HalfDayRule);
        $user->setRelation('absent_rule', new AbsentRule);
        $log = new AttendanceLog;
        $log->datetime = Carbon::parse('2026-10-25 10:00:00');
        $log->setRelation('user', $user);
        $calculator = new AttCalculator($log);
        $calculator->curatt = $attendance;

        $calculator->checkLateComingRule();
        $calculator->checkEarlyGoingRule();
        $calculator->checkHalfDayRule();
        $calculator->checkAbsentRule();

        $attendance->refresh();
        $this->assertFalse((bool) $attendance->is_late);
        $this->assertFalse((bool) $attendance->is_early);
        $this->assertFalse((bool) $attendance->is_half_day);
        $this->assertFalse((bool) $attendance->is_absent);
        $this->assertSame($presentStatusId, $attendance->status_master_id);
        $this->assertSame(
            $presentStatusId,
            DB::table('status_musters')->where('user_id', 25)->value('status_master_id'),
        );
        $this->assertSame(1.0, (float) DB::table('status_musters')->where('user_id', 25)->value('day_count'));
        $this->assertSame(0, $attendance->process_tags()->count());
    }

    public function test_category_single_punch_half_day_sets_half_day_status_and_muster_count(): void
    {
        Schema::create('status_masters', function (Blueprint $table): void {
            $table->id();
            $table->string('code');
        });
        Schema::create('status_musters', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->date('date');
            $table->unsignedBigInteger('status_master_id')->nullable();
            $table->decimal('day_count', 5, 2)->default(0);
            $table->boolean('is_locked')->default(false);
            $table->timestamps();
        });
        Schema::create('week_off_musters', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->date('date');
            $table->unsignedTinyInteger('wo_type');
            $table->boolean('is_locked')->default(false);
        });
        Schema::create('process_tags', function (Blueprint $table): void {
            $table->id();
            $table->morphs('taggable');
            $table->string('name');
            $table->string('color')->nullable();
            $table->string('icon')->nullable();
            $table->timestamps();
        });
        $halfDayStatusId = DB::table('status_masters')->insertGetId(['code' => 'PA']);
        DB::table('status_masters')->insert(['code' => 'PP']);
        DB::table('status_musters')->insert([
            'user_id' => 25,
            'date' => '2026-10-25',
            'day_count' => 1,
            'is_locked' => false,
        ]);

        $category = $this->category(['single_punch_allowed_half_day' => true]);
        $attendance = $this->attendance([
            'in_time' => Carbon::parse('2026-10-25 10:00:00'),
            'is_absent' => true,
        ]);
        $attendance->process_tags()->create(['name' => 'Absent']);
        $calculator = $this->calculator($category, $attendance);

        $calculator->checkHalfDayRule();
        $calculator->checkAbsentRule();

        $attendance->refresh();
        $this->assertTrue((bool) $attendance->is_half_day);
        $this->assertFalse((bool) $attendance->is_absent);
        $this->assertSame($halfDayStatusId, $attendance->status_master_id);
        $this->assertSame(
            $halfDayStatusId,
            DB::table('status_musters')->where('user_id', 25)->value('status_master_id'),
        );
        $this->assertSame(0.5, (float) DB::table('status_musters')->where('user_id', 25)->value('day_count'));
        $this->assertSame(['Half Day'], $attendance->process_tags()->pluck('name')->all());
    }

    public function test_category_disallowing_single_punch_half_day_skips_half_day_and_absent_rules(): void
    {
        $category = $this->category(['single_punch_allowed_half_day' => false]);
        $attendance = $this->attendance([
            'in_time' => Carbon::parse('2026-10-25 10:00:00'),
            'is_half_day' => false,
            'is_absent' => false,
        ]);
        $user = new User;
        $user->id = 25;
        $user->setRelation('category', $category);
        $user->setRelation('half_day_rule', new HalfDayRule(['status' => 1]));
        $user->setRelation('absent_rule', new AbsentRule(['status' => 1]));
        $log = new AttendanceLog;
        $log->datetime = Carbon::parse('2026-10-25 10:00:00');
        $log->setRelation('user', $user);
        $calculator = new AttCalculator($log);
        $calculator->curatt = $attendance;

        $calculator->checkHalfDayRule();
        $calculator->checkAbsentRule();

        $attendance->refresh();
        $this->assertFalse((bool) $attendance->is_half_day);
        $this->assertFalse((bool) $attendance->is_absent);
    }

    public function test_double_punch_runs_timing_rules_unless_category_bypasses_them(): void
    {
        Schema::create('status_masters', function (Blueprint $table): void {
            $table->id();
            $table->string('code');
        });
        Schema::create('status_musters', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->date('date');
            $table->unsignedBigInteger('status_master_id')->nullable();
            $table->decimal('day_count', 5, 2)->default(0);
            $table->boolean('is_locked')->default(false);
        });
        Schema::create('week_off_musters', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->date('date');
            $table->unsignedTinyInteger('wo_type');
            $table->boolean('is_locked')->default(false);
        });
        Schema::create('process_tags', function (Blueprint $table): void {
            $table->id();
            $table->morphs('taggable');
            $table->string('name');
            $table->string('color')->nullable();
            $table->string('icon')->nullable();
            $table->timestamps();
        });
        DB::table('status_masters')->insert(['code' => 'PP']);
        DB::table('status_musters')->insert([
            'user_id' => 25,
            'date' => '2026-10-25',
            'day_count' => 1,
            'is_locked' => false,
        ]);

        $category = $this->category(['single_punch_allowed_present' => true]);
        $attendance = $this->attendance([
            'in_time' => Carbon::parse('2026-10-25 10:00:00'),
            'out_time' => Carbon::parse('2026-10-25 18:00:00'),
        ]);
        $calculator = $this->calculator($category, $attendance);
        $calculator->log->user->setRelation('late_coming_rule', new LateComingRule([
            'status' => 1,
            'ignore_late_coming_minutes' => 0,
        ]));

        $calculator->checkLateComingRule();
        $this->assertTrue((bool) $attendance->fresh()->is_late);

        $bypassCategory = $this->category([
            'single_punch_allowed_present' => true,
            'bypass_timing_rule' => true,
        ]);
        $bypassAttendance = $this->attendance([
            'date' => '2026-10-26',
            'shift_in_time' => Carbon::parse('2026-10-26 09:00:00'),
            'shift_out_time' => Carbon::parse('2026-10-26 17:00:00'),
            'in_time' => Carbon::parse('2026-10-26 10:00:00'),
            'out_time' => Carbon::parse('2026-10-26 18:00:00'),
        ]);
        $bypassCalculator = $this->calculator($bypassCategory, $bypassAttendance);
        $bypassCalculator->log->user->setRelation('late_coming_rule', new LateComingRule([
            'status' => 1,
            'ignore_late_coming_minutes' => 0,
        ]));

        $bypassCalculator->checkLateComingRule();
        $this->assertFalse((bool) $bypassAttendance->fresh()->is_late);
    }

    public function test_halfday_rule_cycle_counts_only_events_after_the_last_halfday(): void
    {
        $category = $this->category(['reset_halfday_rule_cycle' => true]);
        foreach ([
            ['date' => '2026-10-01', 'is_late' => true],
            ['date' => '2026-10-05', 'is_half_day' => true],
            ['date' => '2026-10-10', 'is_late' => true],
        ] as $attributes) {
            $attendance = Attendance::year(2026);
            $attendance->user_id = 25;
            $attendance->date = $attributes['date'];
            $attendance->forceFill($attributes);
            $attendance->save();
        }

        $calculator = $this->calculator($category, $this->attendance());
        $method = new ReflectionMethod(AttCalculator::class, 'countAttendanceFlagBetweenDates');
        $method->setAccessible(true);

        $countAfterReset = $method->invoke(
            $calculator,
            25,
            'is_late',
            Carbon::parse('2026-10-01'),
            Carbon::parse('2026-10-11'),
            true,
        );
        $countWithoutReset = $method->invoke(
            $calculator,
            25,
            'is_late',
            Carbon::parse('2026-10-01'),
            Carbon::parse('2026-10-11'),
        );

        $this->assertSame(1, $countAfterReset);
        $this->assertSame(2, $countWithoutReset);
    }

    private function category(array $attributes = []): Category
    {
        $category = new Category($attributes);
        $category->id = 15;

        return $category;
    }

    private function attendance(array $attributes = []): Attendance
    {
        $attendance = Attendance::year(2026);
        $attendance->user_id = 25;
        $attendance->date = '2026-10-25';
        $attendance->shift_in_time = Carbon::parse('2026-10-25 09:00:00');
        $attendance->shift_out_time = Carbon::parse('2026-10-25 17:00:00');
        $attendance->in_time = null;
        $attendance->out_time = null;
        $attendance->forceFill($attributes);
        $attendance->save();

        return $attendance;
    }

    private function calculator(
        Category $category,
        Attendance $attendance,
        ?OvertimeRule $overtimeRule = null,
    ): AttCalculator
    {
        $user = new User;
        $user->id = 25;
        $user->setRelation('category', $category);
        $user->setRelation('overtime_rule', $overtimeRule);

        $log = new AttendanceLog;
        $log->datetime = Carbon::parse('2026-10-25 12:00:00');
        $log->setRelation('user', $user);

        $calculator = new AttCalculator($log);
        $calculator->curatt = $attendance;

        return $calculator;
    }

    private function fixedWorkTime(Category $category, Attendance $attendance, int $workTime): int
    {
        if (! Schema::hasTable('categories')) {
            Schema::create('categories', function (Blueprint $table): void {
                $table->id();
                $table->boolean('fix_work_hours')->nullable();
                $table->boolean('fix_work_hours_as_per_shift')->nullable();
                $table->string('fix_work_hours_value')->nullable();
                $table->softDeletes();
            });
        }
        DB::table('categories')->updateOrInsert(
            ['id' => (int) $category->getKey()],
            [
                'fix_work_hours' => (bool) $category->fix_work_hours,
                'fix_work_hours_as_per_shift' => (bool) $category->fix_work_hours_as_per_shift,
                'fix_work_hours_value' => $category->fix_work_hours_value,
            ],
        );

        $calculator = $this->calculator($category, $attendance);
        $log = new ReflectionProperty(AttCalculator::class, 'log');
        $log->setAccessible(true);
        $log->getValue($calculator)->user->setAttribute('category_id', [(int) $category->getKey()]);
        $method = new ReflectionMethod(AttCalculator::class, 'fixedWorkTime');
        $method->setAccessible(true);

        return $method->invoke($calculator, $workTime);
    }
}
