<?php

namespace Tests\Feature;

use App\Http\Controllers\Tenant\DashboardController;
use App\Models\Tenant\User;
use App\Services\Tenant\BirthdayQuoteService;
use App\Services\Tenant\BirthdayWishService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TenantDashboardTest extends TestCase
{
    public function test_dashboard_uses_the_correct_tenant_view(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->tinyInteger('status')->default(1);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('fname')->nullable();
            $table->string('mname')->nullable();
            $table->string('lname')->nullable();
            $table->string('code')->nullable();
            $table->string('email')->nullable();
            $table->string('number')->nullable();
            $table->string('profile_pic')->nullable();
            $table->string('user_type')->nullable();
            $table->date('dob')->nullable();
            $table->date('join_date')->nullable();
            $table->date('left_date')->nullable();
            $table->boolean('is_inactive')->default(false);
            $table->json('department_id')->nullable();
            $table->json('company_id')->nullable();
            $table->json('location_id')->nullable();
            $table->json('sub_department_id')->nullable();
            $table->json('category_id')->nullable();
            $table->json('sub_category_id')->nullable();
            $table->json('designation_id')->nullable();
            $table->json('grade_id')->nullable();
            $table->json('unit_id')->nullable();
            $table->json('bus_route_id')->nullable();
            $table->unsignedBigInteger('team_id')->nullable();
            $table->unsignedBigInteger('canteen_facility_id')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        foreach ([
            'departments',
            'sub_departments',
            'sub_categories',
            'units',
            'grades',
            'bus_routes',
            'teams',
            'canteen_facilities',
            'areas',
            'machines',
            'categories',
            'designations',
            'approval_flows',
        ] as $tableName) {
            Schema::create($tableName, function (Blueprint $table) {
                $table->id();
                $table->string('name')->nullable();
                if ($table->getTable() === 'machines') {
                    $table->unsignedBigInteger('area_id')->nullable();
                    $table->string('network_status')->nullable();
                }
                $table->softDeletes();
            });
        }

        Schema::create('general_configurations', function (Blueprint $table): void {
            $table->id();
            $table->string('key')->unique();
            $table->string('value')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('announcements', function (Blueprint $table): void {
            $table->id();
            $table->text('message');
            $table->string('attachment')->nullable();
            $table->dateTime('from_date');
            $table->dateTime('to_date');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('announcement_department', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('announcement_id');
            $table->unsignedBigInteger('department_id');
            $table->timestamps();
        });

        Schema::create('user_area', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('area_id');
            $table->timestamps();
        });

        Schema::create('approval_statuses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('approvable_id');
            $table->string('approvable_type');
            $table->string('approval_status');
        });

        Schema::create('approval_status_details', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('approval_status_id');
            $table->unsignedBigInteger('approval_flow_detail_id');
            $table->unsignedInteger('level');
            $table->string('approval_status');
            $table->timestamps();
        });

        Schema::create('approval_flow_details', function (Blueprint $table) {
            $table->id();
        });

        Schema::create('approval_flow_detail_user', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('approval_flow_detail_id');
            $table->unsignedBigInteger('user_id');
        });

        Schema::create('status_masters', function (Blueprint $table) {
            $table->id();
            $table->string('code');
            $table->string('alias');
            $table->string('description');
            $table->timestamps();
        });

        Schema::create('leave_types', function (Blueprint $table) {
            $table->id();
            $table->string('code');
            $table->string('description')->nullable();
            $table->unsignedBigInteger('location_id')->nullable();
            $table->tinyInteger('status')->default(1);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('leave_applications', function (Blueprint $table) {
            $table->id();
            $table->tinyInteger('status')->default(1);
            $table->unsignedBigInteger('leave_type_id')->nullable();
            $table->dateTime('application_date')->nullable();
            $table->date('from_date')->nullable();
            $table->date('to_date')->nullable();
            $table->boolean('is_only_half')->default(false);
            $table->boolean('is_first_half')->default(false);
            $table->boolean('is_second_half')->default(false);
            $table->decimal('leave_count', 10, 2)->nullable();
            $table->softDeletes();
        });

        Schema::create('leave_application_users', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('leave_application_id');
            $table->unsignedBigInteger('user_id');
            $table->timestamps();
        });

        Schema::create('status_musters', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('status_master_id')->nullable();
            $table->float('day_count');
            $table->integer('year');
            $table->boolean('is_locked');
            $table->timestamps();
        });

        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code');
            $table->time('in_time')->nullable();
            $table->time('out_time')->nullable();
            $table->softDeletes();
        });

        Schema::create('shift_musters', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->unsignedBigInteger('user_id');
            $table->json('shift')->nullable();
            $table->unsignedBigInteger('calculated_shift')->nullable();
        });

        DB::table('companies')->insert([
            ['id' => 1, 'name' => 'Alpha Co'],
            ['id' => 2, 'name' => 'Beta Co'],
        ]);
        DB::table('locations')->insert([
            ['id' => 1, 'name' => 'Head Office'],
            ['id' => 2, 'name' => 'Branch'],
        ]);
        DB::table('departments')->insert([
            ['id' => 1, 'name' => 'HR'],
            ['id' => 2, 'name' => 'Engineering'],
        ]);
        $expiredDate = today()->subDay()->toDateTimeString();
        DB::table('announcements')->insert([
            [
                'id' => 1,
                'message' => 'Expired announcement still appears',
                'from_date' => $expiredDate,
                'to_date' => $expiredDate,
                'user_id' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => 2,
                'message' => 'Announcement ends today',
                'from_date' => today()->startOfDay()->toDateTimeString(),
                'to_date' => today()->endOfDay()->toDateTimeString(),
                'user_id' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
        DB::table('announcement_department')->insert([
            [
                'announcement_id' => 1,
                'department_id' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'announcement_id' => 2,
                'department_id' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
        foreach ([
            'sub_departments',
            'sub_categories',
            'categories',
            'designations',
            'grades',
            'units',
            'bus_routes',
            'teams',
            'canteen_facilities',
            'areas',
        ] as $tableName) {
            DB::table($tableName)->insert(['id' => 1, 'name' => ucfirst(str_replace('_', ' ', $tableName))]);
        }

        DB::table('users')->insert(collect(range(1, 8))->map(static fn (int $id): array => [
            'id' => $id,
            'name' => 'Employee '.$id,
            'user_type' => $id === 1 ? 'admin' : 'employee',
            'dob' => $id === 2 ? today()->toDateString() : ($id === 3 || $id === 5 ? today()->copy()->addDay()->toDateString() : ($id === 4 ? today()->toDateString() : null)),
            'left_date' => $id === 5 ? today()->toDateString() : null,
            'is_inactive' => $id === 4,
            'department_id' => in_array($id, [2, 5, 6, 8], true) ? '[1]' : (in_array($id, [3, 4, 7], true) ? '[2]' : null),
            'company_id' => $id === 2 ? '[1]' : ($id === 3 ? '[1,2]' : null),
            'location_id' => $id === 2 ? '[1]' : ($id === 3 ? '[1,2]' : null),
            'sub_department_id' => $id === 2 ? '[1]' : null,
            'category_id' => $id === 2 ? '[1]' : null,
            'sub_category_id' => $id === 2 ? '[1]' : null,
            'designation_id' => $id === 2 ? '[1]' : null,
            'grade_id' => $id === 2 ? '[1]' : null,
            'unit_id' => $id === 2 ? '[1]' : null,
            'bus_route_id' => $id === 2 ? '[1]' : null,
            'team_id' => $id === 2 ? 1 : null,
            'canteen_facility_id' => $id === 2 ? 1 : null,
            'created_at' => now(),
            'updated_at' => now(),
        ])->all());
        DB::table('users')->where('id', 2)->update([
            'profile_pic' => 'employee-profiles/birthday.png',
        ]);
        DB::table('user_area')->insert([
            ['user_id' => 2, 'area_id' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('machines')->insert([
            ['id' => 1, 'name' => 'Main Gate', 'area_id' => 1, 'network_status' => 'offline'],
            ['id' => 2, 'name' => 'Office Gate', 'area_id' => 1, 'network_status' => 'offline'],
            ['id' => 3, 'name' => 'Unassigned Device', 'area_id' => null, 'network_status' => 'online'],
        ]);

        $statusMasterIds = [];
        foreach (['AA', 'AP', 'PP', 'CL', 'HL', 'WO', 'PCL', 'CLA'] as $code) {
            $statusMasterIds[$code] = DB::table('status_masters')->insertGetId([
                'code' => $code,
                'alias' => $code,
                'description' => $code,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('status_musters')->insert(collect([
            2 => 'PP',
            3 => 'AA',
            6 => 'CL',
            7 => 'HL',
            8 => 'WO',
        ])->map(static fn (string $code, int $userId): array => [
            'date' => today()->toDateString(),
            'user_id' => $userId,
            'status_master_id' => $statusMasterIds[$code],
            'day_count' => 0,
            'year' => today()->year,
            'is_locked' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ])->values()->all());

        Schema::create('attendances'.now()->year, function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->date('date');
            $table->string('shift_code')->nullable();
            $table->dateTime('shift_in_time')->nullable();
            $table->dateTime('shift_out_time')->nullable();
            $table->dateTime('in_time')->nullable();
            $table->dateTime('out_time')->nullable();
            $table->boolean('is_absent')->default(false);
            $table->boolean('is_half_day')->default(false);
            $table->boolean('is_holiday')->default(false);
            $table->boolean('is_weekoff')->default(false);
            $table->unsignedBigInteger('status_master_id')->nullable();
            $table->boolean('is_late')->default(false);
            $table->unsignedInteger('late_minutes')->default(0);
            $table->boolean('is_early')->default(false);
            $table->unsignedInteger('early_minutes')->default(0);
            $table->boolean('is_over_time')->default(false);
            $table->unsignedInteger('work_time')->default(0);
            $table->unsignedInteger('row_overtime_minutes')->default(0);
            $table->unsignedInteger('total_overtime_minutes')->default(0);
            $table->unsignedInteger('approved_overtime_minutes')->default(0);
            $table->string('remarks')->nullable();
        });

        DB::table('leave_types')->insert([
            'code' => 'CL',
            'description' => 'Casual Leave',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $todayDate = today()->toDateString();
        $yesterdayDate = today()->subDay()->toDateString();
        DB::table('leave_applications')->insert([
            ['id' => 1, 'status' => 1, 'application_date' => now(), 'from_date' => $todayDate, 'to_date' => $todayDate, 'leave_count' => 1, 'deleted_at' => null],
            ['id' => 2, 'status' => 1, 'application_date' => now(), 'from_date' => $todayDate, 'to_date' => $todayDate, 'leave_count' => 1.5, 'deleted_at' => null],
            ['id' => 3, 'status' => 1, 'application_date' => now(), 'from_date' => $todayDate, 'to_date' => $todayDate, 'leave_count' => 1, 'deleted_at' => null],
            ['id' => 4, 'status' => 1, 'application_date' => now(), 'from_date' => $todayDate, 'to_date' => $todayDate, 'leave_count' => 1, 'deleted_at' => null],
            ['id' => 5, 'status' => 1, 'application_date' => now()->subDay(), 'from_date' => $yesterdayDate, 'to_date' => $yesterdayDate, 'leave_count' => 2.5, 'deleted_at' => null],
            ['id' => 6, 'status' => 1, 'application_date' => now()->subDay(), 'from_date' => $todayDate, 'to_date' => $todayDate, 'leave_count' => 1, 'deleted_at' => null],
            ['id' => 7, 'status' => 1, 'application_date' => now(), 'from_date' => $yesterdayDate, 'to_date' => today()->copy()->addDay()->toDateString(), 'leave_count' => 3, 'deleted_at' => null],
        ]);
        DB::table('leave_application_users')->insert([
            ['leave_application_id' => 1, 'user_id' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['leave_application_id' => 2, 'user_id' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['leave_application_id' => 3, 'user_id' => 2, 'created_at' => now(), 'updated_at' => now()],
            ['leave_application_id' => 4, 'user_id' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['leave_application_id' => 5, 'user_id' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['leave_application_id' => 6, 'user_id' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['leave_application_id' => 7, 'user_id' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('approval_statuses')->insert([
            ['approvable_id' => 1, 'approvable_type' => \App\Models\Tenant\LeaveApplication::class, 'approval_status' => 'pending'],
            ['approvable_id' => 2, 'approvable_type' => \App\Models\Tenant\LeaveApplication::class, 'approval_status' => 'approved'],
            ['approvable_id' => 3, 'approvable_type' => \App\Models\Tenant\LeaveApplication::class, 'approval_status' => 'pending'],
            ['approvable_id' => 4, 'approvable_type' => \App\Models\Tenant\LeaveApplication::class, 'approval_status' => 'pending'],
            ['approvable_id' => 4, 'approvable_type' => \App\Models\Tenant\LeaveApplication::class, 'approval_status' => 'rejected'],
            ['approvable_id' => 5, 'approvable_type' => \App\Models\Tenant\LeaveApplication::class, 'approval_status' => 'approved'],
            ['approvable_id' => 6, 'approvable_type' => \App\Models\Tenant\LeaveApplication::class, 'approval_status' => 'pending'],
            ['approvable_id' => 7, 'approvable_type' => \App\Models\Tenant\LeaveApplication::class, 'approval_status' => 'approved'],
        ]);
        $monthStart = today()->startOfMonth();
        DB::table('leave_applications')->insert([
            [
                'id' => 8,
                'status' => 1,
                'leave_type_id' => 1,
                'application_date' => now(),
                'from_date' => $monthStart->copy()->day(9)->toDateString(),
                'to_date' => $monthStart->copy()->day(18)->toDateString(),
                'is_only_half' => false,
                'is_first_half' => false,
                'is_second_half' => false,
                'leave_count' => 10,
            ],
            [
                'id' => 9,
                'status' => 1,
                'leave_type_id' => 1,
                'application_date' => now(),
                'from_date' => $monthStart->copy()->day(15)->toDateString(),
                'to_date' => $monthStart->copy()->day(15)->toDateString(),
                'is_only_half' => false,
                'is_first_half' => false,
                'is_second_half' => false,
                'leave_count' => 1,
            ],
            [
                'id' => 10,
                'status' => 1,
                'leave_type_id' => 1,
                'application_date' => now(),
                'from_date' => $monthStart->copy()->day(20)->toDateString(),
                'to_date' => $monthStart->copy()->day(20)->toDateString(),
                'is_only_half' => true,
                'is_first_half' => true,
                'is_second_half' => false,
                'leave_count' => 0.5,
            ],
            [
                'id' => 11,
                'status' => 1,
                'leave_type_id' => 1,
                'application_date' => now(),
                'from_date' => $monthStart->copy()->day(20)->toDateString(),
                'to_date' => $monthStart->copy()->day(20)->toDateString(),
                'is_only_half' => true,
                'is_first_half' => false,
                'is_second_half' => true,
                'leave_count' => 0.5,
            ],
            [
                'id' => 12,
                'status' => 1,
                'leave_type_id' => 1,
                'application_date' => now(),
                'from_date' => $monthStart->copy()->day(22)->toDateString(),
                'to_date' => $monthStart->copy()->day(23)->toDateString(),
                'is_only_half' => false,
                'is_first_half' => false,
                'is_second_half' => false,
                'leave_count' => 2,
            ],
        ]);
        DB::table('leave_application_users')->insert([
            ['leave_application_id' => 8, 'user_id' => 2, 'created_at' => now(), 'updated_at' => now()],
            ['leave_application_id' => 9, 'user_id' => 3, 'created_at' => now(), 'updated_at' => now()],
            ['leave_application_id' => 10, 'user_id' => 6, 'created_at' => now(), 'updated_at' => now()],
            ['leave_application_id' => 11, 'user_id' => 7, 'created_at' => now(), 'updated_at' => now()],
            ['leave_application_id' => 12, 'user_id' => 2, 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('approval_statuses')->insert([
            ['approvable_id' => 8, 'approvable_type' => \App\Models\Tenant\LeaveApplication::class, 'approval_status' => 'pending'],
            ['approvable_id' => 9, 'approvable_type' => \App\Models\Tenant\LeaveApplication::class, 'approval_status' => 'approved'],
            ['approvable_id' => 10, 'approvable_type' => \App\Models\Tenant\LeaveApplication::class, 'approval_status' => 'pending'],
            ['approvable_id' => 11, 'approvable_type' => \App\Models\Tenant\LeaveApplication::class, 'approval_status' => 'approved'],
            ['approvable_id' => 12, 'approvable_type' => \App\Models\Tenant\LeaveApplication::class, 'approval_status' => 'pending'],
        ]);

        foreach ([
            ['user_id' => 2, 'date' => today()->toDateString(), 'in_time' => now(), 'out_time' => now(), 'status_master_id' => $statusMasterIds['PP'], 'is_holiday' => false, 'is_weekoff' => false],
            ['user_id' => 2, 'date' => today()->subDay()->toDateString(), 'in_time' => now()->subDay(), 'out_time' => now()->subDay(), 'status_master_id' => $statusMasterIds['PP'], 'is_holiday' => false, 'is_weekoff' => false],
            ['user_id' => 3, 'date' => today()->toDateString(), 'in_time' => null, 'out_time' => null, 'status_master_id' => $statusMasterIds['AA'], 'is_holiday' => false, 'is_weekoff' => false],
            ['user_id' => 6, 'date' => today()->toDateString(), 'in_time' => now(), 'out_time' => null, 'status_master_id' => $statusMasterIds['CLA'], 'is_holiday' => false, 'is_weekoff' => false],
            ['user_id' => 4, 'date' => today()->toDateString(), 'in_time' => null, 'out_time' => now(), 'status_master_id' => null, 'is_holiday' => false, 'is_weekoff' => false],
            ['user_id' => 7, 'date' => today()->toDateString(), 'in_time' => now(), 'out_time' => now(), 'status_master_id' => $statusMasterIds['PCL'], 'is_half_day' => true, 'is_holiday' => true, 'is_weekoff' => false],
            ['user_id' => 8, 'date' => today()->toDateString(), 'in_time' => now(), 'out_time' => now(), 'status_master_id' => $statusMasterIds['AP'], 'is_half_day' => true, 'is_holiday' => false, 'is_weekoff' => true],
            ['user_id' => 5, 'date' => today()->subDay()->toDateString(), 'in_time' => now(), 'out_time' => now(), 'status_master_id' => null, 'is_holiday' => false, 'is_weekoff' => false],
            ['user_id' => 999, 'date' => today()->toDateString(), 'in_time' => now(), 'out_time' => now(), 'status_master_id' => null, 'is_holiday' => false, 'is_weekoff' => false],
        ] as $attendanceRow) {
            DB::table('attendances'.now()->year)->insert($attendanceRow);
        }
        DB::table('attendances'.now()->year)
            ->where('user_id', 2)
            ->whereDate('date', today())
            ->update([
                'is_late' => true,
                'late_minutes' => 30,
                'is_early' => true,
                'early_minutes' => 15,
                'work_time' => 561,
                'is_over_time' => true,
                'row_overtime_minutes' => 125,
                'total_overtime_minutes' => 125,
                'approved_overtime_minutes' => 60,
            ]);
        foreach ([
            [
                'user_id' => 1,
                'date' => today()->toDateString(),
                'in_time' => now(),
                'out_time' => now(),
                'status_master_id' => $statusMasterIds['PP'],
                'is_late' => true,
                'is_over_time' => true,
            ],
            [
                'user_id' => 1,
                'date' => today()->toDateString(),
                'in_time' => now(),
                'status_master_id' => $statusMasterIds['AP'],
                'is_early' => true,
                'is_half_day' => true,
            ],
            [
                'user_id' => 1,
                'date' => today()->toDateString(),
                'status_master_id' => $statusMasterIds['AA'],
                'is_absent' => true,
            ],
            [
                'user_id' => 1,
                'date' => today()->toDateString(),
                'status_master_id' => $statusMasterIds['CL'],
            ],
            [
                'user_id' => 1,
                'date' => today()->toDateString(),
                'status_master_id' => $statusMasterIds['WO'],
                'is_weekoff' => true,
            ],
            [
                'user_id' => 1,
                'date' => today()->subDay()->toDateString(),
                'in_time' => now()->subDay(),
                'out_time' => now()->subDay(),
                'status_master_id' => $statusMasterIds['PP'],
            ],
        ] as $attendanceRow) {
            DB::table('attendances'.now()->year)->insert($attendanceRow);
        }

        $user = new User();
        $user->forceFill([
            'id' => 1,
            'name' => 'Aarav Patel',
            'code' => 'EMP-001',
            'email' => 'aarav@example.com',
            'number' => '+91 98765 43210',
            'profile_pic' => 'employee-profiles/aarav.png',
            'dob' => '1990-03-10',
            'join_date' => '2020-06-15',
            'department_id' => [1],
            'designation_id' => [1],
        ]);
        Auth::guard('tenant')->setUser($user);

        $response = app(DashboardController::class)->index();

        $this->assertSame('index', $response->name());
        $machineStatusByArea = $response->getData()['machineStatusByArea'];
        $this->assertCount(2, $machineStatusByArea);
        $this->assertSame('Areas', $machineStatusByArea[0]['area']);
        $this->assertSame(2, $machineStatusByArea[0]['total']);
        $this->assertSame(0, $machineStatusByArea[0]['online']);
        $this->assertSame(2, $machineStatusByArea[0]['offline']);
        $this->assertSame('Offline', $machineStatusByArea[0]['machines'][0]['status']);
        $this->assertSame('Unassigned area', $machineStatusByArea[1]['area']);
        $this->assertSame(1, $machineStatusByArea[1]['online']);
        $this->assertTrue($response->getData()['canViewAnnouncements']);
        $announcementEntries = $response->getData()['dashboardAnnouncementGroups']->get('HR');
        $this->assertCount(1, $announcementEntries);
        $this->assertSame('Announcement ends today', $announcementEntries[0]['announcement']->message);
        $this->assertSame('Active', $announcementEntries[0]['status']);
        $this->assertSame(['Employee 2'], $response->getData()['birthdaysToday']->pluck('name')->all());
        $this->assertSame(['Employee 3'], $response->getData()['birthdaysTomorrow']->pluck('name')->all());
        $this->assertSame('Designations', $response->getData()['birthdaysToday']->first()['designation']);
        $this->assertSame(
            tenant_asset('employee-profiles/birthday.png'),
            $response->getData()['birthdaysToday']->first()['profile_pic_url'],
        );
        $this->assertSame('Employee', $response->getData()['birthdaysTomorrow']->first()['designation']);
        $this->assertNull($response->getData()['birthdaysTomorrow']->first()['profile_pic_url']);
        $this->assertSame([
            'today' => '0h 00m',
            'week' => '0h 00m',
            'month' => '0h 00m',
            'overtime' => '0h 00m',
        ], $response->getData()['attendanceHoursSummary']);
        $employeeOvertimeChart = $response->getData()['employeeOvertimeChart'];
        $this->assertSame(today()->startOfMonth()->toDateString(), $employeeOvertimeChart['start_date']);
        $this->assertSame(today()->endOfMonth()->toDateString(), $employeeOvertimeChart['end_date']);
        $employee2Overtime = collect($employeeOvertimeChart['employees'])
            ->firstWhere('user_id', 2);
        $this->assertSame(125, $employee2Overtime['total_minutes']);
        $this->assertSame(60, $employee2Overtime['approved_minutes']);
        $this->assertSame(1, $employee2Overtime['record_count']);
        $leaveConflictTimeline = $response->getData()['leaveConflictTimeline'];
        $this->assertSame(
            today()->startOfMonth()->toDateString(),
            $response->getData()['leaveConflictStartDate'],
        );
        $this->assertSame(
            today()->endOfMonth()->toDateString(),
            $response->getData()['leaveConflictEndDate'],
        );
        $conflictDay = collect($leaveConflictTimeline['days'])->firstWhere(
            'date',
            $monthStart->copy()->day(15)->toDateString(),
        );
        $this->assertContains('Employee 2', $conflictDay['conflicts']);
        $this->assertContains('Employee 3', $conflictDay['conflicts']);
        $halfDayOnlyDate = collect($leaveConflictTimeline['days'])->firstWhere(
            'date',
            $monthStart->copy()->day(20)->toDateString(),
        );
        $this->assertNotContains('Employee 6', $halfDayOnlyDate['conflicts']);
        $this->assertNotContains('Employee 7', $halfDayOnlyDate['conflicts']);
        $employee2TimelineRow = collect($leaveConflictTimeline['rows'])->firstWhere('employee_id', 2);
        $this->assertCount(1, collect($leaveConflictTimeline['rows'])->where('employee_id', 2));
        $this->assertEqualsCanonicalizing(
            [3, 8, 12],
            array_column($employee2TimelineRow['leaves'], 'application_id'),
        );
        $timelineApplicationIds = collect($leaveConflictTimeline['rows'])
            ->flatMap(static fn (array $row): array => array_column($row['leaves'], 'application_id'))
            ->all();
        $this->assertContains(8, $timelineApplicationIds);
        $this->assertContains(9, $timelineApplicationIds);
        $this->assertNotContains(4, $timelineApplicationIds);
        $nextMonthStart = $monthStart->copy()->addMonth();
        $nextMonthEnd = $nextMonthStart->copy()->endOfMonth();
        request()->query->set('leave_conflict_start', $nextMonthStart->toDateString());
        request()->query->set('leave_conflict_end', $nextMonthEnd->toDateString());
        $this->assertSame(
            today()->startOfMonth()->toDateString(),
            app(DashboardController::class)->index()->getData()['leaveConflictStartDate'],
        );
        request()->query->remove('leave_conflict_start');
        request()->query->remove('leave_conflict_end');
        $leaveConflictsRoute = app('router')->getRoutes()->getByName('tenant.dashboard.leave-conflicts');
        $this->assertNotNull($leaveConflictsRoute);
        $this->assertContains('POST', $leaveConflictsRoute->methods());
        $this->assertNotContains('GET', $leaveConflictsRoute->methods());
        $overtimeDetailsRoute = app('router')->getRoutes()->getByName('tenant.dashboard.overtime-details');
        $this->assertNotNull($overtimeDetailsRoute);
        $this->assertContains('POST', $overtimeDetailsRoute->methods());
        $overtimeChartRoute = app('router')->getRoutes()->getByName('tenant.dashboard.overtime-chart');
        $this->assertNotNull($overtimeChartRoute);
        $this->assertContains('POST', $overtimeChartRoute->methods());
        $overtimeChartRange = [
            'overtime_start' => today()->toDateString(),
            'overtime_end' => today()->toDateString(),
        ];
        $overtimeChartResponse = app(DashboardController::class)
            ->overtimeChart(Request::create('/dashboard/overtime/chart', 'POST', $overtimeChartRange))
            ->getData(true);
        $this->assertSame($overtimeChartRange['overtime_start'], $overtimeChartResponse['start_date']);
        $this->assertSame($overtimeChartRange['overtime_end'], $overtimeChartResponse['end_date']);
        $this->assertSame(
            125,
            collect($overtimeChartResponse['employees'])->firstWhere('user_id', 2)['total_minutes'],
        );
        $overtimeDetailsResponse = app(DashboardController::class)
            ->overtimeDetails(Request::create(
                '/dashboard/overtime/details',
                'POST',
                ['user_id' => 2] + $overtimeChartRange,
            ))
            ->getData(true);
        $this->assertSame('Employee 2', $overtimeDetailsResponse['employee']);
        $this->assertSame(
            today()->format('d M Y').' – '.today()->format('d M Y'),
            $overtimeDetailsResponse['period'],
        );
        $this->assertSame($overtimeChartRange['overtime_start'], $overtimeDetailsResponse['start_date']);
        $this->assertCount(1, $overtimeDetailsResponse['records']);
        $this->assertSame(125, $overtimeDetailsResponse['records'][0]['total_overtime_minutes']);
        $this->assertSame(60, $overtimeDetailsResponse['records'][0]['approved_overtime_minutes']);
        $this->assertSame([
            'current_page' => 1,
            'last_page' => 1,
            'per_page' => 10,
            'total' => 1,
        ], $overtimeDetailsResponse['pagination']);
        for ($daysAgo = 1; $daysAgo <= 10; $daysAgo++) {
            DB::table('attendances'.now()->year)->insert([
                'user_id' => 2,
                'date' => today()->subDays($daysAgo)->toDateString(),
                'total_overtime_minutes' => 30,
            ]);
        }
        $overtimePaginationRange = [
            'overtime_start' => today()->subDays(10)->toDateString(),
            'overtime_end' => today()->toDateString(),
        ];
        $overtimePageOne = app(DashboardController::class)
            ->overtimeDetails(Request::create(
                '/dashboard/overtime/details',
                'POST',
                ['user_id' => 2, 'per_page' => 10] + $overtimePaginationRange,
            ))
            ->getData(true);
        $this->assertCount(10, $overtimePageOne['records']);
        $this->assertSame([
            'current_page' => 1,
            'last_page' => 2,
            'per_page' => 10,
            'total' => 11,
        ], $overtimePageOne['pagination']);
        $overtimePageTwo = app(DashboardController::class)
            ->overtimeDetails(Request::create(
                '/dashboard/overtime/details',
                'POST',
                ['user_id' => 2, 'page' => 2, 'per_page' => 10] + $overtimePaginationRange,
            ))
            ->getData(true);
        $this->assertCount(1, $overtimePageTwo['records']);
        $this->assertSame(2, $overtimePageTwo['pagination']['current_page']);
        $leaveConflictsRequest = Request::create(
            '/dashboard/leave-conflicts',
            'POST',
            [
                'leave_conflict_start' => $monthStart->copy()->day(15)->toDateString(),
                'leave_conflict_end' => $monthStart->copy()->day(15)->toDateString(),
            ],
        );
        $leaveConflictsResponse = app(DashboardController::class)
            ->leaveConflicts($leaveConflictsRequest)
            ->getData(true);
        $this->assertSame(
            $monthStart->copy()->day(15)->toDateString(),
            $leaveConflictsResponse['leaveConflictStartDate'],
        );
        $this->assertCount(1, $leaveConflictsResponse['leaveConflictTimeline']['days']);
        $this->assertSame(1, $leaveConflictsResponse['leaveConflictTimeline']['conflict_date_count']);
        $this->assertArrayHasKey('tenantId', $response->getData());
        $this->assertArrayHasKey('domain', $response->getData());
        $this->assertArrayHasKey('recentUsers', $response->getData());
        $this->assertSame('Aarav Patel', $response->getData()['currentUserName']);
        $this->assertSame('employee-profiles/aarav.png', $response->getData()['currentUserProfilePic']);
        $this->assertSame(2.5, $response->getData()['totalLeaves']);
        $this->assertSame(1, $response->getData()['pendingLeaveRequests']);
        $this->assertSame('today', $response->getData()['leaveDetailsPeriod']);
        $this->assertSame('1990-03-10', $response->getData()['currentUserDob']->toDateString());
        $this->assertSame('2020-06-15', $response->getData()['currentUserJoinDate']->toDateString());
        $this->assertSame([
            'name' => 'Aarav Patel',
            'profile_pic_url' => tenant_asset('employee-profiles/aarav.png'),
            'designation' => 'Designations',
            'department' => 'HR',
            'code' => 'EMP-001',
            'phone' => '+91 98765 43210',
            'email' => 'aarav@example.com',
            'joined_on' => '15 Jun 2020',
        ], $response->getData()['employeeProfile']);
        $this->assertSame('today', $response->getData()['employeeStatusPeriod']);
        $this->assertTrue($response->getData()['canApprovePendingRequests']);
        $this->assertSame(0, $response->getData()['pendingApprovalCount']);
        $this->assertCount(5, $response->getData()['requestDashboardSummary']['categories']);
        $this->assertSame([], $response->getData()['requestDashboardSummary']['latest']);
        $this->assertCount(9, $response->getData()['applicationModules']);
        $this->assertSame(4, $response->getData()['attendanceCount']);
        $this->assertSame(8, $response->getData()['userCount']);
        $this->assertSame(5, $response->getData()['totalEmployees']);
        $this->assertSame(5, $response->getData()['attendanceOverviewTotal']);
        $this->assertSame([
            'present' => 1,
            'partial_absent' => 1,
            'complete_absent' => 1,
            'leave' => 1,
            'late' => 1,
            'early' => 1,
            'week_off' => 1,
            'overtime' => 1,
        ], $response->getData()['attendanceOverviewCounts']);
        $this->assertSame([
            'present' => 1,
            'partial_absent' => 2,
            'complete_absent' => 1,
            'leave' => 2,
        ], $response->getData()['employeeStatusCounts']);
        $this->assertCount(1, $response->getData()['topPerformers']);
        $this->assertSame(2, $response->getData()['topPerformers']->first()['id']);
        $this->assertCount(2, $response->getData()['structureSections']);
        $this->assertCount(9, $response->getData()['structureSections'][0]['cards']);
        $this->assertCount(4, $response->getData()['structureSections'][1]['cards']);
        $this->assertSame(7, $response->getData()['structureSections'][1]['cards'][2]['count']);
        $this->assertSame(['HR', 'Engineering'], $response->getData()['employeeGroupings']['department']['categories']);
        $this->assertSame([1, 2], $response->getData()['employeeGroupings']['department']['categoryIds']);
        $this->assertSame([3, 2], $response->getData()['employeeGroupings']['department']['data']);
        $this->assertSame([2, 1], $response->getData()['employeeGroupings']['department']['present']);
        $this->assertSame([0, 1], $response->getData()['employeeGroupings']['department']['absent']);
        $this->assertSame(['Alpha Co', 'Beta Co'], $response->getData()['employeeGroupings']['company']['categories']);
        $this->assertSame([2, 1], $response->getData()['employeeGroupings']['company']['data']);
        $this->assertSame(['Head Office', 'Branch'], $response->getData()['employeeGroupings']['location']['categories']);
        $this->assertSame([2, 1], $response->getData()['employeeGroupings']['location']['data']);
        request()->query->set('employee_status_period', 'yesterday');
        $yesterdayResponse = app(DashboardController::class)->index();
        $this->assertSame('yesterday', $yesterdayResponse->getData()['employeeStatusPeriod']);
        $this->assertSame(1, $yesterdayResponse->getData()['employeeStatusCounts']['present']);
        $jsonRequest = Request::create(
            '/dashboard/employee-status',
            'POST',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            json_encode(['employee_status_period' => 'yesterday'])
        );
        $jsonResponse = app(DashboardController::class)->employeeStatus($jsonRequest)->getData(true);
        $this->assertSame('yesterday', $jsonResponse['employeeStatusPeriod']);
        $this->assertSame(1, $jsonResponse['employeeStatusCounts']['present']);
        $filteredStatusRequest = Request::create(
            '/dashboard/employee-status',
            'POST',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            json_encode([
                'employee_status_period' => 'today',
                'employee_status_grouping' => 'department',
                'employee_status_master_id' => 1,
            ])
        );
        $filteredStatusResponse = app(DashboardController::class)
            ->employeeStatus($filteredStatusRequest)
            ->getData(true);
        $this->assertSame(3, $filteredStatusResponse['totalEmployees']);
        $this->assertSame([
            'present' => 1,
            'partial_absent' => 2,
            'complete_absent' => 0,
            'leave' => 1,
        ], $filteredStatusResponse['employeeStatusCounts']);
        $this->assertSame('department', $filteredStatusResponse['employeeStatusGrouping']);
        $this->assertSame(1, $filteredStatusResponse['employeeStatusMasterId']);
        $employeeDetailsRequest = Request::create(
            '/dashboard/employee-status/employees',
            'POST',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            json_encode([
                'employee_status_period' => 'yesterday',
                'status' => 'present',
            ])
        );
        $employeeDetailsResponse = app(DashboardController::class)
            ->employeeStatusEmployees($employeeDetailsRequest)
            ->getData(true);
        $this->assertSame('yesterday', $employeeDetailsResponse['employeeStatusPeriod']);
        $this->assertSame('present', $employeeDetailsResponse['status']);
        $this->assertSame(['Employee 2'], array_column($employeeDetailsResponse['employees'], 'name'));
        $this->assertSame([today()->subDay()->toDateString()], $employeeDetailsResponse['employees'][0]['dates']);
        $this->assertSame([
            'current_page' => 1,
            'last_page' => 1,
            'per_page' => 10,
            'total' => 1,
        ], $employeeDetailsResponse['pagination']);
        $filteredEmployeeDetailsRequest = Request::create(
            '/dashboard/employee-status/employees',
            'POST',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            json_encode([
                'employee_status_period' => 'today',
                'status' => 'present',
                'employee_status_grouping' => 'department',
                'employee_status_master_id' => 1,
            ])
        );
        $filteredEmployeeDetailsResponse = app(DashboardController::class)
            ->employeeStatusEmployees($filteredEmployeeDetailsRequest)
            ->getData(true);
        $this->assertSame(['Employee 2'], array_column($filteredEmployeeDetailsResponse['employees'], 'name'));
        $attendanceOverviewRequest = Request::create(
            '/dashboard/attendance-overview',
            'POST',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            json_encode(['attendance_overview_period' => 'yesterday'])
        );
        $attendanceOverviewResponse = app(DashboardController::class)
            ->attendanceOverview($attendanceOverviewRequest)
            ->getData(true);
        $this->assertSame('yesterday', $attendanceOverviewResponse['attendanceOverviewPeriod']);
        $this->assertSame(1, $attendanceOverviewResponse['attendanceOverviewTotal']);
        $this->assertSame(1, $attendanceOverviewResponse['attendanceOverviewCounts']['present']);
        $this->assertSame(0, $attendanceOverviewResponse['attendanceOverviewCounts']['late']);
        $leaveDetailsRequest = Request::create(
            '/dashboard/leave-details',
            'POST',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            json_encode(['leave_details_period' => 'yesterday'])
        );
        $leaveDetailsResponse = app(DashboardController::class)->leaveDetails($leaveDetailsRequest)->getData(true);
        $this->assertSame('yesterday', $leaveDetailsResponse['leaveDetailsPeriod']);
        $this->assertSame(3.5, $leaveDetailsResponse['totalLeaves']);
        $this->assertSame(1, $leaveDetailsResponse['pendingLeaveRequests']);
        $this->assertSame(5, $response->getData()['employeeGroupings']['department']['summaryCount']);
        $this->assertSame(3, $response->getData()['employeeGroupings']['department']['summaryPresentCount']);
        $this->assertSame(1, $response->getData()['employeeGroupings']['department']['summaryAbsentCount']);
        $this->assertCount(13, $response->getData()['employeeGroupings']);
        $this->assertSame([1], $response->getData()['employeeGroupings']['area']['data']);
        $this->assertSame([1], $response->getData()['employeeGroupings']['canteen_facility']['data']);
        $clockInOutEmployees = $response->getData()['clockInOutEmployees'];
        $this->assertSame(
            ['Employee 2', 'Employee 6', 'Employee 7', 'Employee 8'],
            $clockInOutEmployees->pluck('name')->sort()->values()->all(),
        );
        $this->assertSame(561, $clockInOutEmployees->firstWhere('id', 2)['work_time']);
        $this->assertTrue($clockInOutEmployees->firstWhere('id', 2)['is_late']);
        $this->assertTrue($clockInOutEmployees->firstWhere('id', 2)['is_early']);
        $this->assertSame(
            ['Late', 'Early'],
            $response->getData()['clockInOutStatusRecords']->pluck('status')->all(),
        );
        $this->assertStringNotContainsString('/tenancy/assets/', asset('build/favicon.png'));

        $shiftStart = today()->copy()->setTime(8, 0)->toDateTimeString();
        $breakStart = today()->copy()->setTime(12, 0)->toDateTimeString();
        $breakEnd = today()->copy()->setTime(13, 0)->toDateTimeString();
        $shiftEnd = today()->copy()->setTime(17, 0)->toDateTimeString();
        DB::table('attendances'.now()->year)
            ->where('user_id', 2)
            ->whereDate('date', today())
            ->update([
                'shift_in_time' => $shiftStart,
                'shift_out_time' => $shiftEnd,
                'in_time' => $shiftStart,
                'out_time' => $shiftEnd,
                'work_time' => 480,
                'total_overtime_minutes' => 0,
            ]);
        DB::table('in_out_musters'.now()->year)
            ->where('user_id', 2)
            ->whereDate('date', today())
            ->delete();
        DB::table('in_out_musters'.now()->year)->insert([
            [
                'user_id' => 2,
                'date' => today()->toDateString(),
                'in_time' => $shiftStart,
                'out_time' => $breakStart,
            ],
            [
                'user_id' => 2,
                'date' => today()->toDateString(),
                'in_time' => $breakEnd,
                'out_time' => $shiftEnd,
            ],
        ]);
        DB::table('shifts')->insert([
            'id' => 1,
            'name' => 'Morning',
            'code' => 'MORNING',
            'in_time' => '06:00:00',
            'out_time' => '14:00:00',
        ]);
        DB::table('shift_musters')->insert([
            [
                'date' => today()->toDateString(),
                'user_id' => 3,
                'shift' => '[1]',
            ],
            [
                'date' => today()->toDateString(),
                'user_id' => 1,
                'shift' => '[1]',
            ],
        ]);
        $currentUserShiftStart = today()->copy()->setTime(8, 0)->toDateTimeString();
        $currentUserShiftEnd = today()->copy()->setTime(17, 0)->toDateTimeString();
        DB::table('attendances'.now()->year)->insert([
            'user_id' => 1,
            'date' => today()->toDateString(),
            'shift_in_time' => $currentUserShiftStart,
            'shift_out_time' => $currentUserShiftEnd,
            'in_time' => $currentUserShiftStart,
            'out_time' => $currentUserShiftEnd,
            'work_time' => 480,
        ]);
        DB::table('in_out_musters'.now()->year)->insert([
            [
                'user_id' => 1,
                'date' => today()->toDateString(),
                'in_time' => $shiftStart,
                'out_time' => $breakStart,
            ],
            [
                'user_id' => 1,
                'date' => today()->toDateString(),
                'in_time' => $breakEnd,
                'out_time' => $shiftEnd,
            ],
        ]);

        $summaryResponse = app(DashboardController::class)->index();
        $currentUserAttendanceDaySummary = $summaryResponse->getData()['currentUserAttendanceDaySummary'];
        $this->assertSame('9h 00m', $currentUserAttendanceDaySummary['total_working']);
        $this->assertSame(100, $summaryResponse->getData()['currentUserAttendanceProgress']);
        $this->assertSame([
            'today' => '8h 00m',
            'week' => '8h 00m',
            'month' => '8h 00m',
            'overtime' => '0h 00m',
        ], $summaryResponse->getData()['attendanceHoursSummary']);
        $attendanceDaySummary = $summaryResponse->getData()['attendanceDaySummary'];
        $this->assertSame('9h 00m', $attendanceDaySummary['total_working']);
        $this->assertSame('8h 00m', $attendanceDaySummary['productive']);
        $this->assertSame('1h 00m', $attendanceDaySummary['break']);
        $this->assertSame('0h 00m', $attendanceDaySummary['overtime']);
        $this->assertContains('06:00', $attendanceDaySummary['ticks']);
        $this->assertContains('14:00', $attendanceDaySummary['ticks']);
        $this->assertContains('08:00', $attendanceDaySummary['ticks']);
        $this->assertContains('17:00', $attendanceDaySummary['ticks']);
        $this->assertSame(
            '12:00',
            collect($attendanceDaySummary['segments'])->firstWhere('start', '08:00')['end'],
        );
        $this->assertSame(
            '13:00',
            collect($attendanceDaySummary['segments'])->firstWhere('start', '12:00')['end'],
        );
    }

    public function test_birthday_wishes_endpoint_returns_api_quotes_and_generates_tenant_route(): void
    {
        Cache::store('file')->forget(BirthdayQuoteService::CACHE_KEY.'.'.app()->environment());
        Http::fake([
            'https://zenquotes.io/api/quotes' => Http::response([
                ['q' => 'A joyful year is waiting for you.', 'a' => 'API Author One'],
                ['q' => 'Celebrate every wonderful moment.', 'a' => 'API Author Two'],
            ]),
        ]);

        $route = route('tenant.dashboard.birthday-wishes', ['tenant' => 'indinf']);
        $response = app(DashboardController::class)->birthdayWishes(
            Request::create('/dashboard/birthday-wishes?count=2', 'GET'),
            app(BirthdayWishService::class),
        );

        $this->assertStringEndsWith('/dashboard/birthday-wishes', $route);
        $this->assertEqualsCanonicalizing([
            'A joyful year is waiting for you. - API Author One',
            'Celebrate every wonderful moment. - API Author Two',
        ], $response->getData(true)['wishes']);
        Http::assertSentCount(1);
    }
}
