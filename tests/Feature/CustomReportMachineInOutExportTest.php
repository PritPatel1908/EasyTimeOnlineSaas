<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Requests\Tenant\CustomReportRequestRules;
use App\Http\Requests\Tenant\StoreCustomReportRequest;
use App\Models\Tenant\User;
use App\Support\CustomReportTableBuilder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class CustomReportMachineInOutExportTest extends TestCase
{
    private string $originalDefaultConnection;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalDefaultConnection = config('database.default');
        config([
            'database.connections.custom_report_machine_test' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
            'database.default' => 'custom_report_machine_test',
        ]);
        DB::purge('custom_report_machine_test');

        Schema::create('machines', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('dms_device_id')->nullable();
            $table->string('access_direction')->nullable();
            $table->softDeletes();
        });
        Schema::create('attendance_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_code')->nullable();
            $table->unsignedBigInteger('dms_user_id')->nullable();
            $table->unsignedBigInteger('dms_device_id')->nullable();
            $table->dateTime('datetime')->nullable();
            $table->boolean('is_out')->default(false);
            $table->boolean('is_ignored')->default(false);
            $table->softDeletes();
        });
        Schema::create('attendances2026', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->date('date');
            $table->dateTime('in_time')->nullable();
            $table->dateTime('out_time')->nullable();
            $table->dateTime('shift_in_time')->nullable();
            $table->dateTime('shift_out_time')->nullable();
        });
        Schema::create('in_out_musters2026', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->date('date');
            $table->dateTime('in_time')->nullable();
            $table->dateTime('out_time')->nullable();
        });
        Schema::create('status_masters', function (Blueprint $table): void {
            $table->id();
            $table->string('code');
        });
        Schema::create('general_configurations', function (Blueprint $table): void {
            $table->id();
            $table->string('key')->unique();
            $table->string('value')->nullable();
            $table->softDeletes();
        });

        DB::table('machines')->insert([
            ['id' => 11, 'name' => 'Gate IN', 'dms_device_id' => 101, 'access_direction' => 'in'],
            ['id' => 12, 'name' => 'Gate OUT', 'dms_device_id' => 102, 'access_direction' => 'out'],
            ['id' => 13, 'name' => 'Common', 'dms_device_id' => 103, 'access_direction' => 'both'],
        ]);
        DB::table('attendances2026')->insert([
            ['user_id' => 7, 'date' => '2026-01-01', 'in_time' => '2026-01-01 07:55:00', 'out_time' => '2026-01-01 18:05:00'],
            ['user_id' => 7, 'date' => '2026-01-02', 'in_time' => '2026-01-02 09:00:00', 'out_time' => '2026-01-02 09:00:00'],
        ]);
        DB::table('attendance_logs')->insert([
            ['user_id' => 7, 'user_code' => null, 'dms_user_id' => null, 'dms_device_id' => 101, 'datetime' => '2026-01-01 08:05:00', 'is_out' => false],
            ['user_id' => 7, 'user_code' => null, 'dms_user_id' => null, 'dms_device_id' => 101, 'datetime' => '2026-01-01 08:20:00', 'is_out' => false],
            ['user_id' => 7, 'user_code' => null, 'dms_user_id' => null, 'dms_device_id' => 102, 'datetime' => '2026-01-01 12:00:00', 'is_out' => true],
            ['user_id' => 7, 'user_code' => null, 'dms_user_id' => null, 'dms_device_id' => 102, 'datetime' => '2026-01-01 13:30:00', 'is_out' => false],
            ['user_id' => 7, 'user_code' => null, 'dms_user_id' => null, 'dms_device_id' => 103, 'datetime' => '2026-01-01 07:55:00', 'is_out' => false],
            ['user_id' => 7, 'user_code' => null, 'dms_user_id' => null, 'dms_device_id' => 103, 'datetime' => '2026-01-01 18:05:00', 'is_out' => true],
            ['user_id' => null, 'user_code' => 'E001', 'dms_user_id' => null, 'dms_device_id' => 101, 'datetime' => '2026-01-02 09:00:00', 'is_out' => false],
        ]);
    }

    protected function tearDown(): void
    {
        DB::disconnect('custom_report_machine_test');
        DB::purge('custom_report_machine_test');
        config(['database.default' => $this->originalDefaultConnection]);

        parent::tearDown();
    }

    public function test_machine_sequences_render_daily_pairs_in_vertical_and_horizontal_orientations(): void
    {
        $employee = new User;
        $employee->setRawAttributes(['id' => 7, 'code' => 'E001', 'dms_user_id' => 77], true);
        $fields = [
            ['field_name' => 'emp_code'],
            [
                'field_name' => 'machine_in_out',
                'machine_in_out' => [
                    ['machine_id' => 11, 'sequence' => 1, 'sub_sequence' => 1],
                    ['machine_id' => 12, 'sequence' => 1, 'sub_sequence' => 2],
                    ['machine_id' => 13, 'sequence' => 2, 'sub_sequence' => 1],
                ],
            ],
        ];
        $builder = new CustomReportTableBuilder;

        $vertical = $builder->buildForEmployees(
            $fields,
            '2026-01-01',
            '2026-01-02',
            'vertical',
            [$employee],
        );
        $horizontal = $builder->buildForEmployees(
            $fields,
            '2026-01-01',
            '2026-01-02',
            'horizontal',
            [$employee],
        );

        $sequenceOne = 'Device Seq 1 (Gate IN, Gate OUT)';
        $sequenceTwo = 'Device Seq 2 (Common)';
        $this->assertSame([
            ['Emp Code'],
            ['E001'],
            [],
            ['Date', $sequenceOne, $sequenceTwo],
            ['2026-01-01', '08:05 AM - 01:30 PM (05:25)', '07:55 AM - 06:05 PM (10:10)'],
            ['2026-01-02', '09:00 AM - ', ''],
        ], $vertical['rows']);
        $this->assertSame([
            ['Emp Code'],
            ['E001'],
            [],
            ['Date', '2026-01-01', '2026-01-02'],
            [$sequenceOne, '08:05 AM - 01:30 PM (05:25)', '09:00 AM - '],
            [$sequenceTwo, '07:55 AM - 06:05 PM (10:10)', ''],
        ], $horizontal['rows']);
    }

    public function test_in_out_field_is_dynamic_alongside_master_and_detail_fields(): void
    {
        DB::table('in_out_musters2026')->insert([
            ['user_id' => 7, 'date' => '2026-01-01', 'in_time' => '2026-01-01 08:05:00', 'out_time' => '2026-01-01 18:05:00'],
        ]);
        $employee = new User;
        $employee->setRawAttributes(['id' => 7, 'code' => 'E001', 'name' => 'Prit Patel'], true);
        $fields = [
            ['field_name' => 'emp_code'],
            ['field_name' => 'name'],
            ['field_name' => 'date'],
            ['field_name' => 'in_out'],
        ];
        $builder = new CustomReportTableBuilder;

        $vertical = $builder->buildForEmployees(
            $fields,
            '2026-01-01',
            '2026-01-01',
            'vertical',
            [$employee],
        );
        $horizontal = $builder->buildForEmployees(
            $fields,
            '2026-01-01',
            '2026-01-01',
            'horizontal',
            [$employee],
        );

        $this->assertSame([
            ['Emp Code', 'Name'],
            ['E001', 'Prit Patel'],
            [],
            ['Date', 'In Out', 'Actual Working Hrs', 'Break Hrs'],
            ['2026-01-01', 'IN: 08:05 AM - OUT: 06:05 PM', '600', '0'],
        ], $vertical['rows']);
        $this->assertSame([
            ['Emp Code', 'Name'],
            ['E001', 'Prit Patel'],
            [],
            ['Date', '2026-01-01'],
            ['In Out', 'IN: 08:05 AM - OUT: 06:05 PM'],
            ['Actual Working Hrs', '600'],
            ['Break Hrs', '0'],
        ], $horizontal['rows']);
    }

    public function test_in_out_minutes_use_minute_level_punch_timestamps(): void
    {
        DB::table('in_out_musters2026')->insert([
            ['user_id' => 7, 'date' => '2026-01-01', 'in_time' => '2026-01-01 08:56:45', 'out_time' => '2026-01-01 08:56:20'],
            ['user_id' => 7, 'date' => '2026-01-01', 'in_time' => '2026-01-01 08:56:50', 'out_time' => '2026-01-01 08:56:55'],
            ['user_id' => 7, 'date' => '2026-01-01', 'in_time' => '2026-01-01 08:58:30', 'out_time' => '2026-01-01 09:33:10'],
            ['user_id' => 7, 'date' => '2026-01-01', 'in_time' => '2026-01-01 10:07:40', 'out_time' => '2026-01-01 11:46:20'],
            ['user_id' => 7, 'date' => '2026-01-01', 'in_time' => '2026-01-01 11:46:50', 'out_time' => '2026-01-01 11:57:20'],
        ]);
        $employee = new User;
        $employee->setRawAttributes(['id' => 7, 'code' => '1067'], true);

        $report = (new CustomReportTableBuilder)->buildForEmployees(
            [['field_name' => 'in_out']],
            '2026-01-01',
            '2026-01-01',
            'vertical',
            [$employee],
        );

        $dateRow = array_values(array_filter(
            $report['rows'],
            static fn (array $row): bool => ($row[0] ?? '') === '2026-01-01',
        ));
        $this->assertSame('145', $dateRow[0][2] ?? null);
        $this->assertSame('36', $dateRow[0][3] ?? null);
    }

    public function test_in_out_actual_and_break_minutes_are_isolated_per_employee(): void
    {
        DB::table('in_out_musters2026')->insert([
            ['user_id' => 7, 'date' => '2026-01-01', 'in_time' => '2026-01-01 08:00:00', 'out_time' => '2026-01-01 12:00:00'],
            ['user_id' => 8, 'date' => '2026-01-01', 'in_time' => '2026-01-01 09:00:00', 'out_time' => '2026-01-01 10:00:00'],
        ]);
        $employeeOne = new User;
        $employeeOne->setRawAttributes(['id' => 7, 'code' => 'E001'], true);
        $employeeTwo = new User;
        $employeeTwo->setRawAttributes(['id' => 8, 'code' => 'E002'], true);

        $report = (new CustomReportTableBuilder)->buildForEmployees(
            [['field_name' => 'in_out']],
            '2026-01-01',
            '2026-01-01',
            'vertical',
            [$employeeOne, $employeeTwo],
        );

        $dateRows = array_values(array_filter(
            $report['rows'],
            static fn (array $row): bool => ($row[0] ?? '') === '2026-01-01',
        ));
        $this->assertSame('240', $dateRows[0][2] ?? null);
        $this->assertSame('0', $dateRows[0][3] ?? null);
        $this->assertSame('60', $dateRows[1][2] ?? null);
        $this->assertSame('0', $dateRows[1][3] ?? null);
    }

    public function test_in_out_field_renders_daily_pairs_in_vertical_and_horizontal_orientations(): void
    {
        DB::table('in_out_musters2026')->insert([
            ['user_id' => 7, 'date' => '2026-01-01', 'in_time' => '2026-01-01 08:05:00', 'out_time' => '2026-01-01 12:00:00'],
            ['user_id' => 7, 'date' => '2026-01-01', 'in_time' => '2026-01-01 13:30:00', 'out_time' => '2026-01-01 18:05:00'],
            ['user_id' => 7, 'date' => '2026-01-02', 'in_time' => '2026-01-02 09:00:00', 'out_time' => null],
        ]);
        $employee = new User;
        $employee->setRawAttributes(['id' => 7, 'code' => 'E001'], true);
        $fields = [[
            'field_name' => 'in_out',
            'in_out_details' => [
                'actual_working_hrs' => ['minute_format' => 'hh_mm'],
                'break_hrs' => ['minute_format' => 'decimal'],
            ],
        ]];
        $builder = new CustomReportTableBuilder;

        $vertical = $builder->buildForEmployees(
            $fields,
            '2026-01-01',
            '2026-01-02',
            'vertical',
            [$employee],
        );
        $horizontal = $builder->buildForEmployees(
            $fields,
            '2026-01-01',
            '2026-01-02',
            'horizontal',
            [$employee],
        );

        $this->assertSame([
            ['Employee'],
            ['E001'],
            [],
            ['Date', 'In Out', 'Actual Working Hrs', 'Break Hrs'],
            ['2026-01-01', "IN: 08:05 AM - OUT: 12:00 PM\nIN: 01:30 PM - OUT: 06:05 PM", '08:30', '1.50'],
            ['2026-01-02', 'IN: 09:00 AM - OUT: --', '00:00', '0.00'],
        ], $vertical['rows']);
        $this->assertSame([
            ['Employee'],
            ['E001'],
            [],
            ['Date', '2026-01-01', '2026-01-02'],
            ['In Out', "IN: 08:05 AM - OUT: 12:00 PM\nIN: 01:30 PM - OUT: 06:05 PM", 'IN: 09:00 AM - OUT: --'],
            ['Actual Working Hrs', '08:30', '00:00'],
            ['Break Hrs', '1.50', '0.00'],
        ], $horizontal['rows']);
    }

    public function test_machine_in_out_times_use_the_general_time_format(): void
    {
        DB::table('general_configurations')->insert([
            'key' => 'time_format',
            'value' => 'H:i',
        ]);
        $employee = new User;
        $employee->setRawAttributes(['id' => 7, 'code' => 'E001'], true);

        $report = (new CustomReportTableBuilder)->buildForEmployees(
            [[
                'field_name' => 'machine_in_out',
                'machine_in_out' => [
                    ['machine_id' => 11, 'sequence' => 1, 'sub_sequence' => 1],
                    ['machine_id' => 12, 'sequence' => 1, 'sub_sequence' => 2],
                ],
            ]],
            '2026-01-01',
            '2026-01-01',
            'vertical',
            [$employee],
        );

        $this->assertSame([
            ['Employee'],
            ['E001'],
            [],
            ['Date', 'Device Seq 1 (Gate IN, Gate OUT)'],
            ['2026-01-01', '08:05 - 13:30 (05:25)'],
        ], $report['rows']);
    }

    public function test_numeric_employee_codes_are_bound_as_strings_for_attendance_log_lookup(): void
    {
        DB::table('attendances2026')->insert([
            'user_id' => 7,
            'date' => '2026-01-03',
            'in_time' => '2026-01-03 08:00:00',
            'out_time' => '2026-01-03 17:00:00',
        ]);
        DB::table('attendance_logs')->insert([
            ['user_id' => null, 'user_code' => '1067', 'dms_user_id' => null, 'dms_device_id' => 101, 'datetime' => '2026-01-03 08:00:00', 'is_out' => false],
            ['user_id' => null, 'user_code' => 'T003', 'dms_user_id' => null, 'dms_device_id' => 101, 'datetime' => '2026-01-03 08:05:00', 'is_out' => false],
        ]);

        $attendanceLogBindings = null;
        DB::listen(static function (QueryExecuted $query) use (&$attendanceLogBindings): void {
            if (str_contains($query->sql, 'attendance_logs') && str_contains($query->sql, 'user_code')) {
                $attendanceLogBindings = $query->bindings;
            }
        });

        $employee = new User;
        $employee->setRawAttributes(['id' => 7, 'code' => '1067'], true);
        (new CustomReportTableBuilder)->buildForEmployees(
            [[
                'field_name' => 'machine_in_out',
                'machine_in_out' => [
                    ['machine_id' => 11, 'sequence' => 1, 'sub_sequence' => 1],
                ],
            ]],
            '2026-01-03',
            '2026-01-03',
            'vertical',
            [$employee],
        );

        $this->assertNotNull($attendanceLogBindings);
        $this->assertTrue(in_array('1067', $attendanceLogBindings, true));
        $this->assertFalse(in_array(1067, $attendanceLogBindings, true));
    }

    public function test_machine_sequence_configuration_is_validated_and_retained(): void
    {
        $input = [
            'report_name' => 'Machine report',
            'date_range_preset' => 'today',
            'report_orientation' => 'vertical',
            'summary_orientation' => 'vertical',
            'status' => 1,
            'custom_report_fields' => [[
                'field_name' => 'machine_in_out',
                'date_time_format' => 'default',
                'minute_format' => 'default',
                'use_in_summary' => false,
                'machine_in_out' => [[
                    'machine_id' => '11',
                    'sequence' => '1',
                    'sub_sequence' => '1',
                ]],
            ]],
            'custom_report_filter' => [],
        ];
        $request = StoreCustomReportRequest::create('/', 'POST', $input);
        $validator = Validator::make($request->all(), CustomReportRequestRules::rules());
        CustomReportRequestRules::withValidator($request, $validator);

        $this->assertTrue($validator->passes(), $validator->errors()->toJson());
        $this->assertSame(
            $input['custom_report_fields'][0]['machine_in_out'],
            $validator->validated()['custom_report_fields'][0]['machine_in_out'],
        );

        $input['custom_report_fields'][0]['machine_in_out'] = [];
        $request = StoreCustomReportRequest::create('/', 'POST', $input);
        $validator = Validator::make($request->all(), CustomReportRequestRules::rules());
        CustomReportRequestRules::withValidator($request, $validator);

        $this->assertFalse($validator->passes());
        $this->assertArrayHasKey('custom_report_fields.0.machine_in_out', $validator->errors()->messages());
    }

    public function test_in_out_details_accept_actual_working_and_break_minute_formats(): void
    {
        $input = [
            'report_name' => 'In Out report',
            'date_range_preset' => 'today',
            'report_orientation' => 'vertical',
            'summary_orientation' => 'vertical',
            'status' => 1,
            'custom_report_fields' => [[
                'field_name' => 'in_out',
                'date_time_format' => 'default',
                'minute_format' => 'default',
                'use_in_summary' => false,
                'machine_in_out' => [],
                'in_out_details' => [
                    'actual_working_hrs' => ['minute_format' => 'hh_mm'],
                    'break_hrs' => ['minute_format' => 'decimal'],
                ],
            ]],
            'custom_report_filter' => [],
        ];

        $request = StoreCustomReportRequest::create('/', 'POST', $input);
        $validator = Validator::make($request->all(), CustomReportRequestRules::rules());
        CustomReportRequestRules::withValidator($request, $validator);

        $this->assertTrue($validator->passes(), $validator->errors()->toJson());
        $this->assertSame(
            $input['custom_report_fields'][0]['in_out_details'],
            $validator->validated()['custom_report_fields'][0]['in_out_details'],
        );
    }

    public function test_machine_punches_are_grouped_by_attendance_date_for_overnight_shifts(): void
    {
        DB::table('attendances2026')->insert([
            ['user_id' => 7, 'date' => '2026-01-10', 'in_time' => '2026-01-10 20:00:00', 'out_time' => '2026-01-11 06:00:00'],
            ['user_id' => 7, 'date' => '2026-01-11', 'in_time' => '2026-01-11 09:00:00', 'out_time' => '2026-01-11 18:00:00'],
        ]);
        DB::table('attendance_logs')->insert([
            ['user_id' => 7, 'user_code' => null, 'dms_user_id' => null, 'dms_device_id' => 101, 'datetime' => '2026-01-10 20:00:00', 'is_out' => false],
            ['user_id' => 7, 'user_code' => null, 'dms_user_id' => null, 'dms_device_id' => 102, 'datetime' => '2026-01-11 06:00:00', 'is_out' => true],
            ['user_id' => 7, 'user_code' => null, 'dms_user_id' => null, 'dms_device_id' => 101, 'datetime' => '2026-01-11 09:00:00', 'is_out' => false],
            ['user_id' => 7, 'user_code' => null, 'dms_user_id' => null, 'dms_device_id' => 102, 'datetime' => '2026-01-11 18:00:00', 'is_out' => true],
        ]);

        $employee = new User;
        $employee->setRawAttributes(['id' => 7, 'code' => 'E001'], true);
        $report = (new CustomReportTableBuilder)->buildForEmployees(
            [
                ['field_name' => 'machine_in_out', 'machine_in_out' => [
                    ['machine_id' => 11, 'sequence' => 1, 'sub_sequence' => 1],
                    ['machine_id' => 12, 'sequence' => 1, 'sub_sequence' => 2],
                ]],
            ],
            '2026-01-11',
            '2026-01-11',
            'vertical',
            [$employee],
        );

        $this->assertSame([
            ['Employee'],
            ['E001'],
            [],
            ['Date', 'Device Seq 1 (Gate IN, Gate OUT)'],
            ['2026-01-11', '09:00 AM - 06:00 PM (09:00)'],
        ], $report['rows']);
    }

    public function test_machine_sequence_only_uses_punches_inside_attendance_in_out_window(): void
    {
        DB::table('attendances2026')->insert([
            'user_id' => 7,
            'date' => '2026-01-12',
            'in_time' => '2026-01-12 08:30:00',
            'out_time' => '2026-01-12 17:30:00',
        ]);
        DB::table('attendance_logs')->insert([
            ['user_id' => 7, 'dms_device_id' => 101, 'datetime' => '2026-01-12 07:45:00', 'is_out' => false],
            ['user_id' => 7, 'dms_device_id' => 101, 'datetime' => '2026-01-12 08:45:00', 'is_out' => false],
            ['user_id' => 7, 'dms_device_id' => 102, 'datetime' => '2026-01-12 18:15:00', 'is_out' => true],
            ['user_id' => 7, 'dms_device_id' => 102, 'datetime' => '2026-01-12 17:15:00', 'is_out' => true],
        ]);

        $employee = new User;
        $employee->setRawAttributes(['id' => 7, 'code' => 'E001'], true);
        $report = (new CustomReportTableBuilder)->buildForEmployees(
            [[
                'field_name' => 'machine_in_out',
                'machine_in_out' => [
                    ['machine_id' => 11, 'sequence' => 1, 'sub_sequence' => 1],
                    ['machine_id' => 12, 'sequence' => 1, 'sub_sequence' => 2],
                ],
            ]],
            '2026-01-12',
            '2026-01-12',
            'vertical',
            [$employee],
        );

        $this->assertSame([
            ['Employee'],
            ['E001'],
            [],
            ['Date', 'Device Seq 1 (Gate IN, Gate OUT)'],
            ['2026-01-12', '08:45 AM - 05:15 PM (08:30)'],
        ], $report['rows']);
    }
}
