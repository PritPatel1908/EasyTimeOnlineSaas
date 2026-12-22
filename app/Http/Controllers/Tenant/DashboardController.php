<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Announcement;
use App\Models\Tenant\ApprovalFlow;
use App\Models\Tenant\Area;
use App\Models\Tenant\Attendance;
use App\Models\Tenant\AttendanceLog;
use App\Models\Tenant\BusRoute;
use App\Models\Tenant\CanteenFacility;
use App\Models\Tenant\Category;
use App\Models\Tenant\Company;
use App\Models\Tenant\Department;
use App\Models\Tenant\Designation;
use App\Models\Tenant\GeneralConfiguration;
use App\Models\Tenant\Grade;
use App\Models\Tenant\InOutMuster;
use App\Models\Tenant\LeaveApplication;
use App\Models\Tenant\LeaveType;
use App\Models\Tenant\Location;
use App\Models\Tenant\Machine;
use App\Models\Tenant\Scopes\DataPolicyFilter;
use App\Models\Tenant\Shift;
use App\Models\Tenant\ShiftMuster;
use App\Models\Tenant\StatusMuster;
use App\Models\Tenant\SubCategory;
use App\Models\Tenant\SubDepartment;
use App\Models\Tenant\Team;
use App\Models\Tenant\Unit;
use App\Models\Tenant\User;
use App\Services\Tenant\BirthdayWishService;
use App\Services\Tenant\DashboardRequestSummary;
use App\Services\Tenant\PendingApprovalQuery;
use App\Support\LivePunchPayload;
use App\Support\TenantPermissions;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;

class DashboardController extends Controller
{
    public function livePunch(Request $request): JsonResponse
    {
        $settings = GeneralConfiguration::query()
            ->whereIn('key', [
                'show_live_punch_pop_up',
                'live_punch_show_live',
                'live_punch_show_late',
                'live_punch_show_early',
            ])
            ->pluck('value', 'key');

        if ((string) ($settings['show_live_punch_pop_up'] ?? '0') !== '1') {
            return response()->json([
                'enabled' => false,
                'punch' => null,
            ]);
        }
        $showLivePunch = (string) ($settings['live_punch_show_live'] ?? '1') === '1';
        $showLatePunch = (string) ($settings['live_punch_show_late'] ?? '0') === '1';
        $showEarlyPunch = (string) ($settings['live_punch_show_early'] ?? '0') === '1';

        $validated = $request->validate([
            'after_id' => ['nullable', 'integer', 'min:-1'],
            'stream' => ['nullable', Rule::in(['live', 'processed'])],
        ]);
        $afterId = (int) ($validated['after_id'] ?? -1);
        $stream = $validated['stream'] ?? 'live';
        $streamEnabled = $stream === 'live'
            ? $showLivePunch
            : ($showLatePunch || $showEarlyPunch);

        if (! $streamEnabled) {
            return response()->json([
                'enabled' => false,
                'punch' => null,
            ]);
        }

        if ($afterId === -1) {
            $latestId = $this->livePunchCursor($stream);

            return response()->json([
                'enabled' => true,
                'latest_id' => $latestId,
                'punch' => null,
            ]);
        }

        $log = AttendanceLog::query()
            ->where('id', '>', $afterId)
            ->oldest('id')
            ->first();

        if (! $log) {
            return response()->json([
                'enabled' => true,
                'cursor' => $afterId,
                'punch' => null,
            ]);
        }

        if ($stream === 'processed') {
            $isTerminal = $log->is_ignored
                || $log->has_error
                || $log->is_staged
                || $log->is_locked
                || (int) ($log->status ?? 0) === 0;

            if (! $log->is_calculated && ! $isTerminal) {
                return response()->json([
                    'enabled' => true,
                    'cursor' => $afterId,
                    'punch' => null,
                ]);
            }

            if ($isTerminal) {
                return response()->json([
                    'enabled' => true,
                    'cursor' => (int) $log->getKey(),
                    'punch' => null,
                ]);
            }

            $attendance = null;
            if ($log->datetime && Schema::hasTable('attendances'.$log->datetime->year)) {
                $attendanceQuery = Attendance::year($log->datetime->year);
                $attendance = $attendanceQuery->where(function ($query) use (
                    $log,
                    $showLatePunch,
                    $showEarlyPunch
                ): void {
                    if ($showLatePunch) {
                        $query->where(function ($lateQuery) use ($log): void {
                            $lateQuery->where('in_log_id', $log->getKey())->where('is_late', true);
                        });
                    }

                    if ($showEarlyPunch) {
                        $earlyCondition = function ($earlyQuery) use ($log): void {
                            $earlyQuery->where('out_log_id', $log->getKey())->where('is_early', true);
                        };

                        if ($showLatePunch) {
                            $query->orWhere($earlyCondition);
                        } else {
                            $query->where($earlyCondition);
                        }
                    }
                })->first();
            }

            if ($attendance === null) {
                return response()->json([
                    'enabled' => true,
                    'cursor' => (int) $log->getKey(),
                    'punch' => null,
                ]);
            }
        }

        $log->loadMissing(['user', 'machine']);

        return response()->json([
            'enabled' => true,
            'cursor' => (int) $log->getKey(),
            'punch' => LivePunchPayload::fromLog($log) + ['stream' => $stream],
        ]);
    }

    private function livePunchCursor(string $stream): int
    {
        if ($stream === 'live') {
            return (int) (AttendanceLog::query()->max('id') ?? 0);
        }

        $pendingLogId = AttendanceLog::query()
            ->where('is_calculated', false)
            ->where('is_ignored', false)
            ->where('has_error', false)
            ->where('is_staged', false)
            ->where('is_locked', false)
            ->where('status', '!=', 0)
            ->min('id');

        return $pendingLogId !== null
            ? max(0, (int) $pendingLogId - 1)
            : (int) (AttendanceLog::query()->max('id') ?? 0);
    }

    public function birthdayWishes(Request $request, BirthdayWishService $birthdayWishService): JsonResponse
    {
        $validated = $request->validate([
            'count' => ['required', 'integer', 'min:1', 'max:50'],
        ]);

        return response()->json([
            'wishes' => $birthdayWishService->wishesFor((int) $validated['count']),
        ]);
    }

    public function index(): View
    {
        $tenantId = (string) tenant('id');
        $user = Auth::guard('tenant')->user();
        $userName = $user?->name ?: trim(implode(' ', array_filter([
            $user?->fname,
            $user?->mname,
            $user?->lname,
        ])));
        $currentUserId = $user?->getAuthIdentifier();
        $today = now();
        $tomorrow = $today->copy()->addDay();
        $leaveConflictStartDate = $today->copy()->startOfMonth()->toDateString();
        $leaveConflictEndDate = $today->copy()->endOfMonth()->toDateString();
        $leaveConflictPeriodStart = Carbon::parse($leaveConflictStartDate)->startOfDay();
        $leaveConflictPeriodEnd = Carbon::parse($leaveConflictEndDate)->endOfDay();
        $leaveConflictTimeline = $this->leaveConflictTimeline(
            $leaveConflictPeriodStart,
            $leaveConflictPeriodEnd,
        );
        $overtimePeriodStart = $today->copy()->startOfMonth();
        $overtimePeriodEnd = $today->copy()->endOfMonth();
        $employeeOvertimeChart = $this->employeeOvertimeChartData(
            $overtimePeriodStart,
            $overtimePeriodEnd,
        );
        $leaveDetailsPeriod = request()->validate([
            'leave_details_period' => ['nullable', 'in:today,yesterday,this_week,last_week,this_month,last_month'],
        ])['leave_details_period'] ?? 'today';
        $leaveDetailsSummary = $this->leaveDetailsSummary($user, $today, $leaveDetailsPeriod);
        $employeeStatusPeriod = request()->validate([
            'employee_status_period' => ['nullable', 'in:today,yesterday,this_week,last_week,this_month,last_month'],
        ])['employee_status_period'] ?? 'today';
        $attendanceOverviewPeriod = request()->validate([
            'attendance_overview_period' => ['nullable', 'in:today,yesterday,this_week,last_week,this_month,last_month'],
        ])['attendance_overview_period'] ?? 'today';
        $lateComingTrendPeriod = request()->validate([
            'late_coming_trend_period' => ['nullable', 'in:today,yesterday,this_week,last_week,this_month,last_month'],
        ])['late_coming_trend_period'] ?? 'today';
        $earlyGoingTrendPeriod = request()->validate([
            'early_going_trend_period' => ['nullable', 'in:today,yesterday,this_week,last_week,this_month,last_month'],
        ])['early_going_trend_period'] ?? 'today';
        $activeEmployees = User::query()
            ->where('user_type', 'employee')
            ->whereNull('left_date')
            ->where('is_inactive', false);
        $birthdaysForDate = function ($date) use ($activeEmployees) {
            return (clone $activeEmployees)
                ->whereMonth('dob', $date->month)
                ->whereDay('dob', $date->day)
                ->orderBy('id')
                ->get(['id', 'name', 'fname', 'mname', 'lname', 'profile_pic', 'designation_id'])
                ->map(function (User $employee): array {
                    $name = $employee->name ?: trim(implode(' ', array_filter([
                        $employee->fname,
                        $employee->mname,
                        $employee->lname,
                    ])));

                    return [
                        'id' => $employee->id,
                        'name' => $name !== '' ? $name : 'Employee '.$employee->id,
                        'profile_pic' => $employee->profile_pic,
                        'designation_ids' => $this->idsFrom($employee->designation_id),
                    ];
                });
        };
        $birthdaysToday = $birthdaysForDate($today);
        $birthdaysTomorrow = $birthdaysForDate($tomorrow);
        $birthdayDesignationIds = $birthdaysToday
            ->concat($birthdaysTomorrow)
            ->flatMap(static fn (array $birthday): array => $birthday['designation_ids'])
            ->unique()
            ->values();
        $birthdayDesignationNames = $birthdayDesignationIds->isNotEmpty()
            ? Designation::query()
                ->whereIn('id', $birthdayDesignationIds)
                ->orderBy('name')
                ->pluck('name', 'id')
            : collect();
        $todayBirthdayCount = $birthdaysToday->count();
        $allBirthdays = $birthdaysToday->concat($birthdaysTomorrow);
        $birthdays = $allBirthdays->values()->map(
            static function (array $birthday) use ($birthdayDesignationNames): array {
                $profilePicUrl = $birthday['profile_pic']
                    ? (\Illuminate\Support\Str::startsWith($birthday['profile_pic'], ['http://', 'https://'])
                        ? $birthday['profile_pic']
                        : tenant_asset($birthday['profile_pic']))
                    : null;
                $designation = collect($birthday['designation_ids'])
                    ->map(static fn (int $id): ?string => $birthdayDesignationNames->get($id))
                    ->filter()
                    ->implode(', ');

                return [
                    'id' => $birthday['id'],
                    'name' => $birthday['name'],
                    'profile_pic_url' => $profilePicUrl,
                    'designation' => $designation !== '' ? $designation : 'Employee',
                ];
            },
        );
        $birthdaysToday = $birthdays->take($todayBirthdayCount)->values();
        $birthdaysTomorrow = $birthdays->slice($todayBirthdayCount)->values();
        $dashboardAnnouncementGroups = collect();
        $canViewAnnouncements = TenantPermissions::userCan('Announcement', 'read');
        if ($canViewAnnouncements) {
            $visibleDepartmentIds = Announcement::visibleDepartmentIdsFor($user);
            $announcements = Announcement::query()
                ->visibleTo($user)
                ->where('to_date', '>=', $today)
                ->with([
                    'user',
                    'departments' => function ($query) use ($visibleDepartmentIds): void {
                        if ($visibleDepartmentIds !== null) {
                            $query
                                ->withoutGlobalScopes([DataPolicyFilter::class])
                                ->whereIn('departments.id', $visibleDepartmentIds);
                        }
                    },
                ])
                ->latest('created_at')
                ->latest('id')
                ->limit(8)
                ->get();
            $groupedAnnouncements = [];
            foreach ($announcements as $announcement) {
                $announcementStatus = $announcement->from_date?->isAfter($today)
                    ? 'Upcoming'
                    : ($announcement->to_date?->isBefore($today) ? 'Expired' : 'Active');
                $announcementEntry = [
                    'announcement' => $announcement,
                    'status' => $announcementStatus,
                    'statusClass' => match ($announcementStatus) {
                        'Upcoming' => 'bg-soft-info text-info',
                        'Expired' => 'bg-soft-secondary text-muted',
                        default => 'bg-soft-success text-success',
                    },
                ];

                if ($announcement->departments->isEmpty() && $visibleDepartmentIds === null) {
                    $groupedAnnouncements['All departments'][] = $announcementEntry;
                }

                foreach ($announcement->departments as $department) {
                    $groupedAnnouncements[$department->name][] = $announcementEntry;
                }
            }
            $dashboardAnnouncementGroups = collect($groupedAnnouncements);
        }
        $employees = User::query()
            ->with('areas:id')
            ->where('user_type', 'employee')
            ->whereNull('left_date')
            ->where('is_inactive', false)
            ->get([
                'id',
                'department_id',
                'company_id',
                'location_id',
                'sub_department_id',
                'category_id',
                'sub_category_id',
                'designation_id',
                'grade_id',
                'unit_id',
                'bus_route_id',
                'team_id',
                'canteen_facility_id',
                'name',
                'fname',
                'mname',
                'lname',
                'profile_pic',
            ]);
        $employeeIds = $employees->pluck('id');
        $dashboardUserIds = $employeeIds
            ->concat($currentUserId !== null ? [(int) $currentUserId] : [])
            ->unique()
            ->values();
        $employeeStatusData = $this->employeeStatusSummary($employees, $today, $employeeStatusPeriod);
        $dailyAttendanceByUser = Attendance::year((int) $today->year)
            ->whereDate('date', $today->toDateString())
            ->whereIn('user_id', $dashboardUserIds)
            ->orderBy('id')
            ->get([
                'user_id',
                'in_time',
                'out_time',
                'shift_in_time',
                'shift_out_time',
                'work_time',
                'total_overtime_minutes',
                'is_late',
                'late_minutes',
                'is_early',
                'early_minutes',
                'is_holiday',
                'is_weekoff',
            ])
            ->keyBy('user_id');
        $todayInOutMustersByUser = InOutMuster::year((int) $today->year)
            ->whereDate('date', $today->toDateString())
            ->whereIn('user_id', $dashboardUserIds)
            ->get(['user_id', 'in_time', 'out_time'])
            ->groupBy('user_id');
        $todayShiftMusters = ShiftMuster::query()
            ->whereDate('date', $today->toDateString())
            ->whereIn('user_id', $dashboardUserIds)
            ->get(['user_id', 'shift', 'calculated_shift']);
        $shiftIds = $todayShiftMusters
            ->flatMap(static function (ShiftMuster $muster): array {
                $assignedShiftIds = $muster->calculated_shift !== null
                    ? [$muster->calculated_shift]
                    : (is_array($muster->shift) ? $muster->shift : [$muster->shift]);

                return collect($assignedShiftIds)
                    ->filter(static fn ($shiftId): bool => is_numeric($shiftId))
                    ->map(static fn ($shiftId): int => (int) $shiftId)
                    ->all();
            })
            ->unique()
            ->values();
        $shiftsById = Shift::query()
            ->whereIn('id', $shiftIds)
            ->get(['id', 'in_time', 'out_time'])
            ->keyBy('id');
        $scheduledShiftRangesByUser = $todayShiftMusters
            ->groupBy('user_id')
            ->map(function (Collection $musters) use ($shiftsById, $today): Collection {
                return $musters
                    ->flatMap(static function (ShiftMuster $muster) use ($shiftsById, $today): array {
                        $assignedShiftIds = $muster->calculated_shift !== null
                            ? [$muster->calculated_shift]
                            : (is_array($muster->shift) ? $muster->shift : [$muster->shift]);

                        return collect($assignedShiftIds)
                            ->map(static function ($shiftId) use ($shiftsById, $today): ?array {
                                if (! is_numeric($shiftId)) {
                                    return null;
                                }

                                $shift = $shiftsById->get((int) $shiftId);
                                if ($shift?->in_time === null || $shift->out_time === null) {
                                    return null;
                                }

                                $start = $today->copy()->setTime(
                                    (int) $shift->in_time->format('H'),
                                    (int) $shift->in_time->format('i'),
                                    (int) $shift->in_time->format('s'),
                                );
                                $end = $today->copy()->setTime(
                                    (int) $shift->out_time->format('H'),
                                    (int) $shift->out_time->format('i'),
                                    (int) $shift->out_time->format('s'),
                                );
                                if (! $end->greaterThan($start)) {
                                    $end->addDay();
                                }

                                return ['start' => $start, 'end' => $end];
                            })
                            ->filter()
                            ->all();
                    })
                    ->values();
            });
        $currentUserAttendanceDaySummary = $currentUserId === null
            ? $this->attendanceDaySummary(collect(), collect(), collect(), $today)
            : $this->attendanceDaySummary(
                collect($dailyAttendanceByUser->all())->only([(int) $currentUserId]),
                collect($todayInOutMustersByUser->all())->only([(int) $currentUserId]),
                collect($scheduledShiftRangesByUser->all())->only([(int) $currentUserId]),
                $today,
            );
        $attendanceDaySummary = $currentUserAttendanceDaySummary;
        $currentUserShiftMinutes = 0;
        $currentUserAttendance = $currentUserId === null
            ? null
            : $dailyAttendanceByUser->get((int) $currentUserId);
        $currentUserShiftStart = $currentUserAttendance?->shift_in_time;
        $currentUserShiftEnd = $currentUserAttendance?->shift_out_time;
        if (
            $currentUserShiftStart !== null
            && $currentUserShiftEnd !== null
            && $currentUserShiftEnd->greaterThan($currentUserShiftStart)
        ) {
            $currentUserShiftMinutes = (int) $currentUserShiftStart->diffInMinutes($currentUserShiftEnd);
        } elseif ($currentUserId !== null) {
            $currentUserShiftMinutes = (int) (
                $scheduledShiftRangesByUser
                    ->get((int) $currentUserId, collect())
                    ->max(static fn (array $range): int => (int) $range['start']->diffInMinutes($range['end']))
                ?? 0
            );
        }
        $currentUserAttendanceProgress = $currentUserShiftMinutes > 0
            ? min(
                100,
                round(
                    $currentUserAttendanceDaySummary['total_working_minutes'] / $currentUserShiftMinutes * 100,
                    2,
                ),
            )
            : 0;
        $weekStartDate = $today->copy()->startOfWeek()->toDateString();
        $monthStartDate = $today->copy()->startOfMonth()->toDateString();
        $todayDate = $today->toDateString();
        $hoursSummaryStartDate = min($weekStartDate, $monthStartDate);
        $hoursSummary = Attendance::year((int) $today->year)
            ->where('user_id', (int) ($currentUserId ?? 0))
            ->whereBetween('date', [$hoursSummaryStartDate, $todayDate])
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN date = ? THEN work_time ELSE 0 END), 0) as today_minutes,
                COALESCE(SUM(CASE WHEN date BETWEEN ? AND ? THEN work_time ELSE 0 END), 0) as week_minutes,
                COALESCE(SUM(CASE WHEN date BETWEEN ? AND ? THEN work_time ELSE 0 END), 0) as month_minutes,
                COALESCE(SUM(CASE WHEN date BETWEEN ? AND ? THEN total_overtime_minutes ELSE 0 END), 0) as overtime_minutes',
                [
                    $todayDate,
                    $weekStartDate,
                    $todayDate,
                    $monthStartDate,
                    $todayDate,
                    $monthStartDate,
                    $todayDate,
                ],
            )
            ->first();
        $formatHours = static fn (int $minutes): string => intdiv($minutes, 60).'h '
            .str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT).'m';
        $attendanceHoursSummary = [
            'today' => $formatHours((int) ($hoursSummary->today_minutes ?? 0)),
            'week' => $formatHours((int) ($hoursSummary->week_minutes ?? 0)),
            'month' => $formatHours((int) ($hoursSummary->month_minutes ?? 0)),
            'overtime' => $formatHours((int) ($hoursSummary->overtime_minutes ?? 0)),
        ];
        $designationIds = $employees
            ->flatMap(fn (User $employee): array => $this->idsFrom($employee->designation_id))
            ->unique()
            ->values();
        $designationNames = Designation::query()
            ->whereIn('id', $designationIds)
            ->pluck('name', 'id');
        $clockInOutEmployees = $employees
            ->filter(static function (User $employee) use ($dailyAttendanceByUser): bool {
                $attendance = $dailyAttendanceByUser->get($employee->id);

                return $attendance !== null && ($attendance->in_time !== null || $attendance->out_time !== null);
            })
            ->sortByDesc(static function (User $employee) use ($dailyAttendanceByUser): int {
                $attendance = $dailyAttendanceByUser->get($employee->id);

                return max(
                    $attendance->in_time?->getTimestamp() ?? 0,
                    $attendance->out_time?->getTimestamp() ?? 0,
                );
            })
            ->map(function (User $employee) use ($dailyAttendanceByUser, $designationNames): array {
                $attendance = $dailyAttendanceByUser->get($employee->id);
                $name = $employee->name ?: trim(implode(' ', array_filter([
                    $employee->fname,
                    $employee->mname,
                    $employee->lname,
                ])));
                $designation = collect($this->idsFrom($employee->designation_id))
                    ->map(static fn (int $id): ?string => $designationNames->get($id))
                    ->filter()
                    ->implode(', ');
                $profilePicUrl = $employee->profile_pic
                    ? (\Illuminate\Support\Str::startsWith($employee->profile_pic, ['http://', 'https://'])
                        ? $employee->profile_pic
                        : tenant_asset($employee->profile_pic))
                    : null;

                return [
                    'id' => $employee->id,
                    'name' => $name !== '' ? $name : 'Employee '.$employee->id,
                    'designation' => $designation !== '' ? $designation : 'Employee',
                    'profile_pic_url' => $profilePicUrl,
                    'in_time' => $attendance->in_time?->format('g:i A'),
                    'out_time' => $attendance->out_time?->format('g:i A'),
                    'work_time' => (int) ($attendance->work_time ?? 0),
                    'is_late' => (bool) $attendance->is_late,
                    'late_minutes' => (int) ($attendance->late_minutes ?? 0),
                    'is_early' => (bool) $attendance->is_early,
                    'early_minutes' => (int) ($attendance->early_minutes ?? 0),
                ];
            })
            ->values();
        $clockInOutStatusRecords = $clockInOutEmployees
            ->flatMap(static function (array $employee): array {
                $statusRecords = [];

                foreach (['late', 'early'] as $status) {
                    if ($employee['is_'.$status]) {
                        $statusRecords[] = $employee + [
                            'status' => ucfirst($status),
                            'status_minutes' => $employee[$status.'_minutes'],
                        ];
                    }
                }

                return $statusRecords;
            })
            ->values();
        $dailyStatusByUser = StatusMuster::query()
            ->with('status_master:id,code')
            ->whereDate('date', $today->toDateString())
            ->whereIn('user_id', $employeeIds)
            ->get()
            ->groupBy('user_id')
            ->map(static fn ($statuses) => $statuses->sortByDesc('updated_at')->first());
        $attendanceStates = [];
        $nonWorkingStatusCodes = ['WO', 'WOP', 'WHP', 'HL', 'HLP', 'PH', 'PHL'];

        foreach ($employeeIds as $employeeId) {
            $attendance = $dailyAttendanceByUser->get($employeeId);
            $statusCode = $dailyStatusByUser->get($employeeId)?->status_master?->code;

            if ($attendance?->in_time && $attendance?->out_time) {
                $attendanceStates[$employeeId] = 'present';

                continue;
            }

            if (
                in_array($statusCode, $nonWorkingStatusCodes, true)
                || $attendance?->is_holiday
                || $attendance?->is_weekoff
            ) {
                continue;
            }

            if (in_array($statusCode, ['AA', 'AP'], true)) {
                $attendanceStates[$employeeId] = 'absent';
            }
        }
        $employeeGroupingDefinitions = $this->employeeGroupingDefinitions();
        $employeeGroupings = [];
        foreach ($employeeGroupingDefinitions as $key => $definition) {
            $masters = $definition['model']::query()->orderBy('id')->get(['id', 'name']);
            $counts = array_fill_keys($masters->pluck('id')->map(static fn ($id): int => (int) $id)->all(), 0);
            $presentCounts = $counts;
            $absentCounts = $counts;
            $employeeIdsWithMaster = [];
            $presentEmployeeIdsWithMaster = [];
            $absentEmployeeIdsWithMaster = [];

            foreach ($employees as $employee) {
                $employeeMasterIds = isset($definition['relation'])
                    ? $employee->{$definition['relation']}->pluck('id')->all()
                    : $this->idsFrom($employee->{$definition['field']});

                foreach ($employeeMasterIds as $id) {
                    if (array_key_exists($id, $counts)) {
                        $counts[$id]++;
                        $employeeIdsWithMaster[$employee->id] = true;

                        if (($attendanceStates[$employee->id] ?? null) === 'present') {
                            $presentCounts[$id]++;
                            $presentEmployeeIdsWithMaster[$employee->id] = true;
                        } elseif (($attendanceStates[$employee->id] ?? null) === 'absent') {
                            $absentCounts[$id]++;
                            $absentEmployeeIdsWithMaster[$employee->id] = true;
                        }
                    }
                }
            }

            $employeeGroupings[$key] = [
                'label' => $definition['label'],
                'categoryIds' => $masters->modelKeys(),
                'categories' => $masters->pluck('name')->all(),
                'data' => array_values($counts),
                'summaryCount' => count($employeeIdsWithMaster),
                'present' => array_values($presentCounts),
                'absent' => array_values($absentCounts),
                'summaryPresentCount' => count($presentEmployeeIdsWithMaster),
                'summaryAbsentCount' => count($absentEmployeeIdsWithMaster),
            ];
        }
        $canApprovePendingRequests = TenantPermissions::userCan('PendingRequest', 'read')
            && TenantPermissions::userCan('PendingRequest', 'approve');
        $requestCategories = [
            'pending' => [
                'label' => 'Pending',
                'permission' => 'PendingRequest',
                'route' => 'tenant.requests.pending.index',
                'color' => 'warning',
            ],
            'approved' => [
                'label' => 'Approved',
                'permission' => 'ApprovedRequest',
                'route' => 'tenant.requests.approved.index',
                'color' => 'success',
            ],
            'upcoming' => [
                'label' => 'Upcoming',
                'permission' => 'UpcomingRequest',
                'route' => 'tenant.requests.upcoming.index',
                'color' => 'info',
            ],
            'rejected' => [
                'label' => 'Rejected',
                'permission' => 'RejectedRequest',
                'route' => 'tenant.requests.rejected.index',
                'color' => 'danger',
            ],
            'cancelled' => [
                'label' => 'Cancelled',
                'permission' => 'CancelledRequest',
                'route' => 'tenant.requests.cancelled.index',
                'color' => 'secondary',
            ],
        ];
        $visibleRequestCategories = array_filter(
            $requestCategories,
            static fn (array $category): bool => TenantPermissions::userCan($category['permission'], 'read'),
        );
        $requestDashboardSummary = app(DashboardRequestSummary::class)->forUser(
            (int) Auth::guard('tenant')->id(),
            array_keys($visibleRequestCategories),
        );
        $requestDashboardSummary['categories'] = array_map(
            static fn (string $status, array $category): array => [
                ...$category,
                'count' => $requestDashboardSummary['counts'][$status] ?? 0,
            ],
            array_keys($visibleRequestCategories),
            array_values($visibleRequestCategories),
        );
        $applicationModules = array_values(array_filter([
            [
                'label' => 'Leave Application',
                'permission' => 'LeaveApplication',
                'path' => 'time-management/leave-applications/create',
            ],
            [
                'label' => 'COFF Application',
                'permission' => 'CoffApplication',
                'path' => 'time-management/coff-applications/create',
            ],
            [
                'label' => 'Manual Attendance Application',
                'permission' => 'ManualAttendanceApplication',
                'path' => 'time-management/manual-attendance-applications/create',
            ],
            [
                'label' => 'Manual Punch Application',
                'permission' => 'ManualPunchApplication',
                'path' => 'time-management/manual-punch-applications/create',
            ],
            [
                'label' => 'Overtime Application',
                'permission' => 'OvertimeApplication',
                'path' => 'time-management/overtime-applications/create',
            ],
            [
                'label' => 'Short Leave Application',
                'permission' => 'ShortLeaveApplication',
                'path' => 'time-management/short-leave-applications/create',
            ],
            [
                'label' => 'Shift Change Application',
                'permission' => 'ShiftChangeApplication',
                'path' => 'time-management/shift-change-applications/create',
            ],
            [
                'label' => 'Week Off Change Application',
                'permission' => 'WeekOffChangeApplication',
                'path' => 'time-management/week-off-change-applications/create',
            ],
            [
                'label' => 'Week Off Swap Application',
                'permission' => 'WeekOffSwapApplication',
                'path' => 'time-management/week-off-swap-applications/create',
            ],
        ], static fn (array $module): bool => TenantPermissions::userCan($module['permission'], 'create')));
        $structureSections = [];
        foreach ([
            'Company Structure' => [
                ['label' => 'Companies', 'permission' => 'Company', 'path' => 'company-structure/companies', 'icon' => 'ti-building', 'count' => static fn (): int => Company::query()->count()],
                ['label' => 'Locations', 'permission' => 'Location', 'path' => 'company-structure/locations', 'icon' => 'ti-map-pin', 'count' => static fn (): int => Location::query()->count()],
                ['label' => 'Departments', 'permission' => 'Department', 'path' => 'company-structure/departments', 'icon' => 'ti-sitemap', 'count' => static fn (): int => Department::query()->count()],
                ['label' => 'Sub Departments', 'permission' => 'SubDepartment', 'path' => 'company-structure/sub-departments', 'icon' => 'ti-hierarchy-2', 'count' => static fn (): int => SubDepartment::query()->count()],
                ['label' => 'Unit (Mill)', 'permission' => 'Unit', 'path' => 'company-structure/units', 'icon' => 'ti-building-factory', 'count' => static fn (): int => Unit::query()->count()],
                ['label' => 'Teams', 'permission' => 'Team', 'path' => 'company-structure/teams', 'icon' => 'ti-users-group', 'count' => static fn (): int => Team::query()->count()],
                ['label' => 'Canteen Facilities', 'permission' => 'CanteenFacility', 'path' => 'company-structure/canteen-facilities', 'icon' => 'ti-tools-kitchen-2', 'count' => static fn (): int => CanteenFacility::query()->count()],
                ['label' => 'Areas', 'permission' => 'Area', 'path' => 'company-structure/areas', 'icon' => 'ti-map-2', 'count' => static fn (): int => Area::query()->count()],
                ['label' => 'Machines', 'permission' => 'Machine', 'path' => 'company-structure/machines', 'icon' => 'ti-settings', 'count' => static fn (): int => Machine::query()->count()],
            ],
            'Employee Structure' => [
                ['label' => 'Categories', 'permission' => 'Category', 'path' => 'employee-structure/categories', 'icon' => 'ti-category', 'count' => static fn (): int => Category::query()->count()],
                ['label' => 'Designations', 'permission' => 'Designation', 'path' => 'employee-structure/designations', 'icon' => 'ti-id-badge', 'count' => static fn (): int => Designation::query()->count()],
                ['label' => 'Employees', 'permission' => 'User', 'path' => 'employee-structure/employees', 'icon' => 'ti-users', 'count' => static fn (): int => User::query()->where('user_type', 'employee')->count()],
                ['label' => 'Approval Flows', 'permission' => 'ApprovalFlow', 'path' => 'employee-structure/approval-flows', 'icon' => 'ti-git-branch', 'count' => static fn (): int => ApprovalFlow::query()->count()],
            ],
        ] as $sectionTitle => $modules) {
            $cards = [];
            foreach ($modules as $module) {
                if (! TenantPermissions::userCan($module['permission'], 'read')) {
                    continue;
                }

                $cards[] = [
                    'label' => $module['label'],
                    'path' => $module['path'],
                    'icon' => $module['icon'],
                    'count' => $module['count'](),
                ];
            }

            if ($cards !== []) {
                $structureSections[] = [
                    'title' => $sectionTitle,
                    'cards' => $cards,
                ];
            }
        }
        $canViewMachineStatus = TenantPermissions::userCan('Machine', 'read');
        $machineStatusByArea = collect();
        if ($canViewMachineStatus) {
            $machineStatusByArea = Machine::query()
                ->with('area:id,name')
                ->orderBy('name')
                ->get(['id', 'name', 'area_id', 'network_status'])
                ->groupBy(static fn (Machine $machine): string => $machine->area?->name ?: 'Unassigned area')
                ->sortKeys(SORT_NATURAL | SORT_FLAG_CASE)
                ->map(static function (Collection $machines, string $areaName): array {
                    $machineRows = $machines->map(static function (Machine $machine): array {
                        $status = trim((string) $machine->network_status) ?: 'unknown';

                        return [
                            'name' => $machine->name,
                            'status' => ucfirst($status),
                            'status_key' => strtolower($status),
                        ];
                    })->values();

                    return [
                        'area' => $areaName,
                        'machines' => $machineRows,
                        'total' => $machineRows->count(),
                        'online' => $machineRows->where('status_key', 'online')->count(),
                        'offline' => $machineRows->where('status_key', 'offline')->count(),
                    ];
                })
                ->values();
        }
        $userCount = User::query()->count();
        $attendanceCount = Attendance::year((int) now()->year)
            ->whereDate('date', today())
            ->whereNotNull('in_time')
            ->whereNotNull('out_time')
            ->whereIn('user_id', User::query()->select('id'))
            ->distinct()
            ->count('user_id');
        $profileDepartmentIds = $user ? $this->idsFrom($user->department_id) : [];
        $profileDesignationIds = $user ? $this->idsFrom($user->designation_id) : [];
        $profileDepartment = $profileDepartmentIds !== []
            ? Department::query()->whereIn('id', $profileDepartmentIds)->orderBy('name')->pluck('name')->implode(', ')
            : null;
        $profileDesignation = $profileDesignationIds !== []
            ? Designation::query()->whereIn('id', $profileDesignationIds)->orderBy('name')->pluck('name')->implode(', ')
            : null;
        $profilePicUrl = $user?->profile_pic
            ? (\Illuminate\Support\Str::startsWith($user->profile_pic, ['http://', 'https://'])
                ? $user->profile_pic
                : tenant_asset($user->profile_pic))
            : null;
        $employeeProfile = [
            'name' => $userName !== '' ? $userName : 'User',
            'profile_pic_url' => $profilePicUrl,
            'designation' => $profileDesignation ?: 'Not provided',
            'department' => $profileDepartment ?: 'Not provided',
            'code' => $user?->code ?: 'Not provided',
            'phone' => $user?->number ?: 'Not provided',
            'email' => $user?->email ?: 'Not provided',
            'joined_on' => $user?->join_date?->format('d M Y') ?? 'Not provided',
        ];

        $livePunchSettings = GeneralConfiguration::query()
            ->whereIn('key', [
                'show_live_punch_pop_up',
                'live_punch_show_live',
                'live_punch_show_late',
                'live_punch_show_early',
            ])
            ->pluck('value', 'key');
        $livePunchEnabled = (string) ($livePunchSettings['show_live_punch_pop_up'] ?? '0') === '1';
        $livePunchShowLive = (string) ($livePunchSettings['live_punch_show_live'] ?? '1') === '1';
        $livePunchShowLate = (string) ($livePunchSettings['live_punch_show_late'] ?? '0') === '1';
        $livePunchShowEarly = (string) ($livePunchSettings['live_punch_show_early'] ?? '0') === '1';
        $livePunchCursor = $livePunchEnabled && $livePunchShowLive ? $this->livePunchCursor('live') : 0;
        $processedPunchCursor = $livePunchEnabled && ($livePunchShowLate || $livePunchShowEarly)
            ? $this->livePunchCursor('processed')
            : 0;

        return view('index', array_merge([
            'tenantId' => $tenantId,
            'domain' => request()->getHost(),
            'livePunchEnabled' => $livePunchEnabled,
            'livePunchShowLive' => $livePunchShowLive,
            'livePunchShowLate' => $livePunchShowLate,
            'livePunchShowEarly' => $livePunchShowEarly,
            'livePunchCursor' => $livePunchCursor,
            'processedPunchCursor' => $processedPunchCursor,
            'currentUserId' => $user?->getAuthIdentifier() ?? 'anonymous',
            'currentUserName' => $userName !== '' ? $userName : 'User',
            'currentUserProfilePic' => $user?->profile_pic,
            'currentUserDob' => $user?->dob,
            'currentUserJoinDate' => $user?->join_date,
            'employeeProfile' => $employeeProfile,
            'leaveConflictStartDate' => $leaveConflictStartDate,
            'leaveConflictEndDate' => $leaveConflictEndDate,
            'leaveConflictTimeline' => $leaveConflictTimeline,
            'employeeOvertimeChart' => $employeeOvertimeChart,
            'leaveDetailsPeriod' => $leaveDetailsPeriod,
            'totalLeaves' => $leaveDetailsSummary['totalLeaves'],
            'pendingLeaveRequests' => $leaveDetailsSummary['pendingLeaveRequests'],
            'birthdaysToday' => $birthdaysToday,
            'birthdaysTomorrow' => $birthdaysTomorrow,
            'canViewAnnouncements' => $canViewAnnouncements,
            'dashboardAnnouncementGroups' => $dashboardAnnouncementGroups,
            'employeeGroupings' => $employeeGroupings,
            'canApprovePendingRequests' => $canApprovePendingRequests,
            'pendingApprovalCount' => $canApprovePendingRequests
                ? PendingApprovalQuery::forUser((int) Auth::guard('tenant')->id())->count()
                : null,
            'requestDashboardSummary' => $requestDashboardSummary,
            'applicationModules' => $applicationModules,
            'structureSections' => $structureSections,
            'canViewMachineStatus' => $canViewMachineStatus,
            'machineStatusByArea' => $machineStatusByArea,
            'userCount' => $userCount,
            'attendanceCount' => $attendanceCount,
            'recentUsers' => User::query()->latest('id')->limit(5)->get(),
            'clockInOutEmployees' => $clockInOutEmployees,
            'clockInOutStatusRecords' => $clockInOutStatusRecords,
            'attendanceHoursSummary' => $attendanceHoursSummary,
            'attendanceDaySummary' => $attendanceDaySummary,
            'currentUserAttendanceDaySummary' => $currentUserAttendanceDaySummary,
            'currentUserAttendanceProgress' => $currentUserAttendanceProgress,
            'lateComingTrend' => $this->lateComingTrendSummary($today, $lateComingTrendPeriod),
            'earlyGoingTrend' => $this->earlyGoingTrendSummary($today, $earlyGoingTrendPeriod),
        ], $employeeStatusData, $this->attendanceOverviewSummary(
            (int) ($user?->getAuthIdentifier() ?? 0),
            $today,
            $attendanceOverviewPeriod,
        )));
    }

    public function employeeStatus(Request $request): JsonResponse
    {
        $groupingDefinitions = $this->employeeGroupingDefinitions();
        $validated = $request->validate([
            'employee_status_period' => ['required', 'in:today,yesterday,this_week,last_week,this_month,last_month'],
            'employee_status_grouping' => ['nullable', Rule::in(array_keys($groupingDefinitions))],
            'employee_status_master_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $period = $validated['employee_status_period'];
        $grouping = $validated['employee_status_grouping'] ?? 'department';
        $masterId = isset($validated['employee_status_master_id'])
            ? (int) $validated['employee_status_master_id']
            : null;
        $employees = User::query()
            ->with('areas:id')
            ->where('user_type', 'employee')
            ->whereNull('left_date')
            ->where('is_inactive', false)
            ->get(array_values(array_unique(array_merge([
                'id',
                'name',
                'fname',
                'mname',
                'lname',
                'designation_id',
                'profile_pic',
            ], $this->employeeGroupingFields()))));
        $employees = $this->filterEmployeesByGrouping($employees, $grouping, $masterId);

        return response()->json(array_merge(
            $this->employeeStatusSummary($employees, now(), $period),
            [
                'employeeStatusGrouping' => $grouping,
                'employeeStatusMasterId' => $masterId,
            ],
        ));
    }

    public function employeeStatusEmployees(Request $request): JsonResponse
    {
        $groupingDefinitions = $this->employeeGroupingDefinitions();
        $validated = $request->validate([
            'employee_status_period' => ['required', 'in:today,yesterday,this_week,last_week,this_month,last_month'],
            'status' => ['required', 'in:present,partial_absent,complete_absent,leave'],
            'employee_status_grouping' => ['nullable', Rule::in(array_keys($groupingDefinitions))],
            'employee_status_master_id' => ['nullable', 'integer', 'min:1'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'in:10,25,50,100'],
            'search' => ['nullable', 'string', 'max:255'],
        ]);
        $period = $validated['employee_status_period'];
        $status = $validated['status'];
        $grouping = $validated['employee_status_grouping'] ?? 'department';
        $masterId = isset($validated['employee_status_master_id'])
            ? (int) $validated['employee_status_master_id']
            : null;
        $page = (int) ($validated['page'] ?? 1);
        $perPage = (int) ($validated['per_page'] ?? 10);
        $search = trim($validated['search'] ?? '');
        $employees = User::query()
            ->with('areas:id')
            ->where('user_type', 'employee')
            ->whereNull('left_date')
            ->where('is_inactive', false)
            ->get(array_values(array_unique(array_merge(
                ['id', 'name', 'fname', 'mname', 'lname', 'designation_id'],
                $this->employeeGroupingFields(),
            ))));
        $employees = $this->filterEmployeesByGrouping($employees, $grouping, $masterId);
        [$startDate, $endDate] = $this->periodDateRange(now(), $period);
        $employeeIds = $employees->pluck('id');
        $leaveStatusCodes = $this->leaveStatusCodes();
        $matchingEmployees = [];

        for ($attendanceYear = (int) $startDate->year; $attendanceYear <= (int) $endDate->year; $attendanceYear++) {
            $yearStartDate = $attendanceYear === (int) $startDate->year
                ? $startDate->toDateString()
                : $attendanceYear.'-01-01';
            $yearEndDate = $attendanceYear === (int) $endDate->year
                ? $endDate->toDateString()
                : $attendanceYear.'-12-31';

            $attendanceRows = Attendance::year($attendanceYear)
                ->whereBetween('date', [$yearStartDate, $yearEndDate])
                ->whereIn('user_id', $employeeIds)
                ->with('status_master:id,code')
                ->get([
                    'user_id',
                    'date',
                    'status_master_id',
                    'in_time',
                    'out_time',
                    'is_half_day',
                    'is_absent',
                ]);

            foreach ($attendanceRows as $attendance) {
                $statusCode = strtoupper((string) ($attendance->status_master?->code ?? ''));
                $matchesStatus = match ($status) {
                    'present' => (
                        str_starts_with($statusCode, 'P')
                        || str_ends_with($statusCode, 'P')
                    ) && ! $attendance->is_half_day && ! $attendance->is_absent,
                    'partial_absent' => (
                        str_starts_with($statusCode, 'A')
                        || str_ends_with($statusCode, 'A')
                    ) && $attendance->in_time !== null,
                    'complete_absent' => $statusCode === 'AA'
                        && $attendance->in_time === null
                        && $attendance->out_time === null,
                    'leave' => in_array($statusCode, $leaveStatusCodes, true),
                };

                if (! $matchesStatus) {
                    continue;
                }

                $employeeId = (int) $attendance->user_id;
                $matchingEmployees[$employeeId] ??= ['dates' => []];
                $matchingEmployees[$employeeId]['dates'][$attendance->date->toDateString()] = true;
            }
        }

        $designationIds = $employees
            ->flatMap(fn (User $employee): array => $this->idsFrom($employee->designation_id))
            ->unique()
            ->values();
        $designationNames = Designation::query()
            ->whereIn('id', $designationIds)
            ->pluck('name', 'id');
        $employeeDetails = collect($matchingEmployees)
            ->map(function (array $attendanceDetails, int $employeeId) use ($employees, $designationNames): array {
                $employee = $employees->firstWhere('id', $employeeId);
                $name = $employee->name ?: trim(implode(' ', array_filter([
                    $employee->fname,
                    $employee->mname,
                    $employee->lname,
                ])));
                $designation = collect($this->idsFrom($employee->designation_id))
                    ->map(static fn (int $id): ?string => $designationNames->get($id))
                    ->filter()
                    ->implode(', ');
                $dates = array_keys($attendanceDetails['dates']);
                sort($dates);

                return [
                    'id' => $employeeId,
                    'name' => $name !== '' ? $name : 'Employee '.$employeeId,
                    'designation' => $designation !== '' ? $designation : 'Employee',
                    'dates' => $dates,
                ];
            })
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
        if ($search !== '') {
            $employeeDetails = $employeeDetails
                ->filter(static function (array $employee) use ($search): bool {
                    $searchableText = implode(' ', [
                        $employee['name'],
                        $employee['designation'],
                        implode(' ', $employee['dates']),
                    ]);

                    return stripos($searchableText, $search) !== false;
                })
                ->values();
        }
        $total = $employeeDetails->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min($page, $lastPage);

        return response()->json([
            'employeeStatusPeriod' => $period,
            'employeeStatusGrouping' => $grouping,
            'employeeStatusMasterId' => $masterId,
            'status' => $status,
            'search' => $search,
            'employees' => $employeeDetails->forPage($page, $perPage)->values(),
            'pagination' => [
                'current_page' => $page,
                'last_page' => $lastPage,
                'per_page' => $perPage,
                'total' => $total,
            ],
        ]);
    }

    public function attendanceOverview(Request $request): JsonResponse
    {
        $period = $request->validate([
            'attendance_overview_period' => ['required', 'in:today,yesterday,this_week,last_week,this_month,last_month'],
        ])['attendance_overview_period'];

        return response()->json($this->attendanceOverviewSummary(
            (int) Auth::guard('tenant')->id(),
            now(),
            $period,
        ));
    }

    public function lateComingTrend(Request $request): JsonResponse
    {
        $period = $request->validate([
            'late_coming_trend_period' => ['required', 'in:today,yesterday,this_week,last_week,this_month,last_month'],
        ])['late_coming_trend_period'];

        return response()->json([
            'lateComingTrendPeriod' => $period,
            ...$this->lateComingTrendSummary(now(), $period),
        ]);
    }

    public function earlyGoingTrend(Request $request): JsonResponse
    {
        $period = $request->validate([
            'early_going_trend_period' => ['required', 'in:today,yesterday,this_week,last_week,this_month,last_month'],
        ])['early_going_trend_period'];

        return response()->json([
            'earlyGoingTrendPeriod' => $period,
            ...$this->earlyGoingTrendSummary(now(), $period),
        ]);
    }

    public function leaveConflicts(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'leave_conflict_start' => ['required', 'date_format:Y-m-d'],
            'leave_conflict_end' => ['required', 'date_format:Y-m-d', 'after_or_equal:leave_conflict_start'],
        ]);
        $periodStart = Carbon::parse($validated['leave_conflict_start'])->startOfDay();
        $periodEnd = Carbon::parse($validated['leave_conflict_end'])->endOfDay();

        return response()->json([
            'leaveConflictStartDate' => $periodStart->toDateString(),
            'leaveConflictEndDate' => $periodEnd->toDateString(),
            'leaveConflictTimeline' => $this->leaveConflictTimeline($periodStart, $periodEnd),
        ]);
    }

    public function leaveDetails(Request $request): JsonResponse
    {
        $period = $request->validate([
            'leave_details_period' => ['required', 'in:today,yesterday,this_week,last_week,this_month,last_month'],
        ])['leave_details_period'];

        return response()->json([
            'leaveDetailsPeriod' => $period,
            ...$this->leaveDetailsSummary(
                Auth::guard('tenant')->user(),
                now(),
                $period,
            ),
        ]);
    }

    public function overtimeChart(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'overtime_start' => ['required', 'date_format:Y-m-d'],
            'overtime_end' => ['required', 'date_format:Y-m-d', 'after_or_equal:overtime_start'],
        ]);

        return response()->json($this->employeeOvertimeChartData(
            Carbon::parse($validated['overtime_start'])->startOfDay(),
            Carbon::parse($validated['overtime_end'])->endOfDay(),
        ));
    }

    public function overtimeDetails(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'overtime_start' => ['required', 'date_format:Y-m-d'],
            'overtime_end' => ['required', 'date_format:Y-m-d', 'after_or_equal:overtime_start'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'in:10,25,50,100'],
        ]);
        $userId = (int) $validated['user_id'];
        $perPage = (int) ($validated['per_page'] ?? 10);
        $page = (int) ($validated['page'] ?? 1);
        $employee = User::query()
            ->where('user_type', 'employee')
            ->findOrFail($userId);
        $periodStart = Carbon::parse($validated['overtime_start'])->startOfDay();
        $periodEnd = Carbon::parse($validated['overtime_end'])->endOfDay();
        $allRecords = $this->attendanceOvertimeRecords($periodStart, $periodEnd, $userId)
            ->sortBy(static fn (Attendance $attendance): string => $attendance->date?->toDateString() ?? '')
            ->values();
        $total = $allRecords->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min($page, $lastPage);
        $records = $allRecords
            ->forPage($page, $perPage)
            ->map(static fn (Attendance $attendance): array => [
                'date' => $attendance->date?->toDateString(),
                'shift' => $attendance->shift_code,
                'shift_in' => $attendance->shift_in_time?->format('H:i'),
                'shift_out' => $attendance->shift_out_time?->format('H:i'),
                'in_time' => $attendance->in_time?->format('H:i'),
                'out_time' => $attendance->out_time?->format('H:i'),
                'work_minutes' => (int) ($attendance->work_time ?? 0),
                'row_overtime_minutes' => (int) ($attendance->row_overtime_minutes ?? 0),
                'total_overtime_minutes' => (int) $attendance->total_overtime_minutes,
                'approved_overtime_minutes' => (int) ($attendance->approved_overtime_minutes ?? 0),
                'status' => $attendance->status_master?->code,
                'remarks' => $attendance->remarks,
            ])
            ->values();
        $employeeName = $employee->name ?: trim(implode(' ', array_filter([
            $employee->fname,
            $employee->mname,
            $employee->lname,
        ])));

        return response()->json([
            'employee' => $employeeName !== '' ? $employeeName : 'Employee '.$employee->id,
            'period' => $this->overtimePeriodLabel($periodStart, $periodEnd),
            'start_date' => $periodStart->toDateString(),
            'end_date' => $periodEnd->toDateString(),
            'records' => $records,
            'pagination' => [
                'current_page' => $page,
                'last_page' => $lastPage,
                'per_page' => $perPage,
                'total' => $total,
            ],
        ]);
    }

    /**
     * @param Collection<int, Attendance> $attendanceRecords
     * @param Collection<int, Collection<int, InOutMuster>> $inOutMustersByUser
     * @param Collection<int, Collection<int, array{start: Carbon, end: Carbon}>> $scheduledShiftRangesByUser
     * @return array{
     *     total_working: string,
     *     total_working_minutes: int,
     *     productive: string,
     *     break: string,
     *     overtime: string,
     *     has_schedule: bool,
     *     ticks: array<int, string>,
     *     segments: array<int, array{left: float, width: float, type: string, start: string, end: string}>
     * }
     */
    private function attendanceDaySummary(
        Collection $attendanceRecords,
        Collection $inOutMustersByUser,
        Collection $scheduledShiftRangesByUser,
        Carbon $now,
    ): array {
        $totalWorkingMinutes = 0;
        $productiveMinutes = 0;
        $breakMinutes = 0;
        $overtimeMinutes = 0;
        $timelineIntervals = [];
        $rangeStart = null;
        $rangeEnd = null;

        foreach ($attendanceRecords as $attendance) {
            $shiftStart = $attendance->shift_in_time?->copy();
            $shiftEnd = $attendance->shift_out_time?->copy();
            $attendanceStart = $attendance->in_time?->copy();
            $attendanceEnd = $attendance->out_time?->copy()
                ?? ($attendanceStart !== null ? $now->copy() : null);

            foreach ([$shiftStart, $attendanceStart] as $start) {
                if ($start !== null && ($rangeStart === null || $start->lessThan($rangeStart))) {
                    $rangeStart = $start->copy();
                }
            }

            foreach ([$shiftEnd, $attendanceEnd] as $end) {
                if ($end !== null && ($rangeEnd === null || $end->greaterThan($rangeEnd))) {
                    $rangeEnd = $end->copy();
                }
            }

            if (
                $attendanceStart === null
                || $attendanceEnd === null
                || ! $attendanceEnd->greaterThan($attendanceStart)
            ) {
                continue;
            }

            $totalSpanMinutes = (int) $attendanceStart->diffInMinutes($attendanceEnd);
            $totalWorkingMinutes += $totalSpanMinutes;
            $workIntervals = [];

            foreach ($inOutMustersByUser->get((int) $attendance->user_id, collect()) as $muster) {
                if ($muster->in_time === null) {
                    continue;
                }

                $start = $muster->in_time->copy()->greaterThan($attendanceStart)
                    ? $muster->in_time->copy()
                    : $attendanceStart->copy();
                $musterEnd = $muster->out_time?->copy() ?? $now->copy();
                $end = $musterEnd->lessThan($attendanceEnd)
                    ? $musterEnd
                    : $attendanceEnd->copy();

                if ($end->greaterThan($start)) {
                    $workIntervals[] = ['start' => $start, 'end' => $end];
                }
            }

            if ($workIntervals === [] && (int) $attendance->work_time > 0) {
                $fallbackEnd = $attendanceStart->copy()->addMinutes(
                    min((int) $attendance->work_time, $totalSpanMinutes),
                );
                $workIntervals[] = ['start' => $attendanceStart->copy(), 'end' => $fallbackEnd];
            }

            usort(
                $workIntervals,
                static fn (array $left, array $right): int => $left['start'] <=> $right['start'],
            );
            $mergedWorkIntervals = [];
            foreach ($workIntervals as $interval) {
                $lastIndex = count($mergedWorkIntervals) - 1;
                if (
                    $lastIndex < 0
                    || $interval['start']->greaterThan($mergedWorkIntervals[$lastIndex]['end'])
                ) {
                    $mergedWorkIntervals[] = $interval;

                    continue;
                }

                if ($interval['end']->greaterThan($mergedWorkIntervals[$lastIndex]['end'])) {
                    $mergedWorkIntervals[$lastIndex]['end'] = $interval['end'];
                }
            }

            $actualWorkMinutes = 0;
            foreach ($mergedWorkIntervals as $interval) {
                $actualWorkMinutes += (int) $interval['start']->diffInMinutes($interval['end']);
                $this->appendAttendanceTimelineWork(
                    $timelineIntervals,
                    $interval['start'],
                    $interval['end'],
                    $shiftStart,
                    $shiftEnd,
                );
            }

            $recordedOvertimeMinutes = min(
                (int) ($attendance->total_overtime_minutes ?? 0),
                $actualWorkMinutes,
            );
            $productiveMinutes += max(0, $actualWorkMinutes - $recordedOvertimeMinutes);
            $overtimeMinutes += $recordedOvertimeMinutes;
            $breakMinutes += max(0, $totalSpanMinutes - $actualWorkMinutes);

            $cursor = $attendanceStart->copy();
            foreach ($mergedWorkIntervals as $interval) {
                if ($interval['start']->greaterThan($cursor)) {
                    $timelineIntervals[] = [
                        'start' => $cursor->copy(),
                        'end' => $interval['start']->copy(),
                        'type' => 'break',
                    ];
                }

                if ($interval['end']->greaterThan($cursor)) {
                    $cursor = $interval['end']->copy();
                }
            }

            if ($attendanceEnd->greaterThan($cursor)) {
                $timelineIntervals[] = [
                    'start' => $cursor,
                    'end' => $attendanceEnd->copy(),
                    'type' => 'break',
                ];
            }
        }

        foreach ($scheduledShiftRangesByUser as $scheduledShiftRanges) {
            foreach ($scheduledShiftRanges as $shiftRange) {
                if ($rangeStart === null || $shiftRange['start']->lessThan($rangeStart)) {
                    $rangeStart = $shiftRange['start']->copy();
                }

                if ($rangeEnd === null || $shiftRange['end']->greaterThan($rangeEnd)) {
                    $rangeEnd = $shiftRange['end']->copy();
                }
            }
        }

        $ticks = [];
        $segments = [];
        if ($rangeStart !== null && $rangeEnd !== null) {
            $timelineStart = $rangeStart->copy()->startOfHour();
            $timelineEnd = $rangeEnd->copy()->startOfHour();
            if ($rangeEnd->minute !== 0 || $rangeEnd->second !== 0) {
                $timelineEnd->addHour();
            }
            if (! $timelineEnd->greaterThan($timelineStart)) {
                $timelineEnd = $timelineStart->copy()->addHour();
            }

            for ($slotStart = $timelineStart->copy(); $slotStart->lessThan($timelineEnd); $slotStart->addHour()) {
                $ticks[] = $slotStart->format('H:i');
            }
            $ticks[] = $timelineEnd->format('H:i');

            $boundaries = [
                $timelineStart->getTimestamp() => $timelineStart->copy(),
                $timelineEnd->getTimestamp() => $timelineEnd->copy(),
            ];
            foreach ($timelineIntervals as $interval) {
                $segmentStart = $interval['start']->greaterThan($timelineStart)
                    ? $interval['start']->copy()
                    : $timelineStart->copy();
                $segmentEnd = $interval['end']->lessThan($timelineEnd)
                    ? $interval['end']->copy()
                    : $timelineEnd->copy();

                if ($segmentEnd->greaterThan($segmentStart)) {
                    $boundaries[$segmentStart->getTimestamp()] = $segmentStart;
                    $boundaries[$segmentEnd->getTimestamp()] = $segmentEnd;
                }
            }
            ksort($boundaries);
            $boundaries = array_values($boundaries);
            $timelineSeconds = max(1, (int) $timelineStart->diffInSeconds($timelineEnd));
            $timelineSegments = [];
            $categoryPriority = ['productive' => 0, 'break' => 1, 'overtime' => 2];

            for ($index = 0; $index < count($boundaries) - 1; $index++) {
                $segmentStart = $boundaries[$index];
                $segmentEnd = $boundaries[$index + 1];
                $categoryCounts = ['productive' => 0, 'break' => 0, 'overtime' => 0];

                foreach ($timelineIntervals as $interval) {
                    if (
                        $interval['start']->lessThan($segmentEnd)
                        && $interval['end']->greaterThan($segmentStart)
                    ) {
                        $categoryCounts[$interval['type']]++;
                    }
                }

                $activeType = null;
                foreach ($categoryCounts as $type => $count) {
                    if (
                        $count > 0
                        && (
                            $activeType === null
                            || $count > $categoryCounts[$activeType]
                            || (
                                $count === $categoryCounts[$activeType]
                                && $categoryPriority[$type] > $categoryPriority[$activeType]
                            )
                        )
                    ) {
                        $activeType = $type;
                    }
                }

                if ($activeType === null) {
                    continue;
                }

                $lastIndex = count($timelineSegments) - 1;
                if (
                    $lastIndex >= 0
                    && $timelineSegments[$lastIndex]['type'] === $activeType
                    && $timelineSegments[$lastIndex]['end']->equalTo($segmentStart)
                ) {
                    $timelineSegments[$lastIndex]['end'] = $segmentEnd->copy();

                    continue;
                }

                $timelineSegments[] = [
                    'start' => $segmentStart->copy(),
                    'end' => $segmentEnd->copy(),
                    'type' => $activeType,
                ];
            }

            foreach ($timelineSegments as $segment) {
                $segments[] = [
                    'left' => round(
                        $timelineStart->diffInSeconds($segment['start']) / $timelineSeconds * 100,
                        4,
                    ),
                    'width' => round(
                        $segment['start']->diffInSeconds($segment['end']) / $timelineSeconds * 100,
                        4,
                    ),
                    'type' => $segment['type'],
                    'start' => $segment['start']->format('H:i'),
                    'end' => $segment['end']->format('H:i'),
                ];
            }
        }

        $formatHours = static fn (int $minutes): string => intdiv($minutes, 60).'h '
            .str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT).'m';

        return [
            'total_working' => $formatHours($totalWorkingMinutes),
            'total_working_minutes' => $totalWorkingMinutes,
            'productive' => $formatHours($productiveMinutes),
            'break' => $formatHours($breakMinutes),
            'overtime' => $formatHours($overtimeMinutes),
            'has_schedule' => $ticks !== [],
            'ticks' => $ticks,
            'segments' => $segments,
        ];
    }

    /**
     * @param array<int, array{start: Carbon, end: Carbon, type: string}> $intervals
     */
    private function appendAttendanceTimelineWork(
        array &$intervals,
        Carbon $start,
        Carbon $end,
        ?Carbon $shiftStart,
        ?Carbon $shiftEnd,
    ): void {
        $cursor = $start->copy();

        if ($shiftStart !== null && $cursor->lessThan($shiftStart)) {
            $segmentEnd = $end->lessThan($shiftStart) ? $end->copy() : $shiftStart->copy();
            $intervals[] = ['start' => $cursor->copy(), 'end' => $segmentEnd, 'type' => 'overtime'];
            $cursor = $segmentEnd;
        }

        if ($cursor->lessThan($end) && ($shiftEnd === null || $cursor->lessThan($shiftEnd))) {
            $segmentEnd = $shiftEnd !== null && $end->greaterThan($shiftEnd)
                ? $shiftEnd->copy()
                : $end->copy();
            $intervals[] = ['start' => $cursor->copy(), 'end' => $segmentEnd, 'type' => 'productive'];
            $cursor = $segmentEnd;
        }

        if ($cursor->lessThan($end)) {
            $intervals[] = ['start' => $cursor, 'end' => $end->copy(), 'type' => 'overtime'];
        }
    }

    /**
     * @return array{period: string, start_date: string, end_date: string, employees: array<int, array{user_id: int, employee: string, total_minutes: int, approved_minutes: int, record_count: int}>}
     */
    private function employeeOvertimeChartData(Carbon $periodStart, Carbon $periodEnd): array
    {
        $records = $this->attendanceOvertimeRecords($periodStart, $periodEnd);
        $employees = $records
            ->filter(static fn (Attendance $attendance): bool => $attendance->user !== null)
            ->groupBy('user_id')
            ->map(static function ($employeeRecords): array {
                /** @var Attendance $firstRecord */
                $firstRecord = $employeeRecords->first();
                $employee = $firstRecord->user;
                $name = $employee->name ?: trim(implode(' ', array_filter([
                    $employee->fname,
                    $employee->mname,
                    $employee->lname,
                ])));

                return [
                    'user_id' => (int) $employee->id,
                    'employee' => $name !== '' ? $name : 'Employee '.$employee->id,
                    'total_minutes' => (int) $employeeRecords->sum('total_overtime_minutes'),
                    'approved_minutes' => (int) $employeeRecords->sum('approved_overtime_minutes'),
                    'record_count' => $employeeRecords->count(),
                ];
            })
            ->sortBy('employee', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();

        return [
            'period' => $this->overtimePeriodLabel($periodStart, $periodEnd),
            'start_date' => $periodStart->toDateString(),
            'end_date' => $periodEnd->toDateString(),
            'employees' => $employees,
        ];
    }

    /**
     * @return EloquentCollection<int, Attendance>
     */
    private function attendanceOvertimeRecords(
        Carbon $periodStart,
        Carbon $periodEnd,
        ?int $userId = null,
    ): EloquentCollection {
        $records = new EloquentCollection();

        for ($year = (int) $periodStart->year; $year <= (int) $periodEnd->year; $year++) {
            if (! Schema::hasTable('attendances'.$year)) {
                continue;
            }

            $yearStart = $year === (int) $periodStart->year
                ? $periodStart->toDateString()
                : $year.'-01-01';
            $yearEnd = $year === (int) $periodEnd->year
                ? $periodEnd->toDateString()
                : $year.'-12-31';
            $query = Attendance::year($year)
                ->whereBetween('date', [$yearStart, $yearEnd])
                ->where('total_overtime_minutes', '>', 0)
                ->with('user:id,name,fname,mname,lname');

            if ($userId !== null) {
                $query->where('user_id', $userId)
                    ->with('status_master:id,code');
            }

            $records = $records->concat($query->get($userId === null
                ? ['user_id', 'total_overtime_minutes', 'approved_overtime_minutes']
                : [
                    'user_id',
                    'date',
                    'shift_code',
                    'shift_in_time',
                    'shift_out_time',
                    'in_time',
                    'out_time',
                    'work_time',
                    'row_overtime_minutes',
                    'total_overtime_minutes',
                    'approved_overtime_minutes',
                    'remarks',
                    'status_master_id',
                ]));
        }

        return new EloquentCollection($records->all());
    }

    private function overtimePeriodLabel(Carbon $periodStart, Carbon $periodEnd): string
    {
        if (
            $periodStart->format('Y-m') === $periodEnd->format('Y-m')
            && $periodStart->isSameDay($periodStart->copy()->startOfMonth())
            && $periodEnd->isSameDay($periodEnd->copy()->endOfMonth())
        ) {
            return $periodStart->format('F Y');
        }

        return $periodStart->format('d M Y').' – '.$periodEnd->format('d M Y');
    }

    /**
     * @return array{totalLeaves: float, pendingLeaveRequests: int}
     */
    private function leaveDetailsSummary(?User $user, Carbon $today, string $period): array
    {
        if ($user === null) {
            return ['totalLeaves' => 0.0, 'pendingLeaveRequests' => 0];
        }

        [$startDate, $endDate] = $this->periodDateRange($today, $period);
        $approvedLeaveApplications = $user->leave_applications()
            ->whereDate('from_date', '<=', $endDate->toDateString())
            ->whereDate('to_date', '>=', $startDate->toDateString())
            ->whereHas('approval_statuses', static fn ($query) => $query->where('approval_status', 'approved'))
            ->whereDoesntHave('approval_statuses', static fn ($query) => $query->where('approval_status', '!=', 'approved'))
            ->get([
                'leave_applications.from_date',
                'leave_applications.to_date',
                'leave_applications.is_only_half',
                'leave_applications.is_first_half',
                'leave_applications.is_second_half',
                'leave_applications.leave_count',
            ]);
        $totalLeaves = $approvedLeaveApplications->sum(
            static function (LeaveApplication $application) use ($startDate, $endDate): float {
                $applicationStart = $application->from_date->toDateString();
                $applicationEnd = $application->to_date->toDateString();
                $periodStart = $startDate->toDateString();
                $periodEnd = $endDate->toDateString();

                if ($applicationStart >= $periodStart && $applicationEnd <= $periodEnd) {
                    return (float) $application->leave_count;
                }

                if ($application->is_only_half) {
                    return 0.5;
                }

                $overlapStart = Carbon::parse(max($applicationStart, $periodStart));
                $overlapEnd = Carbon::parse(min($applicationEnd, $periodEnd));
                $leaveDays = (float) $overlapStart->diffInDays($overlapEnd) + 1;

                if (
                    $application->is_first_half
                    && $applicationStart >= $periodStart
                    && $applicationStart <= $periodEnd
                ) {
                    $leaveDays -= 0.5;
                }

                if (
                    $application->is_second_half
                    && $applicationEnd >= $periodStart
                    && $applicationEnd <= $periodEnd
                ) {
                    $leaveDays -= 0.5;
                }

                return max(0, $leaveDays);
            },
        );
        $pendingLeaveRequests = $user->leave_applications()
            ->whereBetween('application_date', [$startDate, $endDate])
            ->whereHas('approval_statuses', static fn ($query) => $query->where('approval_status', 'pending'))
            ->whereDoesntHave('approval_statuses', static fn ($query) => $query->where('approval_status', 'rejected'))
            ->count();

        return [
            'totalLeaves' => (float) $totalLeaves,
            'pendingLeaveRequests' => $pendingLeaveRequests,
        ];
    }

    /**
     * @return array{
     *     employeeStatusPeriod: string,
     *     totalEmployees: int,
     *     employeeStatusCounts: array<string, int>,
     *     employeeStatusPercentages: array<string, float>,
     *     topPerformers: \Illuminate\Support\Collection<int, array<string, mixed>>
     * }
     */
    private function employeeStatusSummary(EloquentCollection $employees, Carbon $today, string $period): array
    {
        [$startDate, $endDate] = $this->periodDateRange($today, $period);
        $employeeIds = $employees->pluck('id');
        $leaveStatusCodes = $this->leaveStatusCodes();
        $employeeStatusCounts = [
            'present' => 0,
            'partial_absent' => 0,
            'complete_absent' => 0,
            'leave' => 0,
        ];
        $employeeAttendancePerformance = [];
        $employeeStatusAttendance = collect();

        for ($attendanceYear = (int) $startDate->year; $attendanceYear <= (int) $endDate->year; $attendanceYear++) {
            $yearStartDate = $attendanceYear === (int) $startDate->year
                ? $startDate->toDateString()
                : $attendanceYear.'-01-01';
            $yearEndDate = $attendanceYear === (int) $endDate->year
                ? $endDate->toDateString()
                : $attendanceYear.'-12-31';

            $employeeStatusAttendance = $employeeStatusAttendance->concat(
                Attendance::year($attendanceYear)
                    ->whereBetween('date', [$yearStartDate, $yearEndDate])
                    ->whereIn('user_id', $employeeIds)
                    ->with('status_master:id,code')
                    ->get([
                        'user_id',
                        'status_master_id',
                        'in_time',
                        'out_time',
                        'is_half_day',
                        'is_absent',
                    ]),
            );
        }

        foreach ($employeeStatusAttendance as $attendance) {
            $userId = (int) $attendance->user_id;
            $statusCode = strtoupper((string) ($attendance->status_master?->code ?? ''));
            $employeeAttendancePerformance[$userId] ??= ['present' => 0, 'total' => 0];
            $employeeAttendancePerformance[$userId]['total']++;

            $isPresent = (
                str_starts_with($statusCode, 'P')
                || str_ends_with($statusCode, 'P')
            ) && ! $attendance->is_half_day && ! $attendance->is_absent;

            if ($isPresent) {
                $employeeStatusCounts['present']++;
                $employeeAttendancePerformance[$userId]['present']++;
            }

            if (
                (str_starts_with($statusCode, 'A') || str_ends_with($statusCode, 'A'))
                && $attendance->in_time !== null
            ) {
                $employeeStatusCounts['partial_absent']++;
            }

            if (
                $statusCode === 'AA'
                && $attendance->in_time === null
                && $attendance->out_time === null
            ) {
                $employeeStatusCounts['complete_absent']++;
            }

            if (in_array($statusCode, $leaveStatusCodes, true)) {
                $employeeStatusCounts['leave']++;
            }
        }

        $categoryTotal = array_sum($employeeStatusCounts);
        $employeeStatusPercentages = array_map(
            static fn (int $count): float => $categoryTotal > 0 ? $count / $categoryTotal * 100 : 0,
            $employeeStatusCounts,
        );
        $designationIds = $employees
            ->flatMap(fn (User $employee): array => $this->idsFrom($employee->designation_id))
            ->unique()
            ->values();
        $designationNames = Designation::query()
            ->whereIn('id', $designationIds)
            ->pluck('name', 'id');
        $designationNamesByEmployee = $employees->mapWithKeys(function (User $employee) use ($designationNames): array {
            $names = collect($this->idsFrom($employee->designation_id))
                ->map(static fn (int $id): ?string => $designationNames->get($id))
                ->filter()
                ->implode(', ');

            return [$employee->id => $names !== '' ? $names : 'Employee'];
        });
        $topPerformers = $employees
            ->filter(static fn (User $employee): bool => ($employeeAttendancePerformance[$employee->id]['present'] ?? 0) > 0)
            ->map(static function (User $employee) use ($employeeAttendancePerformance, $designationNamesByEmployee): array {
                $performance = $employeeAttendancePerformance[$employee->id];
                $name = $employee->name ?: trim(implode(' ', array_filter([
                    $employee->fname,
                    $employee->mname,
                    $employee->lname,
                ])));
                $profilePicUrl = $employee->profile_pic
                    ? (\Illuminate\Support\Str::startsWith($employee->profile_pic, ['http://', 'https://'])
                        ? $employee->profile_pic
                        : tenant_asset($employee->profile_pic))
                    : null;

                return [
                    'id' => $employee->id,
                    'name' => $name !== '' ? $name : 'Employee '.$employee->id,
                    'designation' => $designationNamesByEmployee->get($employee->id, 'Employee'),
                    'profile_pic_url' => $profilePicUrl,
                    'performance' => (int) round($performance['present'] / $performance['total'] * 100),
                    'present_days' => $performance['present'],
                ];
            })
            ->sort(static function (array $first, array $second): int {
                return ($second['performance'] <=> $first['performance'])
                    ?: ($second['present_days'] <=> $first['present_days'])
                    ?: strcmp($first['name'], $second['name']);
            })
            ->take(5)
            ->values();

        return [
            'employeeStatusPeriod' => $period,
            'totalEmployees' => $employees->count(),
            'employeeStatusCounts' => $employeeStatusCounts,
            'employeeStatusPercentages' => $employeeStatusPercentages,
            'topPerformers' => $topPerformers,
        ];
    }

    /**
     * @return array<string, array{label: string, field?: string, relation?: string, model: class-string}>
     */
    private function employeeGroupingDefinitions(): array
    {
        return [
            'department' => ['label' => 'Department', 'field' => 'department_id', 'model' => Department::class],
            'company' => ['label' => 'Company', 'field' => 'company_id', 'model' => Company::class],
            'location' => ['label' => 'Location', 'field' => 'location_id', 'model' => Location::class],
            'sub_department' => ['label' => 'Sub Department', 'field' => 'sub_department_id', 'model' => SubDepartment::class],
            'category' => ['label' => 'Category', 'field' => 'category_id', 'model' => Category::class],
            'sub_category' => ['label' => 'Sub Category', 'field' => 'sub_category_id', 'model' => SubCategory::class],
            'designation' => ['label' => 'Designation', 'field' => 'designation_id', 'model' => Designation::class],
            'grade' => ['label' => 'Grade', 'field' => 'grade_id', 'model' => Grade::class],
            'unit' => ['label' => 'Unit', 'field' => 'unit_id', 'model' => Unit::class],
            'bus_route' => ['label' => 'Bus Route', 'field' => 'bus_route_id', 'model' => BusRoute::class],
            'team' => ['label' => 'Team', 'field' => 'team_id', 'model' => Team::class],
            'canteen_facility' => ['label' => 'Canteen Facility', 'field' => 'canteen_facility_id', 'model' => CanteenFacility::class],
            'area' => ['label' => 'Area', 'relation' => 'areas', 'model' => Area::class],
        ];
    }

    /**
     * @return array<int, string>
     */
    private function employeeGroupingFields(): array
    {
        return collect($this->employeeGroupingDefinitions())
            ->pluck('field')
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    private function filterEmployeesByGrouping(
        EloquentCollection $employees,
        string $grouping,
        ?int $masterId,
    ): EloquentCollection {
        if ($masterId === null) {
            return $employees;
        }

        $definition = $this->employeeGroupingDefinitions()[$grouping];
        if (! $definition['model']::query()->whereKey($masterId)->exists()) {
            throw ValidationException::withMessages([
                'employee_status_master_id' => ['The selected employee grouping value is invalid.'],
            ]);
        }

        return $employees
            ->filter(function (User $employee) use ($definition, $masterId): bool {
                if (isset($definition['relation'])) {
                    return $employee->{$definition['relation']}->contains('id', $masterId);
                }

                return in_array($masterId, $this->idsFrom($employee->{$definition['field']}), true);
            })
            ->values();
    }

    /**
     * @return array{
     *     attendanceOverviewPeriod: string,
     *     attendanceOverviewTotal: int,
     *     attendanceOverviewCounts: array<string, int>
     * }
     */
    private function attendanceOverviewSummary(int $userId, Carbon $today, string $period): array
    {
        [$startDate, $endDate] = $this->periodDateRange($today, $period);
        $leaveStatusCodes = $this->leaveStatusCodes();
        $counts = [
            'present' => 0,
            'partial_absent' => 0,
            'complete_absent' => 0,
            'leave' => 0,
            'late' => 0,
            'early' => 0,
            'week_off' => 0,
            'overtime' => 0,
        ];
        $attendanceRows = collect();

        for ($attendanceYear = (int) $startDate->year; $attendanceYear <= (int) $endDate->year; $attendanceYear++) {
            $yearStartDate = $attendanceYear === (int) $startDate->year
                ? $startDate->toDateString()
                : $attendanceYear.'-01-01';
            $yearEndDate = $attendanceYear === (int) $endDate->year
                ? $endDate->toDateString()
                : $attendanceYear.'-12-31';

            $attendanceRows = $attendanceRows->concat(
                Attendance::year($attendanceYear)
                    ->where('user_id', $userId)
                    ->whereBetween('date', [$yearStartDate, $yearEndDate])
                    ->with('status_master:id,code')
                    ->get([
                        'user_id',
                        'status_master_id',
                        'in_time',
                        'out_time',
                        'is_half_day',
                        'is_absent',
                        'is_late',
                        'is_early',
                        'is_weekoff',
                        'is_over_time',
                    ]),
            );
        }

        foreach ($attendanceRows as $attendance) {
            $statusCode = strtoupper((string) ($attendance->status_master?->code ?? ''));
            $isPresent = (
                str_starts_with($statusCode, 'P')
                || str_ends_with($statusCode, 'P')
            ) && ! $attendance->is_half_day && ! $attendance->is_absent;

            if ($isPresent) {
                $counts['present']++;
            }

            if (
                (str_starts_with($statusCode, 'A') || str_ends_with($statusCode, 'A'))
                && $attendance->in_time !== null
            ) {
                $counts['partial_absent']++;
            }

            if (
                $statusCode === 'AA'
                && $attendance->in_time === null
                && $attendance->out_time === null
            ) {
                $counts['complete_absent']++;
            }

            if (in_array($statusCode, $leaveStatusCodes, true)) {
                $counts['leave']++;
            }

            if ($attendance->is_late) {
                $counts['late']++;
            }

            if ($attendance->is_early) {
                $counts['early']++;
            }

            if ($attendance->is_weekoff) {
                $counts['week_off']++;
            }

            if ($attendance->is_over_time) {
                $counts['overtime']++;
            }
        }

        return [
            'attendanceOverviewPeriod' => $period,
            'attendanceOverviewTotal' => $attendanceRows->count(),
            'attendanceOverviewCounts' => $counts,
        ];
    }

    /**
     * @return array{lateComingTrendPeriod: string, lateComingTrendLabels: array<int, string>, lateComingTrendSeries: array<int, int>, lateComingTrendTotal: int}
     */
    private function lateComingTrendSummary(Carbon $today, string $period): array
    {
        [$startDate, $endDate] = $this->periodDateRange($today, $period);
        $countsByDate = [];

        for ($date = $startDate->copy()->startOfDay(); $date->lte($endDate); $date->addDay()) {
            $countsByDate[$date->toDateString()] = 0;
        }

        for ($year = (int) $startDate->year; $year <= (int) $endDate->year; $year++) {
            if (! Schema::hasTable('attendances'.$year)) {
                continue;
            }

            $yearStart = $year === (int) $startDate->year
                ? $startDate->toDateString()
                : $year.'-01-01';
            $yearEnd = $year === (int) $endDate->year
                ? $endDate->toDateString()
                : $year.'-12-31';

            Attendance::year($year)
                ->whereBetween('date', [$yearStart, $yearEnd])
                ->where('is_late', true)
                ->get(['date'])
                ->each(function (Attendance $attendance) use (&$countsByDate): void {
                    $date = $attendance->date?->toDateString();
                    if ($date !== null && array_key_exists($date, $countsByDate)) {
                        $countsByDate[$date]++;
                    }
                });
        }

        $labels = [];
        $series = [];
        foreach ($countsByDate as $date => $count) {
            $labels[] = Carbon::parse($date)->format($startDate->isSameDay($endDate) ? 'g:i A' : 'd M');
            $series[] = $count;
        }

        if ($startDate->isSameDay($endDate)) {
            $labels = [$startDate->format('d M')];
            $series = [array_sum($series)];
        }

        return [
            'lateComingTrendPeriod' => $period,
            'lateComingTrendLabels' => $labels,
            'lateComingTrendSeries' => $series,
            'lateComingTrendTotal' => array_sum($series),
        ];
    }

    /**
     * @return array{earlyGoingTrendPeriod: string, earlyGoingTrendLabels: array<int, string>, earlyGoingTrendSeries: array<int, int>, earlyGoingTrendTotal: int}
     */
    private function earlyGoingTrendSummary(Carbon $today, string $period): array
    {
        [$startDate, $endDate] = $this->periodDateRange($today, $period);
        $countsByDate = [];

        for ($date = $startDate->copy()->startOfDay(); $date->lte($endDate); $date->addDay()) {
            $countsByDate[$date->toDateString()] = 0;
        }

        for ($year = (int) $startDate->year; $year <= (int) $endDate->year; $year++) {
            if (! Schema::hasTable('attendances'.$year)) {
                continue;
            }

            $yearStart = $year === (int) $startDate->year
                ? $startDate->toDateString()
                : $year.'-01-01';
            $yearEnd = $year === (int) $endDate->year
                ? $endDate->toDateString()
                : $year.'-12-31';

            Attendance::year($year)
                ->whereBetween('date', [$yearStart, $yearEnd])
                ->where('is_early', true)
                ->get(['date'])
                ->each(function (Attendance $attendance) use (&$countsByDate): void {
                    $date = $attendance->date?->toDateString();
                    if ($date !== null && array_key_exists($date, $countsByDate)) {
                        $countsByDate[$date]++;
                    }
                });
        }

        $labels = [];
        $series = [];
        foreach ($countsByDate as $date => $count) {
            $labels[] = Carbon::parse($date)->format('d M');
            $series[] = $count;
        }

        if ($startDate->isSameDay($endDate)) {
            $labels = [$startDate->format('d M')];
            $series = [array_sum($series)];
        }

        return [
            'earlyGoingTrendPeriod' => $period,
            'earlyGoingTrendLabels' => $labels,
            'earlyGoingTrendSeries' => $series,
            'earlyGoingTrendTotal' => array_sum($series),
        ];
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function periodDateRange(Carbon $today, string $period): array
    {
        return match ($period) {
            'yesterday' => [$today->copy()->subDay()->startOfDay(), $today->copy()->subDay()->endOfDay()],
            'this_week' => [$today->copy()->startOfWeek(), $today->copy()->endOfWeek()],
            'last_week' => [
                $today->copy()->startOfWeek()->subWeek(),
                $today->copy()->startOfWeek()->subWeek()->endOfWeek(),
            ],
            'this_month' => [$today->copy()->startOfMonth(), $today->copy()->endOfMonth()],
            'last_month' => [
                $today->copy()->startOfMonth()->subMonth(),
                $today->copy()->startOfMonth()->subMonth()->endOfMonth(),
            ],
            default => [$today->copy()->startOfDay(), $today->copy()->endOfDay()],
        };
    }

    /**
     * @return array{
     *     days: array<int, array{date: string, label: string, conflicts: array<int, string>}>,
     *     rows: array<int, array{
     *         application_id: int,
     *         employee_id: int,
     *         employee: string,
     *         leave_type: string,
     *         from: string,
     *         to: string,
     *         segments: array<int, array{start: int, end: int, conflict: bool, title: string}>
     *     }>,
     *     conflict_date_count: int
     * }
     */
    private function leaveConflictTimeline(Carbon $periodStart, Carbon $periodEnd): array
    {
        $applications = LeaveApplication::query()
            ->where('status', 1)
            ->whereDate('from_date', '<=', $periodEnd->toDateString())
            ->whereDate('to_date', '>=', $periodStart->toDateString())
            ->whereHas('approval_statuses', static fn ($query) => $query->whereIn(
                'approval_status',
                ['draft', 'pending', 'approved'],
            ))
            ->whereDoesntHave('approval_statuses', static fn ($query) => $query->whereIn(
                'approval_status',
                ['rejected', 'cancelled'],
            ))
            ->with([
                'users:id,name,fname,mname,lname',
                'leave_type:id,code,description',
            ])
            ->orderBy('from_date')
            ->orderBy('id')
            ->get();

        $rowsByEmployee = [];
        $employeesByDateAndHalf = [];
        $leaveCoverageByEmployeeAndDate = [];

        foreach ($applications as $application) {
            if ($application->from_date === null || $application->to_date === null) {
                continue;
            }

            $applicationStart = Carbon::parse($application->from_date)->startOfDay();
            $applicationEnd = Carbon::parse($application->to_date)->startOfDay();
            $visibleStart = $applicationStart->copy();
            if ($visibleStart->lt($periodStart)) {
                $visibleStart = $periodStart->copy();
            }
            $visibleEnd = $applicationEnd->copy();
            if ($visibleEnd->gt($periodEnd)) {
                $visibleEnd = $periodEnd->copy();
            }
            $leaveType = $application->leave_type?->description
                ?: $application->leave_type?->code
                ?: 'Leave';

            foreach ($application->users as $employee) {
                $employeeId = (int) $employee->id;
                $employeeName = $employee->name ?: trim(implode(' ', array_filter([
                    $employee->fname,
                    $employee->mname,
                    $employee->lname,
                ])));
                if ($employeeName === '') {
                    $employeeName = 'Employee '.$employee->id;
                }

                if (! isset($rowsByEmployee[$employeeId])) {
                    $rowsByEmployee[$employeeId] = [
                        'employee_id' => $employeeId,
                        'employee' => $employeeName,
                        'leaves' => [],
                        'segments' => [],
                    ];
                }

                $rowsByEmployee[$employeeId]['leaves'][] = [
                    'application_id' => (int) $application->id,
                    'leave_type' => $leaveType,
                    'from' => $visibleStart->toDateString(),
                    'to' => $visibleEnd->toDateString(),
                ];

                for ($date = $visibleStart->copy(); $date->lte($visibleEnd); $date->addDay()) {
                    $dateKey = $date->toDateString();
                    $leaveCoverageByEmployeeAndDate[$employeeId][$dateKey][$leaveType] = true;
                    $firstHalf = true;
                    $secondHalf = true;

                    if ($application->is_only_half && $applicationStart->isSameDay($applicationEnd)) {
                        $firstHalf = (bool) $application->is_first_half || ! $application->is_second_half;
                        $secondHalf = (bool) $application->is_second_half || ! $application->is_first_half;
                    } elseif ($date->isSameDay($applicationStart) && $application->is_second_half) {
                        $firstHalf = false;
                    } elseif ($date->isSameDay($applicationEnd) && $application->is_first_half) {
                        $secondHalf = false;
                    }

                    if ($firstHalf) {
                        $employeesByDateAndHalf[$dateKey]['first'][(int) $employee->id] = $employeeName;
                    }
                    if ($secondHalf) {
                        $employeesByDateAndHalf[$dateKey]['second'][(int) $employee->id] = $employeeName;
                    }
                }
            }
        }

        $rows = array_values($rowsByEmployee);
        $conflictsByEmployeeAndDate = [];
        $conflictingEmployeesByDate = [];
        foreach ($employeesByDateAndHalf as $date => $halves) {
            foreach ($halves as $employees) {
                if (count($employees) < 2) {
                    continue;
                }

                $conflictingEmployeesByDate[$date] = array_values(array_unique(array_merge(
                    $conflictingEmployeesByDate[$date] ?? [],
                    array_values($employees),
                )));

                foreach ($employees as $employeeId => $employeeName) {
                    $otherEmployees = array_values(array_diff_key($employees, [(int) $employeeId => true]));
                    $conflictsByEmployeeAndDate[$employeeId][$date] = array_values(array_unique(array_merge(
                        $conflictsByEmployeeAndDate[$employeeId][$date] ?? [],
                        $otherEmployees,
                    )));
                }
            }
        }

        foreach ($rows as &$row) {
            $activeSegment = null;

            $saveActiveSegment = static function () use (&$activeSegment, &$row): void {
                if ($activeSegment === null) {
                    return;
                }

                $activeSegment['title'] = $activeSegment['conflict']
                    ? 'Overlapping leave on '.implode(', ', $activeSegment['conflict_dates']).': '
                        .implode(', ', $activeSegment['conflicting_employees'])
                    : implode(', ', $activeSegment['leave_types']);
                unset(
                    $activeSegment['conflict_dates'],
                    $activeSegment['conflicting_employees'],
                    $activeSegment['leave_types'],
                );
                $row['segments'][] = $activeSegment;
                $activeSegment = null;
            };

            for ($date = $periodStart->copy(); $date->lte($periodEnd); $date->addDay()) {
                $dateKey = $date->toDateString();
                $leaveTypes = array_keys($leaveCoverageByEmployeeAndDate[$row['employee_id']][$dateKey] ?? []);
                if ($leaveTypes === []) {
                    $saveActiveSegment();
                    continue;
                }

                $dayIndex = (int) $periodStart->diffInDays($date) + 1;
                $conflictingEmployees = $conflictsByEmployeeAndDate[$row['employee_id']][$dateKey] ?? [];
                $hasConflict = $conflictingEmployees !== [];

                if (
                    $activeSegment === null
                    || $activeSegment['conflict'] !== $hasConflict
                    || $activeSegment['end'] !== $dayIndex
                ) {
                    $saveActiveSegment();
                    $activeSegment = [
                        'start' => $dayIndex,
                        'end' => $dayIndex + 1,
                        'conflict' => $hasConflict,
                        'leave_types' => [],
                        'conflict_dates' => [],
                        'conflicting_employees' => [],
                    ];
                } else {
                    $activeSegment['end'] = $dayIndex + 1;
                }

                $activeSegment['leave_types'] = array_values(array_unique(array_merge(
                    $activeSegment['leave_types'],
                    $leaveTypes,
                )));
                if ($hasConflict) {
                    $activeSegment['conflict_dates'][] = $date->format('d M');
                    $activeSegment['conflicting_employees'] = array_values(array_unique(array_merge(
                        $activeSegment['conflicting_employees'],
                        $conflictingEmployees,
                    )));
                }
            }

            $saveActiveSegment();
        }
        unset($row);

        $days = [];
        for ($date = $periodStart->copy(); $date->lte($periodEnd); $date->addDay()) {
            $dateKey = $date->toDateString();
            $days[] = [
                'date' => $dateKey,
                'label' => $date->format('d'),
                'conflicts' => $conflictingEmployeesByDate[$dateKey] ?? [],
            ];
        }

        return [
            'days' => $days,
            'rows' => $rows,
            'conflict_date_count' => count($conflictingEmployeesByDate),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function leaveStatusCodes(): array
    {
        return LeaveType::query()
            ->pluck('code')
            ->flatMap(static function (string $code): array {
                $code = strtoupper($code);

                return [$code, 'A'.$code, $code.'A', 'P'.$code, $code.'P'];
            })
            ->unique()
            ->all();
    }

    /**
     * @return array<int, int>
     */
    private function idsFrom(mixed $value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            $value = json_last_error() === JSON_ERROR_NONE ? $decoded : [$value];
        }

        return array_values(array_unique(array_map(
            'intval',
            array_filter(
                (array) $value,
                static fn (mixed $id): bool => is_int($id) || (is_string($id) && ctype_digit($id)),
            ),
        )));
    }
}
