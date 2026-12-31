<?php

namespace App\Attendance;

use App\Helpers\GeneralHelper;
use App\Models\Tenant\Attendance;
use App\Models\Tenant\AttendanceLog;
use App\Models\Tenant\Category;
use App\Models\Tenant\Coff;
use App\Models\Tenant\CoffApplication;
use App\Models\Tenant\GeneralConfiguration;
use App\Models\Tenant\Holiday;
use App\Models\Tenant\InOutMuster;
use App\Models\Tenant\LeaveApplication;
use App\Models\Tenant\ManualPunch;
use App\Models\Tenant\OutDutyApplication;
use App\Models\Tenant\OvertimeRule;
use App\Models\Tenant\OvertimeSlab;
use App\Models\Tenant\Shift;
use App\Models\Tenant\ShiftMuster;
// use App\Models\VisitorInOutMuster;
use App\Models\Tenant\StatusMaster;
use App\Models\Tenant\StatusMuster;
use App\Models\Tenant\WeekOffMuster;
use App\Services\Tenant\OutDutyAttendanceStatusResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class AttCalculator
{
    protected $log;

    protected $returnLog;

    protected $machine;

    protected $area;

    protected $prv_log = null;

    private ?Attendance $previousPunchAttendance = null;

    private bool $previousPunchAttendanceResolved = false;

    /**
     * @var array<string, ?LeaveApplication>
     */
    private array $approvedLeaveApplicationsByDate = [];

    /**
     * @var array<string, ?CoffApplication>
     */
    private array $approvedCoffApplicationsByDate = [];

    private bool $halfDayCycleResetDateResolved = false;

    private ?string $halfDayCycleResetDate = null;

    protected ?string $punchAttendanceDate = null;

    private bool $assignedShiftOverridesPunchCutoff = false;

    private ?int $weekOffType = null;

    public $f_years = null;

    public $shift = null;

    public $attendance_date = null;

    public $attendance_changed = false;

    public $previousDayLog = false;

    public $curatt = null;

    public $new_att_created = false;

    public $returningLogArray = [];

    public $halfdayRuleLateFlag = false;

    public $halfdayRuleEarlyFlag = false;

    public $halfdayRuleWorkHourFlag = false;

    public $absentRuleLateFlag = false;

    public $absentRuleEarlyFlag = false;

    public $absentRuleWorkHourFlag = false;

    public $overtime_early = 0;

    public $overtime_late = 0;

    public $overtime = null;

    public $otFlag = false;

    public function __construct(AttendanceLog $log, $returnLog = false)
    {
        $this->log = $log;
        $this->returnLog = $returnLog;
    }

    public function debug($message)
    {
        if ($this->log->debug_me) {
            Log::channel('attprocess')->debug('#'.$this->log->id.' '.$message);
        }
        if ($this->returnLog) {
            $this->returningLogArray[] = '#'.$this->log->id.' '.$message;
        }
    }

    public function getReturnLogs()
    {
        return $this->returningLogArray;
    }

    public function checkAlreadyCalculated(): bool
    {
        return $this->log->is_calculated;
    }

    public function setFyears($year = null, $previousDayYear = null): void
    {
        if ($year == null) {
            $year = $this->log->datetime->year;
        }
        if ($previousDayYear == null) {
            $previousDayYear = $this->log->datetime->copy()->subDay()->year;
        }
        if ($year != $previousDayYear) {
            $this->f_years = [
                'prv' => $previousDayYear,
                'cur' => $year,
            ];
            $this->debug('F_years are '.$year.' and '.$previousDayYear);
        } else {
            $this->f_years = $year;
            $this->debug('F_years is '.$year);
        }
        $this->attendance_date = $this->log->datetime->format('Y-m-d');
    }

    public function checkArea(): bool
    {
        $this->machine = $this->log->machine;
        $this->area = $this->log->area;

        return $this->machine != null && $this->area != null;
    }

    public function retrivePreviousLogs(): void
    {
        $this->debug('~~~Retriving previous logs');
        $from_day = $this->log->datetime->copy()->subDays(35)->startOfDay();

        $query = AttendanceLog::where(['user_code' => $this->log->user_code, 'is_calculated' => true, 'is_ignored' => false, 'has_error' => false, 'is_locked' => false])
            ->whereBetween('datetime', [$from_day, $this->log->datetime])
            ->where('attendance_logs.id', '!=', $this->log->id);

        if ($this->area !== null) {
            $query->whereHas('machine', function (Builder $query) {
                $query->where('area_id', $this->area->id);
            });
        }

        $this->prv_log = $query
            ->orderBy('datetime', 'desc')
            ->orderBy('id', 'desc')
            ->limit(1)
            ->first();
        // $this->debug('Query:' . DB::getQueryLog()[0]['query'] . ' Bindings:' . json_encode(DB::getQueryLog()[0]['bindings']));
        if ($this->prv_log != null) {
            $this->debug('Retrived previous logs #'.$this->prv_log->id.'|'.$this->prv_log->user_code.'|'.$this->prv_log->datetime);
        } else {
            $this->debug('Previous log not found in the supported 35-day window ending '.$this->log->datetime);
        }
    }

    public function checkIsDuplicatePunch(): bool
    {
        $this->debug('~~~Checking is duplicate punch');
        if ($this->prv_log == null) {
            $this->debug('No Duplicate log found');
        } else {
            $punchDirectionConsiderSame = GeneralConfiguration::where('key', 'punch_direction_consider_same')->first();
            $sameKnownDevice = ! $this->log->is_manual
                && ! $this->prv_log->is_manual
                && $this->log->dms_device_id !== null
                && $this->prv_log->dms_device_id !== null
                && $this->prv_log->dms_device_id == $this->log->dms_device_id;

            if ($punchDirectionConsiderSame->value != 0 && $sameKnownDevice && $this->prv_log->datetime->diffInMinutes($this->log->datetime) < $punchDirectionConsiderSame->value) {
                $this->debug('Duplicate punch found');
                $this->log->is_ignored = true;
                $this->log->process_tags()->create(['name' => 'Duplicate Punch', 'color' => 'danger', 'icon' => 'heroicon-o-document-duplicate']);
                $this->log->save();

                return true;
            } else {
                $this->debug('No duplicate punch found');
            }
        }

        return false;
    }

    public function checkInOrOut(): void
    {
        $this->debug('~~~Checking in or out. Machine Punch Type is '.($this->machine?->access_direction ?? 'manual punch'));
        $this->punchAttendanceDate = null;

        if ($this->log->is_ignored) {
            $this->debug('Punch is already ignored; skipping direction and gap checks');

            return;
        }

        if ($this->log->is_manual) {
            $punchType = ManualPunch::normalizePunchType($this->log->punch_type);
            if ($this->log->punch_type !== null && array_key_exists($punchType, ManualPunch::PUNCH_TYPES)) {
                $this->log->is_out = ManualPunch::isOutDirection($punchType);
            } else {
                $this->log->is_out = (bool) $this->log->is_out;
            }

            $this->debug($this->log->is_out
                ? 'Fixed Punch type is "Out Device" due to manual punch'
                : 'Fixed Punch type is "In Device" due to manual punch');
            $this->applyConfiguredGapRules();
            $this->setPunchAttendanceDateFromCutoff();
        } elseif ($this->machine?->access_direction == 'in' || $this->machine?->access_direction == '1') {
            $this->debug('Fixed Punch type is "In Device"');
            $this->log->is_out = false;
            $this->applyConfiguredGapRules();
            $this->setPunchAttendanceDateFromCutoff();
        } elseif ($this->machine?->access_direction == 'out' || $this->machine?->access_direction == '2') {
            $this->debug('Fixed Punch type is "Out Device"');
            $this->log->is_out = true;
            $this->applyConfiguredGapRules();
            $this->setPunchAttendanceDateFromCutoff();
        } elseif ($this->isBothDirectionMachine() && in_array((string) $this->log->punch_type, ['0', '1'], true)) {
            $this->log->is_out = (string) $this->log->punch_type === '1';
            $this->debug($this->log->is_out
                ? 'Both-direction machine: punch type 1 marks this punch Out'
                : 'Both-direction machine: punch type 0 marks this punch In');
            $this->setPunchAttendanceDateFromCutoff();
        } else {
            if ($this->prv_log === null) {
                $this->debug('Marking as In punch as no previous log found');
                $this->log->is_out = false;
                $this->setPunchAttendanceDateFromCutoff();

                return;
            }

            $sameDirectionSeconds = $this->getConfiguredMinutesInSeconds('punch_direction_consider_same');
            $diffInSeconds = $this->prv_log->datetime->diffInSeconds($this->log->datetime);
            $previousShift = $this->getShiftAssignedToPreviousPunch();
            $cutoffShift = $this->findCutoffShiftForPunches();

            if ($cutoffShift !== null) {
                $this->punchAttendanceDate = $cutoffShift['date'];
                $this->attendance_date = $cutoffShift['date'];
                $this->f_years = Carbon::parse($cutoffShift['date'])->year;
                $this->setDirectionFromPreviousPunch($sameDirectionSeconds);
                $this->debug('Both punches fall within shift cutoff window for '.$cutoffShift['date']);
                $this->applyConfiguredGapRules();

                return;
            }

            if ($previousShift?->set_cutoff && $this->getDurationSeconds($previousShift->getRawOriginal('cutoff_time'), 'shift cutoff') > 0) {
                $this->debug('Current punch is outside the previous shift cutoff window; marking as In');
                $this->log->is_out = false;
                $this->applyConfiguredGapRules();

                return;
            }

            $maxGapSeconds = $previousShift !== null && ! $previousShift->set_cutoff
                ? $this->getConfiguredDurationSeconds('max_gap_btwn_prv_in_and_curtt_out')
                : 0;

            if ($this->isBothDirectionMachine() && $this->prv_log->is_out) {
                $previousAttendance = $this->getPreviousAttendanceForPunch();
                $inTime = $previousAttendance?->in_time ?? $this->prv_log->datetime;
                $diffFromInSeconds = $inTime->diffInSeconds($this->log->datetime);
                $withinConfiguredWindow = $maxGapSeconds > 0 && $diffFromInSeconds <= $maxGapSeconds;
                $withinSameDayOrNightShift = $this->prv_log->datetime->isSameDay($this->log->datetime)
                    || $previousShift?->is_night_shift;

                if ($withinConfiguredWindow || ($maxGapSeconds <= 0 && $withinSameDayOrNightShift)) {
                    $this->log->is_out = true;
                    if ($previousAttendance !== null) {
                        $attendanceDate = $previousAttendance->date->format('Y-m-d');
                        $this->punchAttendanceDate = $attendanceDate;
                        $this->attendance_date = $attendanceDate;
                        $this->f_years = Carbon::parse($attendanceDate)->year;
                    } else {
                        $this->setPunchAttendanceDateFromPreviousLog($previousShift);
                    }
                    $this->debug('Both-direction machine: keeping punches Out within the existing attendance window');
                } else {
                    $this->log->is_out = false;
                    $this->debug('Both-direction machine: attendance window ended; marking the punch as In');
                }

                $this->applyConfiguredGapRules($sameDirectionSeconds);

                return;
            }

            if ($previousShift === null && ! $this->prv_log->datetime->isSameDay($this->log->datetime) && $maxGapSeconds <= 0) {
                $this->debug('Previous shift not found across dates; using the default In direction');
                $this->log->is_out = false;
                $this->applyConfiguredGapRules($sameDirectionSeconds);

                return;
            }

            if (! $this->prv_log->is_out) {
                if (! $this->isBothDirectionMachine() && $sameDirectionSeconds > 0 && $diffInSeconds < $sameDirectionSeconds) {
                    $this->debug('Punch is within same-direction duration; keeping previous In direction');
                    $this->log->is_out = false;
                } elseif ($maxGapSeconds > 0) {
                    $this->debug('Maximum gap configured; validating the current Out punch');
                    $this->log->is_out = true;
                    $this->setPunchAttendanceDateFromPreviousLog($previousShift);
                } elseif ($this->prv_log->datetime->isSameDay($this->log->datetime) || $previousShift?->is_night_shift) {
                    $this->debug('No maximum gap configured; preserving regular same-day/night-shift toggle');
                    $this->log->is_out = true;
                    $this->setPunchAttendanceDateFromPreviousLog($previousShift);
                } else {
                    $this->debug('Previous log is on another day and no maximum gap is configured; marking as In');
                    $this->log->is_out = false;
                }
            } else {
                $this->debug('Previous punch was Out; validating the minimum gap before a new In punch');
                $this->log->is_out = false;
            }

            $this->applyConfiguredGapRules($sameDirectionSeconds);
        }
    }

    private function applyConfiguredGapRules(?int $sameDirectionSeconds = null): void
    {
        if ($this->prv_log === null || $this->log->datetime === null || $this->prv_log->datetime === null) {
            return;
        }

        $previousShift = $this->getShiftAssignedToPreviousPunch();
        if ($previousShift === null || $previousShift->set_cutoff) {
            $this->debug('Skipping configured punch-gap rules because the previous punch shift is missing or has cutoff enabled');

            return;
        }

        $diffInSeconds = $this->prv_log->datetime->diffInSeconds($this->log->datetime);
        $sameDirectionSeconds ??= $this->getConfiguredMinutesInSeconds('punch_direction_consider_same');

        if (! $this->prv_log->is_out) {
            $maxGapSeconds = $this->getConfiguredDurationSeconds('max_gap_btwn_prv_in_and_curtt_out');
            if ($maxGapSeconds > 0 && $diffInSeconds > $maxGapSeconds) {
                $this->markPreviousPunchMissedOut();
                $this->log->is_out = false;
                $this->punchAttendanceDate = null;
                $this->debug('Maximum gap exceeded; marking previous attendance as missed-out and current punch as a new In');
            }

            return;
        }

        if ($this->prv_log->is_out && ! $this->log->is_out) {
            $minGapSeconds = $this->getConfiguredDurationSeconds('min_gap_btwn_prv_out_and_curtt_in');
            $minimumGapSeconds = max($minGapSeconds, $sameDirectionSeconds);
            if ($minimumGapSeconds > 0 && $diffInSeconds < $minimumGapSeconds) {
                $this->log->is_ignored = true;
                $this->log->save();
                $this->log->process_tags()->where('name', 'Punch Within Minimum Gap')->delete();
                $this->log->process_tags()->create([
                    'name' => 'Punch Within Minimum Gap',
                    'color' => 'danger',
                    'icon' => 'heroicon-o-document-duplicate',
                ]);
                $this->debug('Minimum gap after previous Out has not elapsed; ignoring current punch');
            }
        }
    }

    private function getShiftAssignedToPreviousPunch(): ?Shift
    {
        $previousAttendance = $this->getPreviousAttendanceForPunch();
        if ($previousAttendance?->shift !== null) {
            return $previousAttendance->shift;
        }

        $previousShiftId = ShiftMuster::where('user_id', $this->log->user->id)
            ->where('is_locked', false)
            ->where('date', $this->prv_log->datetime->format('Y-m-d'))
            ->value('calculated_shift');

        if ($previousShiftId === null) {
            $previousShiftId = ShiftMuster::where('user_id', $this->log->user->id)
                ->where('is_locked', false)
                ->where('date', $this->prv_log->datetime->copy()->subDay()->format('Y-m-d'))
                ->value('calculated_shift');
        }

        $this->debug('Previous shift id for '.$this->prv_log->datetime->format('Y-m-d').' is '.($previousShiftId ?? 'null'));

        return $previousShiftId ? Shift::find($previousShiftId) : null;
    }

    private function getPreviousAttendanceForPunch(): ?Attendance
    {
        if ($this->previousPunchAttendanceResolved) {
            return $this->previousPunchAttendance;
        }

        $this->previousPunchAttendanceResolved = true;

        if ($this->prv_log?->id === null || $this->log->user === null) {
            return null;
        }

        $previousDate = $this->prv_log->datetime;
        $years = array_unique([$previousDate->year, $previousDate->copy()->subDay()->year]);

        foreach ($years as $year) {
            if (! Schema::hasTable('attendances'.$year)) {
                continue;
            }

            $this->previousPunchAttendance = Attendance::year($year)
                ->where('user_id', $this->log->user->id)
                ->where('is_locked', false)
                ->where(function (Builder $query): void {
                    $query->where('in_log_id', $this->prv_log->id)
                        ->orWhere('out_log_id', $this->prv_log->id);
                })
                ->first();

            if ($this->previousPunchAttendance !== null) {
                break;
            }
        }

        return $this->previousPunchAttendance;
    }

    private function markPreviousPunchMissedOut(): void
    {
        $previousLog = $this->prv_log;
        $previousLog->has_error = true;
        $previousLog->save();
        $previousLog->process_tags()->where('name', 'Missed Out Punch')->delete();
        $previousLog->process_tags()->create([
            'name' => 'Missed Out Punch',
            'color' => 'danger',
            'icon' => 'heroicon-o-document-duplicate',
        ]);

        $previousAttendance = Attendance::year($previousLog->datetime->year)
            ->where('user_id', $this->log->user->id)
            ->where('in_log_id', $previousLog->id)
            ->where('is_locked', false)
            ->first();

        if ($previousAttendance !== null) {
            $previousAttendance->has_error = true;
            $previousAttendance->save();
            $previousAttendance->process_tags()->where('name', 'Missed Out Punch')->delete();
            $previousAttendance->process_tags()->create([
                'name' => 'Missed Out Punch',
                'color' => 'danger',
                'icon' => 'heroicon-o-document-duplicate',
            ]);
        }
    }

    private function getConfiguredDurationSeconds(string $key): int
    {
        return $this->getDurationSeconds(GeneralConfiguration::where('key', $key)->value('value'), $key);
    }

    private function getConfiguredMinutesInSeconds(string $key): int
    {
        $minutes = GeneralConfiguration::where('key', $key)->value('value');
        if ($minutes === null || trim((string) $minutes) === '') {
            return 0;
        }

        if (! is_numeric($minutes) || (float) $minutes < 0) {
            throw new \InvalidArgumentException('Invalid minute value for '.$key.': '.$minutes);
        }

        return (int) $minutes * 60;
    }

    private function getDurationSeconds(?string $duration, string $settingName): int
    {
        if ($duration === null || trim($duration) === '') {
            return 0;
        }

        if (! preg_match('/^(\d{1,3}):([0-5]\d)(?::([0-5]\d))?$/', trim($duration), $matches) || (int) $matches[1] > 838) {
            throw new \InvalidArgumentException('Invalid duration for '.$settingName.': '.$duration);
        }

        return ((int) $matches[1] * 3600) + ((int) $matches[2] * 60) + (int) ($matches[3] ?? 0);
    }

    /**
     * @return array{date: string}|null
     */
    private function findCutoffShiftForPunches(): ?array
    {
        $attendance = $this->getPreviousAttendanceForPunch();
        $shift = $attendance?->shift;

        if (
            $attendance === null
            || ! $shift?->set_cutoff
            || $attendance->shift_in_time === null
            || $attendance->shift_out_time === null
        ) {
            return null;
        }

        $cutoffSeconds = $this->getDurationSeconds($shift->getRawOriginal('cutoff_time'), 'shift cutoff');
        if ($cutoffSeconds <= 0) {
            return null;
        }

        $shiftStart = $attendance->shift_in_time->copy();
        $shiftEnd = $attendance->shift_out_time->copy();

        if ($attendance->is_night_shift && $shiftEnd->lessThanOrEqualTo($shiftStart)) {
            $shiftEnd->addDay();
        }

        $cutoffEnd = $shiftEnd->addSeconds($cutoffSeconds);
        if ($this->log->datetime->gte($shiftStart) && $this->log->datetime->lte($cutoffEnd)) {
            return ['date' => $attendance->date->format('Y-m-d')];
        }

        return null;
    }

    /**
     * @return array{start: Carbon, end: Carbon}|null
     */
    private function getShiftCutoffWindow(Shift $shift, Carbon $date, int $cutoffSeconds): ?array
    {
        if (! $shift->in_time || ! $shift->out_time) {
            return null;
        }

        $shiftStart = Carbon::parse($date->format('Y-m-d'))
            ->setTimeFromTimeString($shift->in_time->format('H:i:s'));
        $shiftEnd = Carbon::parse($date->format('Y-m-d'))
            ->setTimeFromTimeString($shift->out_time->format('H:i:s'));

        if ($shift->is_night_shift && $shiftEnd->lessThanOrEqualTo($shiftStart)) {
            $shiftEnd->addDay();
        }

        return [
            'start' => $shiftStart,
            'end' => $shiftEnd->addSeconds($cutoffSeconds),
        ];
    }

    /**
     * @return array{start: Carbon, end: Carbon}|null
     */
    private function getAttendanceCutoffWindow(Attendance $attendance, int $cutoffSeconds): ?array
    {
        if (! $attendance->shift?->is_flaxible) {
            return $attendance->shift === null
                ? null
                : $this->getShiftCutoffWindow($attendance->shift, $attendance->date, $cutoffSeconds);
        }

        if ($attendance->shift_in_time === null || $attendance->shift_out_time === null) {
            return null;
        }

        $shiftStart = Carbon::parse($attendance->shift_in_time);
        $shiftEnd = Carbon::parse($attendance->shift_out_time);
        if ($attendance->is_night_shift && $shiftEnd->lessThanOrEqualTo($shiftStart)) {
            $shiftEnd->addDay();
        }

        return [
            'start' => $shiftStart,
            'end' => $shiftEnd->addSeconds($cutoffSeconds),
        ];
    }

    private function setPunchAttendanceDateFromCutoff(): void
    {
        if ($this->log->user === null || $this->log->datetime === null || $this->prv_log === null) {
            return;
        }

        if (! $this->log->is_out) {
            $this->debug('Keeping In punch on its own date instead of reusing the previous attendance cutoff window');

            return;
        }

        $cutoffShift = $this->findCutoffShiftForPunches();

        if ($cutoffShift === null) {
            return;
        }

        $this->punchAttendanceDate = $cutoffShift['date'];
        $this->attendance_date = $cutoffShift['date'];
        $this->f_years = Carbon::parse($cutoffShift['date'])->year;
        $this->debug('Punch falls within the previous attendance shift cutoff window for '.$cutoffShift['date'].'; continuing that attendance');
    }

    public function reconcileAutomaticShiftForCurrentPunch(): void
    {
        if ($this->curatt === null) {
            return;
        }

        $this->retriveAssignedShift();

        if (
            $this->shift === null
            || $this->attendance_date !== $this->log->datetime->toDateString()
            || $this->curatt->date?->toDateString() !== $this->attendance_date
        ) {
            return;
        }

        if ((int) $this->curatt->shift_id !== (int) $this->shift->id) {
            $this->applyCurrentShiftToAttendance();
            $this->curatt->save();
            $this->debug('Overrode stale attendance shift with automatic punch-time match '.$this->shift->code);
        }

        ShiftMuster::where('user_id', $this->log->user->id)
            ->where('is_locked', false)
            ->where('date', $this->log->datetime->toDateString())
            ->update([
                'calculated_shift' => $this->shift->id,
                'is_calculated' => true,
            ]);
    }

    private function keepAttendanceDateAfterShiftAssignment(): void
    {
        if (
            ! $this->attendance_changed
            || $this->curatt === null
            || $this->attendance_date === null
            || $this->curatt->date->format('Y-m-d') !== $this->attendance_date
        ) {
            return;
        }

        $this->debug('Attendance already matches the assigned cutoff date; keeping the existing record');
        $this->attendance_changed = false;
        $this->applyCurrentShiftToAttendance();
        $this->curatt->save();
    }

    private function setDirectionFromPreviousPunch(int $sameDirectionSeconds): void
    {
        if ($this->isBothDirectionMachine()) {
            $this->debug('Both-direction machine: keeping punches Out within the cutoff window');
            $this->log->is_out = true;

            return;
        }

        $diffInSeconds = $this->prv_log->datetime->diffInSeconds($this->log->datetime);

        if ($sameDirectionSeconds > 0 && $diffInSeconds < $sameDirectionSeconds) {
            $this->debug('Punch is within same-direction duration; keeping previous punch direction');
            $this->log->is_out = $this->prv_log->is_out;
        } else {
            $this->debug('Toggling in/out direction within the same shift window');
            $this->log->is_out = ! $this->prv_log->is_out;
        }
    }

    private function isBothDirectionMachine(): bool
    {
        return in_array((string) $this->machine?->access_direction, ['both', '0'], true);
    }

    private function setPunchAttendanceDateFromPreviousLog(?Shift $shift): void
    {
        $attendanceDate = $this->prv_log->datetime->copy();

        if ($shift?->is_flaxible && $shift->is_night_shift) {
            $previousAttendance = $this->getPreviousAttendanceForPunch();
            if ($previousAttendance?->shift_id === $shift->id) {
                $attendanceDate = $previousAttendance->date->copy();
            }
        }

        if (
            $shift?->is_night_shift
            && $shift->in_time
            && $this->prv_log->datetime->format('H:i:s') < $shift->in_time->format('H:i:s')
        ) {
            $attendanceDate->subDay();
        }

        $this->punchAttendanceDate = $attendanceDate->format('Y-m-d');
    }

    public function retriveAttendance($curatt_params = null): void
    {
        $recheck = ($curatt_params == null) ? false : true;
        $this->curatt = $curatt_params;
        $this->debug('~~~Retriving previous attendance');

        $punchWindowAttendance = null;
        if (
            $this->curatt === null
            && $this->punchAttendanceDate !== null
            && $this->punchAttendanceDate !== $this->log->datetime->format('Y-m-d')
        ) {
            $punchWindowYear = Carbon::parse($this->punchAttendanceDate)->year;
            $punchWindowAttendance = Attendance::year($punchWindowYear)
                ->where('user_id', $this->log->user->id)
                ->where('date', $this->punchAttendanceDate)
                ->where('is_locked', false)
                ->first();

            if ($punchWindowAttendance !== null) {
                $this->debug('Using cutoff-window attendance #'.$punchWindowAttendance->id.' for '.$this->punchAttendanceDate);
                $this->curatt = $punchWindowAttendance;
                $this->attendance_date = $this->punchAttendanceDate;
                $this->f_years = $punchWindowYear;
                $this->shift = $punchWindowAttendance->shift;
                $this->previousDayLog = true;
            } else {
                $this->debug('Cutoff-window attendance not found for In punch date '.$this->punchAttendanceDate);
            }
        }

        $prvatt = null;
        if ($punchWindowAttendance === null) {
            if (is_array($this->f_years)) {
                $prvatt = $this->queryPrvAttendance($this->f_years['prv']);
            } else {
                $prvatt = $this->queryPrvAttendance($this->f_years);
            }
        }

        if ($prvatt) {
            $this->debug('Previous attendance found #'.$prvatt->id.'|'.$prvatt->date.'|'.$prvatt->shift_code.'|'.$prvatt->in_time.'|'.$prvatt->out_time);
            if ($prvatt->is_night_shift && $prvatt->shift !== null) {
                $this->debug('Previous attendance is night shift');
                // TODO: cuttoff time here from general configuration
                if ($this->log->datetime > $prvatt->datetime) {
                    $shift_in_time = Carbon::parse($prvatt->date)
                        ->setTimeFromTimeString($prvatt->shift->in_time->format('H:i:s'));
                    $shift_out_time = Carbon::parse($this->log->datetime->format('Y-m-d'))
                        ->setTimeFromTimeString($prvatt->shift->out_time->format('H:i:s'));
                } else {
                    $shift_in_time = Carbon::parse($this->log->datetime->format('Y-m-d'))
                        ->setTimeFromTimeString($prvatt->shift->in_time->format('H:i:s'));
                    $shift_out_time = Carbon::parse($this->log->datetime->format('Y-m-d'))
                        ->setTimeFromTimeString($prvatt->shift->out_time->format('H:i:s'));
                }

                if ($this->log->datetime->between($shift_in_time, $shift_out_time)) {
                    $this->debug('Current log is between shift in and shift out');
                    $this->shift = $prvatt->shift;
                    $this->attendance_date = $prvatt->date->format('Y-m-d');
                    $this->curatt = $prvatt;
                    $this->f_years = (is_array($this->f_years)) ? $this->f_years['prv'] : $this->f_years;
                    $this->previousDayLog = true;
                } else {
                    $this->debug('Current log is not between shift in and shift out');
                }
            } else {
                $this->debug('Previous attendance is not night shift');
            }
        }
        if ($this->curatt == null) {
            $this->f_years = (is_array($this->f_years)) ? $this->f_years['cur'] : $this->f_years;
            $this->curatt = $this->queryCrrAttendance($this->f_years);
        }

        if (
            ! $this->log->is_out
            && $this->log->user?->shift_type === 'auto'
            && $this->curatt?->date?->toDateString() === $this->log->datetime->toDateString()
        ) {
            $this->reconcileAutomaticShiftForCurrentPunch();
        }

        if ($this->log->is_out) {
            if ($this->curatt->out_time == null && $this->curatt->in_time == null) {
                $this->debug('In and Out is null so no need to update shift');
                $this->retriveAssignedShift();
                $this->keepAttendanceDateAfterShiftAssignment();
                if ($this->attendance_changed) {
                    $this->debug('Attendance date changed to '.$this->attendance_date.' while out punch');
                    if ($prvatt && ($prvatt->out_time == null || $prvatt->out_time->lte($this->log->datetime))) {
                        if ($this->new_att_created) {
                            $this->debug('Removing new attendance created');
                            $this->curatt->delete();
                        }
                        $this->debug('Setting previous attendance as current attendance');
                        $this->curatt = $prvatt;
                        $this->debug('Updating Out Because outtime is null or less than or equal current log time');
                        $this->curatt->out_time = $this->log->datetime;
                        $this->curatt->out_log_id = $this->log->id;
                        $this->applyCurrentShiftToAttendance();
                        $this->curatt->save();
                    } elseif ($prvatt === null) {
                        if ($this->new_att_created) {
                            $this->debug('Removing new attendance created for the original punch date');
                            $this->curatt->delete();
                        }
                        $this->f_years = Carbon::parse($this->attendance_date)->year;
                        $this->curatt = $this->queryCrrAttendance($this->f_years);
                        $this->debug('Updating Out on the reassigned attendance date');
                        $this->curatt->out_time = $this->log->datetime;
                        $this->curatt->out_log_id = $this->log->id;
                        $this->applyCurrentShiftToAttendance();
                        $this->curatt->save();
                    } else {
                        if ($this->new_att_created) {
                            $this->debug('Removing new attendance created for the original punch date');
                            $this->curatt->delete();
                        }
                        $this->debug('Keeping the later Out punch already recorded on previous attendance');
                        $this->curatt = $prvatt;
                    }
                } else {
                    $this->debug('Updating Out Because outtime is null');
                    $this->curatt->out_time = $this->log->datetime;
                    $this->curatt->out_log_id = $this->log->id;
                    $this->applyCurrentShiftToAttendance();
                    $this->curatt->save();
                }
            } elseif ($this->curatt->out_time == null || $this->curatt->out_time->lte($this->log->datetime)) {
                $this->debug('Updating Out Because outtime is null or less than or equal current log time');
                $this->curatt->out_time = $this->log->datetime;
                $this->curatt->out_log_id = $this->log->id;
                $this->curatt->save();
            } elseif ($this->curatt->in_time == null || $this->curatt->in_time->gte($this->log->datetime)) {
                $this->debug('Updating In Because intime is null or greater than or equal current log time');
                $this->retriveAssignedShift();
                if ($this->attendance_changed) {
                    $this->debug('Attendance date changed to '.$this->attendance_date.' while out punch');
                    if ($this->new_att_created) {
                        $this->debug('Removing new attendance created');
                        $this->curatt->delete();
                    }
                    if (
                        $this->curatt->out_time !== null
                        && ($this->curatt->out_time->eq($this->log->datetime)
                            || $this->curatt->out_time->lt($this->log->datetime))
                    ) {
                        $this->debug('Removing attendance that wrongly created during another punch process');
                        $this->curatt->delete();
                    } else {
                    }

                    $this->f_years = Carbon::createFromDate($this->attendance_date)->year;
                    $this->curatt = $this->queryCrrAttendance($this->f_years);
                    if (! $recheck) {
                        $this->retriveAttendance($this->curatt);

                        return;
                    } else {
                        if ($this->curatt->out_time == null || $this->curatt->out_time->lt($this->log->datetime)) {
                            $this->debug('Updating Out Because outtime is null or less than current log time');
                            $this->curatt->out_time = $this->log->datetime;
                            $this->curatt->out_log_id = $this->log->id;
                            $this->applyCurrentShiftToAttendance();
                            $this->curatt->save();
                        } else {
                            $this->curatt->in_time = $this->log->datetime;
                            $this->curatt->in_log_id = $this->log->id;
                            $this->applyCurrentShiftToAttendance();
                            $this->curatt->save();
                        }
                    }
                } else {
                    $this->curatt->in_time = $this->log->datetime;
                    $this->curatt->in_log_id = $this->log->id;
                    $this->applyCurrentShiftToAttendance();
                    $this->curatt->save();
                }
            } else {
                $this->debug('datetime is between in and out time so no need to update attendance');
            }
        } else {
            if ($this->curatt->in_time == null || $this->curatt->in_time->gte($this->log->datetime)) {
                $this->debug('Updating In Because intime is null or greater than or equal to current log time');
                $this->retriveAssignedShift();
                $this->keepAttendanceDateAfterShiftAssignment();
                if ($this->attendance_changed) {
                    $this->debug('Attendance date changed to '.$this->attendance_date.' while in punch');
                    if ($this->new_att_created) {
                        $this->debug('Removing new attendance created');
                        $this->curatt->delete();
                    } elseif ($this->curatt->out_time == null && $this->curatt->in_time == null) {
                        $this->debug('Removing Blank attendance of date '.$this->curatt->date);
                        $this->curatt->delete();
                    } elseif ($this->curatt->out_time !== null && $this->curatt->out_time->lt($this->log->datetime)) {
                        $this->debug('Removing attendance that wrongly created during out punch process');
                        $this->curatt->delete();
                    }
                    $this->f_years = Carbon::createFromDate($this->attendance_date)->year;
                    $this->curatt = $this->queryCrrAttendance($this->f_years);

                    if (! $recheck) {
                        $this->retriveAttendance($this->curatt);

                        return;
                    }
                }
                if ($this->curatt->out_time == null || $this->curatt->out_time->gt($this->log->datetime)) {
                    $this->curatt->in_time = $this->log->datetime;
                    $this->curatt->in_log_id = $this->log->id;
                    $this->applyCurrentShiftToAttendance();
                    $this->curatt->save();
                } else {
                    $this->debug('Updating Out Because outtime less then or equal current log time');
                    $this->curatt->in_time = $this->log->datetime;
                    $this->curatt->in_log_id = $this->log->id;
                    $this->curatt->out_time = null;
                    $this->curatt->out_log_id = null;
                    $this->applyCurrentShiftToAttendance();
                    $this->curatt->save();
                }
            } elseif ($this->curatt->out_time == null || $this->curatt->out_time->lte($this->log->datetime)) {
                // Ignore out_time if punch type is IN
                if ($this->log->is_out == false && GeneralConfiguration::where('key', 'process_another_in_punch')->first() && GeneralConfiguration::where('key', 'process_another_in_punch')->where('value', false)->first()) {
                    $this->debug('ignore this punch because process another in punch is false');
                } else {
                    $this->debug('Updating Out Because outtime is null or less than current log time');
                    $this->curatt->out_time = $this->log->datetime;
                    $this->curatt->out_log_id = $this->log->id;
                    $this->curatt->save();
                }
            } else {
                $this->debug('datetime is between in and out time so no need to update attendance');
            }
        }
        $this->shift ??= $this->curatt->shift;

        $this->syncWeekOffFlagFromMuster();
        $this->syncHolidayFlagFromList();

        $shift_muster = ShiftMuster::where('user_id', $this->log->user->id)->where('is_locked', false)->where('date', $this->log->datetime->format('Y-m-d'))->first();
        if ($shift_muster && ($this->shift !== null || $this->log->user->shift_type == 'auto')) {
            $shift_muster->calculated_shift = $this->shift?->id;
            $shift_muster->is_calculated = true;
            $shift_muster->save();
        }

        $leave_application = $this->approvedLeaveApplicationForDate($this->log->datetime->toDateString());

        $coff = Coff::where('user_id', $this->log->user->id)
            ->where('from_date', '<=', $this->log->datetime->format('Y-m-d'))
            ->where('to_date', '>=', $this->log->datetime->format('Y-m-d'))
            ->first();
        $coffApplication = $coff === null
            ? $this->approvedCoffApplicationForDate($this->log->datetime->toDateString())
            : null;
        $coffIsHalfDay = $coff?->only_a_half_day ?? $coffApplication?->is_half_day ?? false;
        $coffIsSecondHalf = $coff?->is_this_second_half ?? $coffApplication?->is_second_half ?? false;
        $coffIsFirstHalf = $coff?->is_first_half ?? $coffApplication?->is_first_half ?? false;
        $coffFromDate = $coff?->from_date ?? $coffApplication?->coff_from_date;
        $coffToDate = $coff?->to_date ?? $coffApplication?->coff_to_date;
        $isCoffApplicationHalfDate = $coffApplication !== null
            && $this->coffApplicationOffHalfForDate($coffApplication, $this->log->datetime->toDateString()) !== null;

        if ($leave_application != null) {
            $leaveStatusCode = $this->leaveApplicationHalfStatusCode(
                $leave_application,
                $this->log->datetime->toDateString(),
            );
            if ($leaveStatusCode !== null) {
                $statusMaster = StatusMaster::where('code', $leaveStatusCode)->firstOrFail();
                $this->curatt->status_master_id = $statusMaster->id;
                $this->curatt->save();
                $this->updateStatusMuster($leaveStatusCode, 0.5);
                $this->debug('Resolved approved half-leave status as '.$leaveStatusCode.' from worked shift-half time');
            }
        } elseif ($coff !== null || $coffApplication !== null) {
            if ($coffIsHalfDay) {
                if ($coffIsSecondHalf) {
                    if ($this->log->user->category->single_punch_allowed_present && $this->curatt->in_time) {
                        $this->debug('Single Punch Allowed Present For Coff Second Half');
                        $this->curatt->status_master_id = StatusMaster::where('code', 'PCO')->first()->id;
                        $this->curatt->save();

                        $this->updateStatusMuster('PCO', 1);
                    } else {
                        if ($this->curatt->in_time && $this->curatt->out_time) {
                            $this->curatt->status_master_id = StatusMaster::where('code', 'PCO')->first()->id;
                            $this->curatt->save();

                            $this->updateStatusMuster('PCO', 1);
                        } else {
                            $this->debug('Second Half In or Out Punch Missing');
                            $this->curatt->status_master_id = StatusMaster::where('code', 'ACO')->first()->id;
                            $this->curatt->save();

                            $this->updateStatusMuster('ACO', 0.5);
                        }
                    }
                } else {
                    if ($this->log->user->category->single_punch_allowed_present && $this->curatt->in_time) {
                        $this->debug('Single Punch Allowed Present For Coff First Half');
                        $this->curatt->status_master_id = StatusMaster::where('code', 'COP')->first()->id;
                        $this->curatt->save();

                        $this->updateStatusMuster('COP', 1);
                    } else {
                        if ($this->curatt->in_time && $this->curatt->out_time) {
                            $this->curatt->status_master_id = StatusMaster::where('code', 'COP')->first()->id;
                            $this->curatt->save();

                            $this->updateStatusMuster('COP', 1);
                        } else {
                            $this->debug('Second Half In or Out Punch Missing');
                            $this->curatt->status_master_id = StatusMaster::where('code', 'COA')->first()->id;
                            $this->curatt->save();

                            $this->updateStatusMuster('COA', 0.5);
                        }
                    }
                }
            } elseif ($this->log->datetime->format('Y-m-d') == Carbon::parse($coffFromDate)->format('Y-m-d') && $coffIsSecondHalf) {
                if ($this->log->user->category->single_punch_allowed_present && $this->curatt->in_time) {
                    $this->debug('Single Punch Allowed For Second Half Coff');
                    $this->curatt->status_master_id = StatusMaster::where('code', 'PCO')->first()->id;
                    $this->curatt->save();

                    $this->updateStatusMuster('PCO', 1);
                } else {
                    if ($this->curatt->in_time && $this->curatt->out_time) {
                        $this->curatt->status_master_id = StatusMaster::where('code', 'PCO')->first()->id;
                        $this->curatt->save();

                        $this->updateStatusMuster('PCO', 1);
                    } else {
                        $this->curatt->status_master_id = StatusMaster::where('code', 'ACO')->first()->id;
                        $this->curatt->save();

                        $this->updateStatusMuster('ACO', 0.5);
                    }
                }
            } elseif ($this->log->datetime->format('Y-m-d') == Carbon::parse($coffToDate)->format('Y-m-d') && $coffIsFirstHalf) {
                if ($this->log->user->category->single_punch_allowed_present && $this->curatt->in_time) {
                    $this->debug('Single Punch Allowed For First Half Coff');
                    $this->curatt->status_master_id = StatusMaster::where('code', 'COP')->first()->id;
                    $this->curatt->save();

                    $this->updateStatusMuster('COP', 1);
                } else {
                    if ($this->curatt->in_time && $this->curatt->out_time) {
                        $this->curatt->status_master_id = StatusMaster::where('code', 'COP')->first()->id;
                        $this->curatt->save();

                        $this->updateStatusMuster('COP', 1);
                    } else {
                        $this->curatt->status_master_id = StatusMaster::where('code', 'COA')->first()->id;
                        $this->curatt->save();

                        $this->updateStatusMuster('COA', 0.5);
                    }
                }
            } else {
                if ($this->log->user->category->single_punch_allowed_present && $this->curatt->in_time) {
                    $this->debug('Single Punch Allowed For Coff');
                    $this->curatt->status_master_id = StatusMaster::where('code', 'PCO')->first()->id;
                    $this->curatt->save();

                    $this->updateStatusMuster('PCO', 0.5, true);
                } else {
                    if ($this->curatt->in_time && $this->curatt->out_time && $this->curatt->in_time->format('H:i') >= $this->curatt->shift->in_time->format('H:i') && $this->curatt->out_time->format('H:i') <= $this->curatt->shift->first_half_end_time->format('H:i')) {
                        $this->curatt->status_master_id = StatusMaster::where('code', 'PCO')->first()->id;
                        $this->curatt->save();

                        $this->updateStatusMuster('PCO', 0.5, true);
                    } elseif ($this->curatt->in_time && $this->curatt->out_time && $this->curatt->in_time->format('H:i') >= $this->curatt->shift->second_half_start_time->format('H:i') && $this->curatt->out_time->format('H:i') <= $this->curatt->shift->out_time->format('H:i')) {
                        $this->curatt->status_master_id = StatusMaster::where('code', 'COP')->first()->id;
                        $this->curatt->save();

                        $this->updateStatusMuster('COP', 0.5, true);
                    } else {
                        $this->debug('Second Half In or Out Punch Missing');
                    }
                }
            }
        } else {
            if ($this->log->user->category->single_punch_allowed_present != null && $this->log->user->category->single_punch_allowed_present == 'true' && $this->curatt->in_time) {
                $this->debug('Single Punch Allowed');
                $startedAt = microtime(true);
                $statusCode = $this->presentStatusCode();
                $this->debugIfSlow('Resolving single-punch attendance status', $startedAt);

                $startedAt = microtime(true);
                $statusMaster = StatusMaster::where('code', $statusCode)->firstOrFail();
                $this->debugIfSlow('Loading single-punch status master', $startedAt);

                $this->curatt->status_master_id = $statusMaster->id;
                $startedAt = microtime(true);
                $this->curatt->save();
                $this->debugIfSlow('Saving single-punch attendance status', $startedAt);

                $startedAt = microtime(true);
                StatusMuster::where('user_id', $this->log->user->id)
                    ->where('is_locked', false)
                    ->where('date', $this->log->datetime->format('Y-m-d'))
                    ->update([
                        'status_master_id' => $statusMaster->id,
                        'day_count' => 1.0,
                    ]);
                $this->debugIfSlow('Updating single-punch status muster', $startedAt);
            } else {
                if ($this->curatt->in_time && $this->curatt->out_time == null) {
                    $this->debug('User in time get and out time null');
                    $this->curatt->status_master_id = StatusMaster::where('code', 'PA')->first()->id;
                    $this->curatt->save();

                    StatusMuster::where('user_id', $this->log->user->id)
                        ->where('is_locked', false)
                        ->where('date', $this->log->datetime->format('Y-m-d'))
                        ->update([
                            'status_master_id' => StatusMaster::where('code', 'PA')->first()->id,
                            'day_count' => 0.5,
                        ]);
                } elseif ($this->curatt->in_time == null && $this->curatt->out_time) {
                    $this->debug('User in time null and out time get');
                    $this->debug('Resolving attendance status AP for an Out punch without an In punch');
                    $this->curatt->status_master_id = StatusMaster::where('code', 'AP')->first()->id;
                    $this->curatt->save();

                    StatusMuster::where('user_id', $this->log->user->id)
                        ->where('is_locked', false)
                        ->where('date', $this->log->datetime->format('Y-m-d'))
                        ->update([
                            'status_master_id' => StatusMaster::where('code', 'AP')->first()->id,
                            'day_count' => 0.5,
                        ]);
                    $this->debug('Resolved attendance status AP for an Out punch without an In punch');
                } elseif ($this->curatt->in_time && $this->curatt->out_time) {
                    $this->debug('User in time get and out time get');
                    $statusMaster = StatusMaster::where('code', $this->presentStatusCode())->firstOrFail();
                    $this->curatt->status_master_id = $statusMaster->id;
                    $this->curatt->save();

                    StatusMuster::where('user_id', $this->log->user->id)
                        ->where('is_locked', false)
                        ->where('date', $this->log->datetime->format('Y-m-d'))
                        ->update([
                            'status_master_id' => $statusMaster->id,
                            'day_count' => 1.0,
                        ]);
                } else {
                    $this->debug('User in time and out time null');
                    $this->curatt->status_master_id = StatusMaster::where('code', 'AA')->first()->id;
                    $this->curatt->save();

                    StatusMuster::where('user_id', $this->log->user->id)
                        ->where('is_locked', false)
                        ->where('date', $this->log->datetime->format('Y-m-d'))
                        ->update([
                            'status_master_id' => StatusMaster::where('code', 'AA')->first()->id,
                            'day_count' => 0.0,
                        ]);
                }
            }
        }

        $startedAt = microtime(true);
        if ($this->log->is_manual) {
            $this->curatt->is_manual = true;
            $this->curatt->save();
        } else {
            $this->curatt->is_manual = false;
            $this->curatt->save();
        }
        $this->debugIfSlow('Saving manual punch flag', $startedAt);

        // Handle cutoff time logic
        $startedAt = microtime(true);
        $this->handleCutoffTime();
        $this->debugIfSlow('Handling attendance cutoff', $startedAt);
        $startedAt = microtime(true);
        $this->applyFlexibleShiftTimesToAttendance();
        $this->debugIfSlow('Applying flexible shift times', $startedAt);
    }

    private function debugIfSlow(string $operation, float $startedAt): void
    {
        $durationMs = (microtime(true) - $startedAt) * 1000;
        if ($durationMs >= 1000) {
            $this->debug($operation.' took '.(int) round($durationMs).' ms');
        }
    }

    private function updateStatusMuster(string $statusCode, ?float $dayCount = null, bool $incrementDayCount = false): void
    {
        $statusMaster = StatusMaster::where('code', $statusCode)->first();
        $statusMuster = StatusMuster::where('user_id', $this->log->user->id)
            ->where('is_locked', false)
            ->where('date', $this->log->datetime->toDateString())
            ->first();

        if ($statusMuster === null) {
            $this->debug('Skipping status muster update because no unlocked muster exists for '.$this->log->datetime->format('Y-m-d'));

            return;
        }

        if ($statusMaster === null) {
            $this->debug('Skipping status muster update because status '.$statusCode.' was not found');

            return;
        }

        if ($incrementDayCount && $statusMuster->status_master_id !== $statusMaster->id) {
            $statusMuster->day_count += $dayCount ?? 0;
        } elseif ($dayCount !== null && ! $incrementDayCount) {
            $statusMuster->day_count = $dayCount;
        }

        $statusMuster->status_master_id = $statusMaster->id;
        $statusMuster->save();
    }

    private function presentStatusCode(): string
    {
        if (
            (bool) ($this->curatt?->is_over_time)
            || (int) ($this->curatt?->total_overtime_minutes ?? 0) > 0
        ) {
            return 'PPO';
        }

        if ((bool) ($this->curatt?->is_holiday)) {
            return 'WHP';
        }

        $weekOffType = $this->currentWeekOffType();
        if ($weekOffType === 2) {
            return 'WOP';
        }

        if ($weekOffType === 3) {
            return 'PWO';
        }

        $date = $this->curatt?->date?->toDateString() ?? $this->log->datetime?->toDateString();
        if ($date !== null) {
            $leaveApplication = $this->approvedLeaveApplicationForDate($date);
            if ($leaveApplication !== null) {
                $leaveStatusCode = $this->leaveApplicationHalfStatusCode($leaveApplication, $date);
                if ($leaveStatusCode !== null) {
                    return $leaveStatusCode;
                }
            }

            $coffApplication = $this->approvedCoffApplicationForDate($date);
            if ($coffApplication !== null) {
                return $this->coffApplicationPunchStatusCode($coffApplication, $date);
            }
        }

        return (bool) ($this->curatt?->is_weekoff) ? 'WOP' : 'PP';
    }

    private function syncWeekOffFlagFromMuster(): void
    {
        if ($this->curatt === null) {
            return;
        }

        $this->weekOffType = $this->currentWeekOffType();
        $isWeekOff = $this->weekOffType !== null;

        $wasWeekOff = (bool) $this->curatt->is_weekoff;
        $isHalfWeekOff = in_array($this->weekOffType, [2, 3], true);
        $targetHalfDay = $isWeekOff || $wasWeekOff
            ? $isHalfWeekOff
            : (bool) $this->curatt->is_half_day;
        $attendanceChanged = (bool) $this->curatt->is_weekoff !== $isWeekOff
            || (bool) $this->curatt->is_half_day !== $targetHalfDay;

        if (! $attendanceChanged) {
            return;
        }

        $this->curatt->is_weekoff = $isWeekOff;
        $this->curatt->is_half_day = $targetHalfDay;
        if ($isHalfWeekOff) {
            $hasPunches = $this->curatt->in_time !== null || $this->curatt->out_time !== null;
            $statusCode = $hasPunches
            ? $this->presentStatusCode()
            : ($this->weekOffType === 3 ? 'AWO' : 'WOA');
            $this->curatt->status_master_id = StatusMaster::where('code', $statusCode)->firstOrFail()->id;
        }
        $this->curatt->save();
        $this->debug($isHalfWeekOff
            ? 'Marked attendance as a half-day week off from the active week-off muster'
            : ($isWeekOff
            ? 'Marked attendance as week off from the active week-off muster'
            : 'Cleared attendance week-off flag because no active week-off muster exists'));
    }

    private function currentWeekOffType(): ?int
    {
        if ($this->weekOffType !== null) {
            return $this->weekOffType;
        }

        if ($this->curatt === null) {
            return null;
        }

        $weekOffType = WeekOffMuster::query()
            ->where('user_id', $this->curatt->user_id)
            ->whereDate('date', $this->curatt->date)
            ->where('is_locked', false)
            ->whereIn('wo_type', [1, 2, 3])
            ->value('wo_type');

        $this->weekOffType = $weekOffType === null ? null : (int) $weekOffType;

        return $this->weekOffType;
    }

    private function attendanceDayCount(): float
    {
        return (
            $this->curatt->is_weekoff
            && in_array($this->currentWeekOffType(), [2, 3], true)
        ) || $this->curatt->is_half_day
            ? 0.5
            : 1.0;
    }

    private function syncHolidayFlagFromList(): void
    {
        if ($this->curatt === null || $this->log->user === null) {
            return;
        }

        $locationIds = array_map('intval', (array) $this->log->user->location_id);
        $categoryIds = array_map('intval', (array) $this->log->user->category_id);

        $isHoliday = $locationIds !== []
            && $categoryIds !== []
            && Holiday::query()
                ->whereDate('date', $this->curatt->date)
                ->whereHas('locations', fn ($query) => $query->whereIn('locations.id', $locationIds))
                ->whereHas('categories', fn ($query) => $query->whereIn('categories.id', $categoryIds))
                ->exists();

        if ((bool) $this->curatt->is_holiday !== $isHoliday) {
            $this->curatt->is_holiday = $isHoliday;
            $this->curatt->save();
            $this->debug($isHoliday
                ? 'Marked attendance as holiday from the employee holiday list'
                : 'Cleared attendance holiday flag because no applicable holiday exists');
        }
    }

    private function approvedLeaveApplicationForDate(string $date): ?LeaveApplication
    {
        if ($this->log->user === null) {
            return null;
        }

        if (array_key_exists($date, $this->approvedLeaveApplicationsByDate)) {
            return $this->approvedLeaveApplicationsByDate[$date];
        }

        $applications = LeaveApplication::query()
            ->whereHas('users', fn ($query) => $query->whereKey($this->log->user->id))
            ->whereDate('from_date', '<=', $date)
            ->whereDate('to_date', '>=', $date)
            ->with(['approval_statuses', 'leave_type'])
            ->get();

        foreach ($applications as $application) {
            if ($application->overallApprovalStatus() === 'approved') {
                return $this->approvedLeaveApplicationsByDate[$date] = $application;
            }
        }

        return $this->approvedLeaveApplicationsByDate[$date] = null;
    }

    private function approvedCoffApplicationForDate(string $date): ?CoffApplication
    {
        if ($this->log->user === null) {
            return null;
        }

        if (array_key_exists($date, $this->approvedCoffApplicationsByDate)) {
            return $this->approvedCoffApplicationsByDate[$date];
        }

        return $this->approvedCoffApplicationsByDate[$date] = CoffApplication::query()
            ->where('user_id', $this->log->user->id)
            ->where('status', 'approved')
            ->whereDate('coff_from_date', '<=', $date)
            ->whereDate('coff_to_date', '>=', $date)
            ->first();
    }

    private function coffApplicationOffHalfForDate(CoffApplication $application, string $date): ?string
    {
        if ($application->is_half_day) {
            if ($application->is_first_half) {
                return 'first';
            }

            return $application->is_second_half ? 'second' : null;
        }

        if (
            $application->is_second_half
            && $application->coff_from_date->toDateString() === $date
        ) {
            return 'second';
        }

        if (
            $application->is_first_half
            && $application->coff_to_date->toDateString() === $date
        ) {
            return 'first';
        }

        return null;
    }

    private function coffApplicationPunchStatusCode(CoffApplication $application, string $date): string
    {
        $coffHalf = $this->coffApplicationOffHalfForDate($application, $date);
        if ($coffHalf === null) {
            return 'PCO';
        }

        $workHalfComplete = $this->workHalfIsComplete($coffHalf);

        return match ([$coffHalf, $workHalfComplete]) {
            ['first', true] => 'COP',
            ['first', false] => 'COA',
            ['second', true] => 'PCO',
            ['second', false] => 'ACO',
        };
    }

    private function syncApprovedCoffApplicationStatus(): void
    {
        if ($this->curatt === null) {
            return;
        }

        $date = $this->curatt->date->toDateString();
        $application = $this->approvedCoffApplicationForDate($date);
        if (
            $application === null
            || $this->coffApplicationOffHalfForDate($application, $date) === null
        ) {
            return;
        }

        $statusCode = $this->coffApplicationPunchStatusCode($application, $date);
        $statusMaster = StatusMaster::where('code', $statusCode)->firstOrFail();
        $this->curatt->status_master_id = $statusMaster->id;
        $this->curatt->save();
        $this->updateStatusMuster(
            $statusCode,
            in_array($statusCode, ['PCO', 'COP'], true) ? 1.0 : 0.5,
        );
        $this->debug('Resolved approved COFF status as '.$statusCode.' from worked shift-half time');
    }

    private function leaveApplicationHalfStatusCode(LeaveApplication $application, string $date): ?string
    {
        $leaveType = $application->leave_type;
        if ($leaveType === null) {
            throw new \RuntimeException('Approved leave application #'.$application->id.' has no leave type.');
        }

        $leaveCode = $leaveType->code;
        if (
            $application->is_only_half
            && $application->from_date->toDateString() === $date
        ) {
            return $this->workHalfIsComplete('second')
                ? $leaveCode.'P'
                : $leaveCode.'A';
        }

        if (
            $application->is_second_half
            && $application->from_date->toDateString() === $date
        ) {
            return $this->workHalfIsComplete('second')
                ? 'P'.$leaveCode
                : 'A'.$leaveCode;
        }

        if (
            $application->is_first_half
            && $application->to_date->toDateString() === $date
        ) {
            return $this->workHalfIsComplete('first')
                ? $leaveCode.'P'
                : $leaveCode.'A';
        }

        if (
            ! $application->is_only_half
            && ! $application->is_second_half
            && ! $application->is_first_half
            && $application->from_date->toDateString() <= $date
            && $application->to_date->toDateString() >= $date
        ) {
            $firstHalfWorked = $this->workHalfIsComplete('second');
            $secondHalfWorked = $this->workHalfIsComplete('first');

            if ($firstHalfWorked && $secondHalfWorked) {
                return 'PP';
            }

            if ($firstHalfWorked) {
                return 'P'.$leaveCode;
            }

            if ($secondHalfWorked) {
                return $leaveCode.'P';
            }

            return $leaveCode;
        }

        return null;
    }

    private function syncApprovedLeaveApplicationStatus(): void
    {
        if ($this->curatt === null) {
            return;
        }

        $date = $this->curatt->date->toDateString();
        $application = $this->approvedLeaveApplicationForDate($date);
        if ($application === null) {
            return;
        }

        $statusCode = $this->leaveApplicationHalfStatusCode($application, $date);
        if ($statusCode === null) {
            return;
        }

        $statusMaster = StatusMaster::where('code', $statusCode)->firstOrFail();
        $this->curatt->status_master_id = $statusMaster->id;
        $this->curatt->save();
        $dayCount = in_array($statusCode, ['P'.$application->leave_type->code, $application->leave_type->code.'P'], true)
            ? 0.5
            : ($statusCode === 'PP' ? 1.0 : 1.0);
        $this->updateStatusMuster($statusCode, $dayCount);

        if (
            ! $application->is_only_half
            && ! $application->is_second_half
            && ! $application->is_first_half
        ) {
            $this->syncFullLeavePunchCredit($application, $date);
        }

        $this->debug('Resolved approved leave status as '.$statusCode.' from worked shift-half time');
    }

    private function syncFullLeavePunchCredit(LeaveApplication $application, string $date): void
    {
        if ($this->log->user === null) {
            return;
        }

        if ($this->workHalfIsComplete('second')) {
            GeneralHelper::creditLeaveApplicationForWorkedHalf(
                $application,
                (int) $this->log->user->id,
                $date,
                'first',
            );
        }

        if ($this->workHalfIsComplete('first')) {
            GeneralHelper::creditLeaveApplicationForWorkedHalf(
                $application,
                (int) $this->log->user->id,
                $date,
                'second',
            );
        }
    }

    private function workHalfIsComplete(string $offHalf): bool
    {
        $inTime = $this->curatt?->in_time ? Carbon::parse($this->curatt->in_time) : null;
        $outTime = $this->curatt?->out_time ? Carbon::parse($this->curatt->out_time) : null;
        $periods = $this->assignedShiftHalfPeriods();
        if (
            $inTime === null
            || $outTime === null
            || ! $outTime->greaterThan($inTime)
            || $periods === null
        ) {
            return false;
        }

        $workPeriod = $offHalf === 'first' ? $periods['second'] : $periods['first'];
        $workedMinutes = $this->workedMinutesWithin($inTime, $outTime, $workPeriod);
        $periodMinutes = (int) $workPeriod[0]->diffInMinutes($workPeriod[1]);
        $requiredMinutes = $periodMinutes;
        if ($this->log->user?->category?->ignore_break_in_attendance) {
            $requiredMinutes -= $this->breakMinutesToDeduct($workPeriod[0], $workPeriod[1]);
        }

        return $workedMinutes >= max(0, $requiredMinutes);
    }

    public function applyApprovedOutDutyAttendanceStatus(): void
    {
        if ($this->curatt === null || $this->curatt->is_locked) {
            return;
        }

        $shiftPeriods = $this->assignedShiftHalfPeriods();
        if ($shiftPeriods === null) {
            return;
        }

        $outDutyPeriods = OutDutyApplication::query()
            ->where('od_start_date_time', '<', $shiftPeriods['second'][1])
            ->where('od_end_date_time', '>', $shiftPeriods['first'][0])
            ->whereHas('Users', fn (Builder $query) => $query->whereKey($this->log->user_id))
            ->whereHas('approval_statuses', static fn (Builder $query) => $query->where('approval_status', 'approved'))
            ->whereDoesntHave('approval_statuses', static fn (Builder $query) => $query->where('approval_status', '!=', 'approved'))
            ->get(['od_start_date_time', 'od_end_date_time'])
            ->map(static fn (OutDutyApplication $application): array => [
                Carbon::parse($application->od_start_date_time),
                Carbon::parse($application->od_end_date_time),
            ])
            ->all();

        if ($outDutyPeriods === []) {
            return;
        }

        $resolvedStatus = app(OutDutyAttendanceStatusResolver::class)->resolve(
            $shiftPeriods,
            $outDutyPeriods,
            $this->workHalfIsComplete('second'),
            $this->workHalfIsComplete('first'),
        );
        if ($resolvedStatus === null) {
            return;
        }

        $statusMaster = StatusMaster::where('code', $resolvedStatus['code'])->firstOrFail();
        $this->curatt->status_master_id = $statusMaster->id;
        $this->curatt->is_half_day = $resolvedStatus['is_half_day'];
        $this->curatt->is_absent = $resolvedStatus['is_absent'];
        $this->curatt->save();
        $this->updateStatusMuster($resolvedStatus['code'], $resolvedStatus['day_count']);

        if (! $resolvedStatus['is_absent']) {
            $this->curatt->process_tags()
                ->whereIn('name', [
                    'Half Day | Is First Half',
                    'Half Day | Is Second Half',
                    'Half Day',
                    'Absent',
                ])
                ->delete();
        }

        $this->debug('Resolved approved out-duty attendance status as '.$resolvedStatus['code']);
    }

    /**
     * @return array{first: array{0: Carbon, 1: Carbon}, second: array{0: Carbon, 1: Carbon}}|null
     */
    private function assignedShiftHalfPeriods(): ?array
    {
        $shift = $this->curatt?->shift;
        if (
            $shift === null
            || $this->curatt->shift_in_time === null
            || $this->curatt->shift_out_time === null
            || $shift->first_half_end_time === null
            || $shift->second_half_start_time === null
        ) {
            return null;
        }

        $shiftInTime = Carbon::parse($this->curatt->shift_in_time);
        $shiftOutTime = Carbon::parse($this->curatt->shift_out_time);
        if ($this->curatt->is_night_shift && $shiftOutTime->lessThanOrEqualTo($shiftInTime)) {
            $shiftOutTime->addDay();
        }

        $shiftBoundary = static function ($time) use ($shiftInTime): Carbon {
            $boundary = Carbon::parse($time)
                ->setDate($shiftInTime->year, $shiftInTime->month, $shiftInTime->day);
            if ($boundary->lessThanOrEqualTo($shiftInTime)) {
                $boundary->addDay();
            }

            return $boundary;
        };
        $firstHalfEnd = $shiftBoundary($shift->first_half_end_time);
        $secondHalfStart = $shiftBoundary($shift->second_half_start_time);
        if (
            ! $firstHalfEnd->greaterThan($shiftInTime)
            || ! $firstHalfEnd->lessThan($shiftOutTime)
            || ! $secondHalfStart->greaterThan($firstHalfEnd)
            || ! $secondHalfStart->lessThan($shiftOutTime)
        ) {
            return null;
        }

        return [
            'first' => [$shiftInTime, $firstHalfEnd],
            'second' => [$secondHalfStart, $shiftOutTime],
        ];
    }

    private function applyCurrentShiftToAttendance(): void
    {
        $shiftInTime = $this->shift?->in_time;
        $shiftOutTime = $this->shift?->out_time;

        $this->curatt->shift_id = $this->shift?->id;
        $this->curatt->shift_code = $this->shift?->code;
        $this->curatt->is_night_shift = $this->shift?->is_night_shift ?? false;
        $this->curatt->shift_in_time = $shiftInTime
            ? Carbon::createFromDate($this->attendance_date)->setTimeFromTimeString($shiftInTime->toTimeString())
            : null;
        $this->curatt->shift_out_time = $shiftOutTime
            ? Carbon::createFromDate($this->attendance_date)->setTimeFromTimeString($shiftOutTime->toTimeString())
            : null;

        $this->normalizeNightShiftEndTime();
    }

    private function isFlexibleShift(): bool
    {
        return (bool) ($this->curatt?->shift?->is_flaxible ?? $this->shift?->is_flaxible ?? false);
    }

    private function applyFlexibleShiftTimesToAttendance(): void
    {
        if ($this->curatt === null || ! $this->isFlexibleShift()) {
            return;
        }

        $inTime = $this->curatt->in_time ? Carbon::parse($this->curatt->in_time) : null;
        $outTime = $this->curatt->out_time ? Carbon::parse($this->curatt->out_time) : null;
        $firstPunch = $inTime === null || ($outTime !== null && $outTime->lessThan($inTime))
            ? $outTime
            : $inTime;
        $lastPunch = $outTime === null || ($inTime !== null && $inTime->greaterThan($outTime))
            ? $inTime
            : $outTime;

        if ($firstPunch === null || $lastPunch === null) {
            return;
        }

        $currentShiftInTime = $this->curatt->shift_in_time ? Carbon::parse($this->curatt->shift_in_time) : null;
        $currentShiftOutTime = $this->curatt->shift_out_time ? Carbon::parse($this->curatt->shift_out_time) : null;

        if (
            $currentShiftInTime?->equalTo($firstPunch)
            && $currentShiftOutTime?->equalTo($lastPunch)
        ) {
            return;
        }

        $this->curatt->shift_in_time = $firstPunch;
        $this->curatt->shift_out_time = $lastPunch;
        $this->curatt->save();
        $this->debug('Flexible shift boundaries set to first and last attendance punches');
    }

    private function normalizeNightShiftEndTime(): bool
    {
        if (
            ! $this->curatt->is_night_shift
            || $this->curatt->shift_in_time === null
            || $this->curatt->shift_out_time === null
        ) {
            return false;
        }

        $shiftInTime = Carbon::parse($this->curatt->shift_in_time);
        $shiftOutTime = Carbon::parse($this->curatt->shift_out_time);

        if ($shiftOutTime->greaterThan($shiftInTime)) {
            return false;
        }

        $this->curatt->shift_out_time = $shiftOutTime->addDay();
        $this->debug('Moved night shift end time to the following calendar day');

        return true;
    }

    public function handleCutoffTime()
    {
        if ($this->log->is_out) {
            if ($this->punchAttendanceDate !== null) {
                $attendanceYear = Carbon::parse($this->punchAttendanceDate)->year;
                $previousAttendance = Attendance::year($attendanceYear)
                    ->where('user_id', $this->log->user->id)
                    ->where('date', $this->punchAttendanceDate)
                    ->where('is_locked', false)
                    ->first();

                if ($previousAttendance !== null) {
                    if (
                        $this->curatt !== null
                        && $this->curatt->id !== $previousAttendance->id
                        && $this->curatt->date->format('Y-m-d') === $this->log->datetime->format('Y-m-d')
                    ) {
                        $this->curatt->delete();
                    }

                    $this->curatt = $previousAttendance;
                    $this->curatt->out_time = $this->log->datetime;
                    $this->curatt->out_log_id = $this->log->id;
                    $this->curatt->save();
                    $this->debug('Current Out punch attached to attendance date '.$this->punchAttendanceDate);
                } else {
                    $this->debug('Attendance for punch window date '.$this->punchAttendanceDate.' was not found');
                }

                return;
            }

            if ($this->assignedShiftOverridesPunchCutoff) {
                $this->debug('Keeping Out punch on its assigned shift date instead of reusing the previous cutoff attendance');

                return;
            }

            // Get previous day's attendance
            $prev_att = $this->queryPrvAttendance($this->f_years);

            if ($prev_att && $prev_att->shift != null && $prev_att->shift != null) {
                $shiftCutoffSeconds = $this->getDurationSeconds($prev_att->shift->getRawOriginal('cutoff_time'), 'shift cutoff');
                $cutoffWindow = $prev_att->shift->set_cutoff && $shiftCutoffSeconds > 0
                    ? $this->getAttendanceCutoffWindow($prev_att, $shiftCutoffSeconds)
                    : null;
                if ($cutoffWindow !== null) {

                    if (
                        $this->log->is_out &&
                        $this->log->datetime->between($cutoffWindow['start'], $cutoffWindow['end'])
                    ) {

                        // Delete any attendance created for current day
                        if ($this->curatt && $this->curatt->date->format('Y-m-d') == $this->log->datetime->format('Y-m-d')) {
                            $this->curatt->delete();
                        }

                        // Update previous day's attendance with current out punch
                        $this->curatt = $prev_att;
                        $this->curatt->out_time = $this->log->datetime;
                        $this->curatt->save();
                    }
                } else {
                    $shift_start = $prev_att->shift->is_flaxible
                        ? ($prev_att->shift_in_time ? Carbon::parse($prev_att->shift_in_time) : null)
                        : Carbon::parse($prev_att->date)
                            ->setTimeFromTimeString($prev_att->shift->in_time->format('H:i:s'));

                    $maxGapSeconds = $this->getConfiguredDurationSeconds('max_gap_btwn_prv_in_and_curtt_out');
                    if ($maxGapSeconds > 0 && $shift_start !== null) {
                        $shift_cutoff_time = Carbon::parse($prev_att->date)
                            ->setTimeFromTimeString($prev_att->shift->in_time->format('H:i:s'))
                            ->addSeconds($maxGapSeconds);

                        // Check if current punch is between shift start and cutoff time
                        if (
                            $this->log->is_out &&
                            $this->log->datetime->between($shift_start, $shift_cutoff_time)
                        ) {
                            // Delete any attendance created for current day
                            if ($this->curatt && $this->curatt->date->format('Y-m-d') == $this->log->datetime->format('Y-m-d')) {
                                $this->curatt->delete();
                            }
                            // Update previous day's attendance with current out punch
                            $this->curatt = $prev_att;
                            $this->curatt->out_time = $this->log->datetime;
                            $this->curatt->save();
                        }
                    }
                }
            }
        }
    }

    public function queryPrvAttendance($year)
    {
        return Attendance::year($year)->where('user_id', $this->log->user->id)
            ->where('date', $this->log->datetime->copy()->subDays()->format('Y-m-d'))
            ->where('is_locked', false)
            ->orderBy('date', 'desc')
            ->limit(1)
            ->first();
    }

    public function queryCrrAttendance($year)
    {
        $att = Attendance::year($year)
            ->where('user_id', $this->log->user->id)
            ->where('date', $this->attendance_date)
            ->where('is_locked', false)
            ->orderBy('date', 'desc')
            ->limit(1)
            ->first();
        if ($att == null) {
            $this->new_att_created = true;
            $this->debug('Creating new attendance because no attendance found for date '.$this->attendance_date);
            $att = Attendance::year($year)->updateOrCreate([
                'user_id' => $this->log->user->id,
                'date' => $this->attendance_date,
                'is_locked' => false,
            ], [
                'area_id' => $this->area?->id,
            ]);
        }

        return $att;
    }

    public function retriveAssignedShift(): void
    {
        $this->debug('~~~Retriving assigned shift');
        $automaticShiftMatched = false;
        if ($this->punchAttendanceDate !== null && $this->curatt === null) {
            $this->attendance_date = $this->log->datetime->format('Y-m-d');
            $this->attendance_changed = false;
            $this->f_years = $this->log->datetime->year;
        }

        $this->shift = null;
        $shiftMusters = ShiftMuster::where('user_id', $this->log->user->id)
            ->where('is_locked', false)
            ->where('date', $this->log->datetime->format('Y-m-d'))
            ->get();

        foreach ($shiftMusters as $shiftMuster) {
            $shifts = Shift::whereIn('id', $shiftMuster->shift ?? [])->get();

            if (! $shiftMuster->is_auto) {
                $this->shift = $shifts->first();
                if ($this->shift !== null) {
                    $this->debug('Assigned shift from non-automatic shift muster: '.$this->shift->id.'|'.$this->shift->code);
                    break;
                }

                continue;
            }

            foreach ($shifts as $shift) {
                if ($shift->auto_from === null || $shift->auto_to === null) {
                    $this->debug('Skipping shift #'.$shift->id.' because its automatic shift window is incomplete');

                    continue;
                }

                $autoFrom = $this->log->datetime->copy()->setTimeFromTimeString($shift->auto_from->toTimeString());
                $autoTo = $this->log->datetime->copy()->setTimeFromTimeString($shift->auto_to->toTimeString());
                if ($autoFrom->gt($autoTo)) {
                    if ($this->log->datetime->between($autoFrom, $autoTo->copy()->addDay())) {
                        $this->debug('Auto Night Shift Assigned : '.$shift->id.'|'.$shift->code);
                        $this->shift = $shift;
                        $automaticShiftMatched = true;
                        break 2;
                    }

                    $previousShiftEnd = $autoTo;
                    if ($this->log->datetime->between($autoFrom->copy()->subDay(), $previousShiftEnd)) {
                        $this->debug('Auto Previous Night Shift Assigned : '.$shift->id.'|'.$shift->code);
                        $this->attendance_date = $autoFrom->copy()->subDay()->format('Y-m-d');
                        $this->attendance_changed = true;
                        $this->debug('Attendance date changed to '.$this->attendance_date);
                        $this->shift = $shift;
                        $automaticShiftMatched = true;
                        break 2;
                    }
                } elseif ($this->log->datetime->between($autoFrom, $autoTo)) {
                    $this->debug('Auto Shift Assigned : '.$shift->id.'|'.$shift->code);
                    $this->shift = $shift;
                    $automaticShiftMatched = true;
                    break 2;
                }

                $this->debug('Shift #'.$shift->code.' is not matched');
                $this->debug('BOOL'.$this->log->datetime.'|'.$autoFrom.'|'.$autoTo);
            }
        }

        if ($this->log->is_out) {
            $openMuster = $this->queryFixedOutEntry($this->log->datetime->year);
            if (
                $openMuster !== null
                && $openMuster->date?->toDateString() === $this->log->datetime->toDateString()
                && $openMuster->shift !== null
            ) {
                $this->shift = $openMuster->shift;
                $this->attendance_date = $this->log->datetime->toDateString();
                $this->attendance_changed = false;
                $this->punchAttendanceDate = null;
                $this->f_years = $this->log->datetime->year;
                $this->assignedShiftOverridesPunchCutoff = true;
                $this->debug('Using same-day open InOutMuster #'.$openMuster->id.' for Out punch and keeping attendance on '.$this->attendance_date);
            }
        }

        if (
            ($this->shift === null || $automaticShiftMatched)
            && $this->punchAttendanceDate !== null
            && $this->log->is_out
        ) {
            $cutoffYear = Carbon::parse($this->punchAttendanceDate)->year;
            $cutoffAttendance = Attendance::year($cutoffYear)
                ->where('user_id', $this->log->user->id)
                ->where('date', $this->punchAttendanceDate)
                ->where('is_locked', false)
                ->first();

            if ($cutoffAttendance?->shift !== null) {
                $this->shift = $cutoffAttendance->shift;
                $this->attendance_date = $this->punchAttendanceDate;
                $this->attendance_changed = false;
                $this->f_years = $cutoffYear;
                $this->debug('Reusing shift #'.$this->shift->id.' from cutoff-window attendance #'.$cutoffAttendance->id);
            }
        }

        if ($this->shift == null) {
            if ($this->log->user->shift_type == 'auto') {
                $this->debug('No automatic shift matched; leaving shift unassigned');

                return;
            }

            $this->debug('No shift matched the user shift muster; leaving shift unassigned');
            // $processTags = $this->curatt->process_tags();
            // $processTags->where('name', 'Default Shift Assign')->delete();
            // $processTags->create(['name' => 'Default Shift Assign', 'color' => 'danger', 'icon' => 'heroicon-o-document-duplicate']);
        }

        $this->reconcilePunchCutoffWithAssignedShift();
    }

    private function reconcilePunchCutoffWithAssignedShift(): void
    {
        if ($this->punchAttendanceDate === null || $this->shift === null || $this->curatt !== null) {
            return;
        }

        $cutoffDate = $this->punchAttendanceDate;
        $cutoffYear = Carbon::parse($cutoffDate)->year;
        $cutoffAttendance = Attendance::year($cutoffYear)
            ->where('user_id', $this->log->user->id)
            ->where('date', $cutoffDate)
            ->where('is_locked', false)
            ->first();

        if (
            $this->attendance_date === $cutoffDate
            && $cutoffAttendance?->shift_id === $this->shift->id
        ) {
            return;
        }

        $this->debug('Assigned shift takes precedence over the previous shift cutoff window');
        $this->assignedShiftOverridesPunchCutoff = true;
        $this->punchAttendanceDate = null;
        $this->f_years = Carbon::parse($this->attendance_date)->year;
    }

    public function resetCalculatedShiftMuster(): void
    {
        $updated = ShiftMuster::where('user_id', $this->log->user->id)
            ->where('is_locked', false)
            ->where('date', $this->log->datetime->format('Y-m-d'))
            ->update([
                'calculated_shift' => null,
                'is_calculated' => false,
            ]);

        if ($updated > 0) {
            $this->debug('Reset calculated shift on '.$updated.' unlocked shift muster(s) because no shift matched');
        }
    }

    public function checkHalfDayRule(): void
    {
        if ($this->curatt === null || $this->log->user === null || $this->log->datetime === null) {
            $this->debug('Skipping half-day check because attendance, user, or log date is missing');

            return;
        }

        $date = $this->log->datetime->toDateString();
        if (
            $this->approvedLeaveApplicationForDate($date) === null
            && $this->approvedCoffApplicationForDate($date) !== null
        ) {
            $this->debug('Skipping regular half-day rules because an approved COFF application controls this attendance date');

            return;
        }

        if (
            $this->applySinglePunchPresentStatus()
            && ! ($this->hasSinglePunch() && $this->curatt->is_late)
        ) {
            $this->syncHalfDayTimingFlags();

            return;
        }

        if ($this->shouldBypassTimingRules()) {
            if (
                $this->curatt->is_weekoff
                && ! $this->curatt->is_holiday
                && in_array($this->currentWeekOffType(), [2, 3], true)
            ) {
                $this->syncHalfWeekOffAttendanceStatus();
            }
            $this->debug('Skipping half-day rules because the category bypasses timing rules');

            return;
        }

        if ($this->normalizeNightShiftEndTime()) {
            $this->curatt->save();
        }
        $this->halfdayRuleLateFlag = false;
        $this->halfdayRuleEarlyFlag = false;
        $this->halfdayRuleWorkHourFlag = false;

        $leave_application = $this->approvedLeaveApplicationForDate($this->log->datetime->toDateString());

        $coff = Coff::where('user_id', $this->log->user->id)
            ->where('from_date', '<=', $this->log->datetime->format('Y-m-d'))
            ->where('to_date', '>=', $this->log->datetime->format('Y-m-d'))
            ->first();

        if ($leave_application === null && $coff === null) {
            if ($this->curatt->is_weekoff && ! $this->curatt->is_holiday && in_array($this->currentWeekOffType(), [2, 3], true)) {
                $this->syncHalfWeekOffAttendanceStatus();
                $this->debug('Skipping regular half-day rules because the attendance is a half-day week off');

                return;
            }

            if ($this->curatt->is_weekoff || $this->curatt->is_holiday) {
                $this->clearSpecialDayRuleFlags();
                $this->debug('Skipping half-day rules because attendance is a week off or holiday');

                return;
            }

            $this->debug('~~~Checking HalfDay Rule');
            $halfdayRule = $this->log->user->half_day_rule;
            if ($halfdayRule !== null && (int) $halfdayRule->status !== 1) {
                $this->debug('Skipping half-day check because the assigned rule is inactive');

                return;
            }

            if ($this->hasSinglePunch() && $this->curatt->is_late) {
                $this->applyLateOccurrenceHalfDayForSinglePunch();
                $this->syncHalfDayTimingFlags();

                return;
            }

            if ($this->log->user->half_day_rule && $this->curatt->shift && $this->curatt) {
                $punchInTime = $this->curatt->in_time ? Carbon::parse($this->curatt->in_time) : null;
                $punchOutTime = $this->curatt->out_time ? Carbon::parse($this->curatt->out_time) : null;

                $shiftInTime = $this->curatt->shift_in_time ? Carbon::parse($this->curatt->shift_in_time) : null;
                $shiftOutTime = $this->curatt->shift_out_time ? Carbon::parse($this->curatt->shift_out_time) : null;
                if ($shiftInTime === null || $shiftOutTime === null) {
                    $this->debug('Skipping half-day check because shift start or end time is missing');

                    return;
                }

                $differenceInMinutes = $punchInTime && $punchInTime->greaterThan($shiftInTime)
                    ? $shiftInTime->diffInMinutes($punchInTime)
                    : 0;
                $differenceOutMinutes = $punchOutTime && $punchOutTime->lessThan($shiftOutTime)
                    ? $punchOutTime->diffInMinutes($shiftOutTime)
                    : 0;
                $isFlexibleShift = $this->isFlexibleShift();
                $work_difference = $isFlexibleShift
                    ? (int) $this->curatt->work_time
                    : ($punchInTime && $punchOutTime && $punchOutTime->greaterThan($punchInTime)
                        ? $punchInTime->diffInMinutes($punchOutTime)
                        : null);
                // 1. Check is allow single punch
                if ($halfdayRule->single_punch_allowed && $punchInTime && $punchOutTime === null) {
                    $this->debug('Single Punch Allowed');

                    $this->curatt->is_half_day = false;
                    $this->curatt->save();

                    $processTags = $this->curatt->process_tags();
                    $statusMaster = StatusMaster::where('code', $this->presentStatusCode())->firstOrFail();
                    $this->curatt->status_master_id = $statusMaster->id;
                    $this->curatt->save();

                    StatusMuster::where('user_id', $this->log->user->id)
                        ->where('is_locked', false)
                        ->whereDate('date', $this->log->datetime->toDateString())
                        ->update([
                            'status_master_id' => $statusMaster->id,
                            'day_count' => $this->curatt->is_half_day ? 0.5 : 1.0,
                        ]);

                    $processTags->where('name', 'Half Day | Is First Half')->orWhere('name', 'Half Day | Is Second Half')->orWhere('name', 'Half Day')->delete();
                } else {
                    // 2. Check punch in time and out time
                    if (($punchInTime && $punchInTime != null) && ($punchOutTime && $punchOutTime != null)) {
                        $processTags = $this->curatt->process_tags();

                        $processTags->where('name', 'Half Day | Is First Half')->orWhere('name', 'Half Day | Is Second Half')->orWhere('name', 'Half Day')->delete();

                        // 3. Check work hours with user work time
                        if ($work_difference !== null && $work_difference < $halfdayRule->work_hr_less_than_minutes && $halfdayRule->work_hr_less_than_minutes > 0) {
                            $this->debug('Check User Work Time To Work Hours Less Than Time');

                            $this->halfdayRuleWorkHourFlag = true;
                            [$statusCode, $tagName] = $this->halfDayWorkPeriod(
                                $punchInTime,
                                $punchOutTime,
                                $shiftInTime,
                            ) ?? ['PA', 'Half Day'];
                            $this->applyHalfDayResult($statusCode, $tagName);
                        } else {
                            $this->halfdayRuleWorkHourFlag = false;
                            $this->debug('User Work Time Not Less Than To Work Hours Less Than Time');
                        }

                        // 4. Check user is late | early minutes and no of late | early to compare
                        if (! $isFlexibleShift && $differenceInMinutes > $halfdayRule->late_coming_minutes && $halfdayRule->late_coming_minutes > 0) {
                            $today = $this->log->datetime;

                            if ($halfdayRule->ignore_month_end_late && $this->isMonthEnd($today->format('Y-m-d'))) {
                                $this->halfdayRuleLateFlag = false;
                                $this->debug('Ignoring half-day late-coming rule on a configured month boundary');
                            } else {
                                $lateDateToCheck = $today->copy()->subDays(max(0, (int) $halfdayRule->consecutive_late_coming - 1));

                                $att_of_late_with_days = $this->countAttendanceFlagBetweenDates(
                                    $this->log->user->id,
                                    'is_late',
                                    $lateDateToCheck,
                                    $today->copy()->subDay(),
                                    true,
                                ) + 1;
                                $att_of_late = $this->countAttendanceFlagBetweenDates(
                                    $this->log->user->id,
                                    'is_late',
                                    $today->copy()->startOfMonth(),
                                    $today->copy()->subDay(),
                                ) + 1;

                                if ($att_of_late_with_days >= $halfdayRule->consecutive_late_coming && $halfdayRule->consecutive_late_coming > 0) {
                                    $this->debug('User has exceeded the consecutive late coming');
                                    $this->halfdayRuleLateFlag = true;
                                } elseif ($att_of_late >= $halfdayRule->no_of_late && $halfdayRule->no_of_late > 0) {
                                    $this->debug('User has exceeded the no late limit');
                                    $this->halfdayRuleLateFlag = true;
                                } else {
                                    $this->halfdayRuleLateFlag = false;
                                    $this->debug('User has not exceeded his limit');
                                }
                            }

                            if ($this->halfdayRuleLateFlag) {
                                [$statusCode, $tagName] = $this->halfDayWorkPeriod(
                                    $punchInTime,
                                    $punchOutTime,
                                    $shiftInTime,
                                    false,
                                    'AP',
                                ) ?? ['AP', 'Half Day | Is Second Half'];
                                $this->applyHalfDayResult($statusCode, $tagName);
                            }
                        } else {
                            $this->debug('Half Day Rule is not calculate | User not cross the limit of late coming');
                        }

                        if (! $isFlexibleShift && $differenceOutMinutes > $halfdayRule->early_going_minutes && $halfdayRule->early_going_minutes > 0) {
                            $today = $this->log->datetime;

                            if ($halfdayRule->ignore_month_end_early && $this->isMonthEnd($today->format('Y-m-d'))) {
                                $this->halfdayRuleEarlyFlag = false;
                                $this->debug('Ignoring half-day early-going rule on a configured month boundary');
                            } else {
                                $earlyDateToCheck = $today->copy()->subDays(max(0, (int) $halfdayRule->consecutive_early_going - 1));

                                $att_of_early_with_days = $this->countAttendanceFlagBetweenDates(
                                    $this->log->user->id,
                                    'is_early',
                                    $earlyDateToCheck,
                                    $today->copy()->subDay(),
                                    true,
                                ) + 1;
                                $att_of_early = $this->countAttendanceFlagBetweenDates(
                                    $this->log->user->id,
                                    'is_early',
                                    $today->copy()->startOfMonth(),
                                    $today->copy()->subDay(),
                                    true,
                                ) + 1;

                                if ($att_of_early_with_days >= $halfdayRule->consecutive_early_going && $halfdayRule->consecutive_early_going > 0) {
                                    $this->debug('User has exceeded the consecutive early going limit');
                                    $this->halfdayRuleEarlyFlag = true;
                                } elseif ($att_of_early > $halfdayRule->no_of_early && $halfdayRule->no_of_early > 0) {
                                    $this->debug('User has exceeded the no early limit');
                                    $this->halfdayRuleEarlyFlag = true;
                                } else {
                                    $this->debug('User has not exceeded his limit');
                                    $this->halfdayRuleEarlyFlag = false;
                                }
                            }

                            if ($this->halfdayRuleEarlyFlag) {
                                [$statusCode, $tagName] = $this->halfDayWorkPeriod(
                                    $punchInTime,
                                    $punchOutTime,
                                    $shiftInTime,
                                    false,
                                    'PA',
                                ) ?? ['PA', 'Half Day | Is First Half'];
                                $this->applyHalfDayResult($statusCode, $tagName);
                            }
                        } else {
                            $this->debug('Half Day Rule is not calculate | User not cross the limit of early going');
                        }

                        if (! $this->halfdayRuleWorkHourFlag && ! $this->halfdayRuleLateFlag && ! $this->halfdayRuleEarlyFlag) {
                            $this->clearHalfDayStatus();
                        }
                    } else {
                        $this->debug('Not have user punch in time | out time');
                        $this->curatt->is_half_day = true;
                        $this->curatt->save();

                        $this->curatt->status_master_id = StatusMaster::where('code', 'PA')->firstOrFail()->id;
                        $this->curatt->save();

                        StatusMuster::where('user_id', $this->log->user->id)
                            ->where('is_locked', false)
                            ->whereDate('date', $this->log->datetime->toDateString())
                            ->update([
                                'status_master_id' => StatusMaster::where('code', 'PA')->first()->id,
                                'day_count' => 0.5,
                            ]);

                        $processTags = $this->curatt->process_tags();
                        $processTags->where('name', 'Half Day | Is First Half')->orWhere('name', 'Half Day | Is Second Half')->orWhere('name', 'Half Day')->delete();
                        $processTags->create(['name' => 'Half Day', 'color' => 'danger', 'icon' => 'heroicon-o-document-duplicate']);
                    }
                }
            } else {
                if ($this->curatt->shift && $this->curatt) {
                    $punchInTime = $this->curatt->in_time ? Carbon::parse($this->curatt->in_time) : null;
                    $punchOutTime = $this->curatt->out_time ? Carbon::parse($this->curatt->out_time) : null;

                    $shiftInTime = $this->curatt->shift_in_time ? Carbon::parse($this->curatt->shift_in_time) : null;
                    $shiftOutTime = $this->curatt->shift_out_time ? Carbon::parse($this->curatt->shift_out_time) : null;
                    if ($shiftInTime === null || $shiftOutTime === null) {
                        $this->debug('Skipping half-day check because shift start or end time is missing');

                        return;
                    }
                    if ($this->curatt->is_night_shift && $shiftOutTime->lessThanOrEqualTo($shiftInTime)) {
                        $shiftOutTime->addDay();
                    }

                    // 1. Check is allow single punch
                    if ($this->log->user->category?->single_punch_allowed_present && $punchInTime && $punchOutTime === null) {
                        $this->debug('Single Punch Allowed');

                        $this->curatt->is_half_day = false;
                        $this->curatt->save();

                        $processTags = $this->curatt->process_tags();
                        $statusMaster = StatusMaster::where('code', $this->presentStatusCode())->firstOrFail();
                        $this->curatt->status_master_id = $statusMaster->id;
                        $this->curatt->save();

                        StatusMuster::where('user_id', $this->log->user->id)
                            ->where('is_locked', false)
                            ->whereDate('date', $this->log->datetime->toDateString())
                            ->update([
                                'status_master_id' => $statusMaster->id,
                                'day_count' => $this->curatt->is_half_day ? 0.5 : 1.0,
                            ]);

                        $processTags->where('name', 'Half Day | Is First Half')->orWhere('name', 'Half Day | Is Second Half')->orWhere('name', 'Half Day')->delete();
                    } else {
                        // 2. Check punch in time and out time
                        if (($punchInTime && $punchInTime != null) && ($punchOutTime && $punchOutTime != null)) {
                            $processTags = $this->curatt->process_tags();

                            $processTags->where('name', 'Half Day | Is First Half')->orWhere('name', 'Half Day | Is Second Half')->orWhere('name', 'Half Day')->delete();

                            // 3. Check work hours with user work time
                            $halfDayResult = $this->halfDayWorkPeriod(
                                $punchInTime,
                                $punchOutTime,
                                $shiftInTime,
                                true,
                            );
                            if ($halfDayResult !== null) {
                                $this->debug('Shift half boundaries show attendance in only one half');
                                $this->applyHalfDayResult(...$halfDayResult);
                            } else {
                                $this->debug('Shift half boundaries show attendance in both halves or no identifiable half');
                                $this->clearHalfDayStatus();
                            }
                        } else {
                            $this->debug('Not have user punch in time | out time');
                            $this->curatt->is_half_day = true;
                            $this->curatt->save();

                            $this->curatt->status_master_id = StatusMaster::where('code', 'PA')->firstOrFail()->id;
                            $this->curatt->save();

                            StatusMuster::where('user_id', $this->log->user->id)
                                ->where('is_locked', false)
                                ->whereDate('date', $this->log->datetime->toDateString())
                                ->update([
                                    'status_master_id' => StatusMaster::where('code', 'PA')->first()->id,
                                    'day_count' => 0.5,
                                ]);

                            $processTags = $this->curatt->process_tags();
                            $processTags->where('name', 'Half Day | Is First Half')->orWhere('name', 'Half Day | Is Second Half')->orWhere('name', 'Half Day')->delete();
                            $processTags->create(['name' => 'Half Day', 'color' => 'danger', 'icon' => 'heroicon-o-document-duplicate']);
                        }
                    }
                } else {
                    $this->debug('Half Day Rule is not calculate | User Shift not assign');
                    $this->clearHalfDayStatus();
                }
            }

            $this->syncHalfDayTimingFlags();
        }
    }

    private function applyLateOccurrenceHalfDayForSinglePunch(): void
    {
        $halfdayRule = $this->log->user->half_day_rule;
        $punchInTime = $this->curatt->in_time ? Carbon::parse($this->curatt->in_time) : null;
        $shiftInTime = $this->curatt->shift_in_time ? Carbon::parse($this->curatt->shift_in_time) : null;

        if (
            $halfdayRule === null
            || (int) $halfdayRule->status !== 1
            || $halfdayRule->single_punch_allowed
            || $this->isFlexibleShift()
            || $punchInTime === null
            || $shiftInTime === null
            || $halfdayRule->late_coming_minutes <= 0
        ) {
            return;
        }

        $differenceInMinutes = $punchInTime->greaterThan($shiftInTime)
            ? $shiftInTime->diffInMinutes($punchInTime)
            : 0;
        if ($differenceInMinutes <= $halfdayRule->late_coming_minutes) {
            return;
        }

        $today = $this->log->datetime;
        if ($halfdayRule->ignore_month_end_late && $this->isMonthEnd($today->format('Y-m-d'))) {
            $this->debug('Ignoring half-day late-coming rule on a configured month boundary');

            return;
        }

        $lateDateToCheck = $today->copy()->subDays(max(0, (int) $halfdayRule->consecutive_late_coming - 1));
        $consecutiveLateOccurrences = $this->countAttendanceFlagBetweenDates(
            $this->log->user->id,
            'is_late',
            $lateDateToCheck,
            $today->copy()->subDay(),
            true,
        ) + 1;
        $monthlyLateOccurrences = $this->countAttendanceFlagBetweenDates(
            $this->log->user->id,
            'is_late',
            $today->copy()->startOfMonth(),
            $today->copy()->subDay(),
        ) + 1;
        $lateOccurrenceLimitReached = (
            $halfdayRule->consecutive_late_coming > 0
            && $consecutiveLateOccurrences >= $halfdayRule->consecutive_late_coming
        ) || (
            $halfdayRule->no_of_late > 0
            && $monthlyLateOccurrences >= $halfdayRule->no_of_late
        );

        if (! $lateOccurrenceLimitReached) {
            return;
        }

        $this->halfdayRuleLateFlag = true;
        $this->debug('User has reached the late-coming half-day limit with a single punch');
        $this->applyHalfDayResult('PA', 'Half Day');
    }

    /**
     * @return array{0: string, 1: string}|null
     */
    private function halfDayWorkPeriod(
        Carbon $punchInTime,
        Carbon $punchOutTime,
        Carbon $shiftInTime,
        bool $requireSingleHalf = false,
        string $fallbackStatus = 'PA',
    ): ?array
    {
        $shiftBoundary = static function ($time) use ($shiftInTime): ?Carbon {
            if ($time === null) {
                return null;
            }

            $boundary = Carbon::parse($time)
                ->setDate($shiftInTime->year, $shiftInTime->month, $shiftInTime->day);

            if ($boundary->lessThanOrEqualTo($shiftInTime)) {
                $boundary->addDay();
            }

            return $boundary;
        };

        $firstHalfEnd = $shiftBoundary($this->curatt->shift->first_half_end_time);
        $secondHalfStart = $shiftBoundary($this->curatt->shift->second_half_start_time);
        $shiftOutTime = Carbon::parse($this->curatt->shift_out_time);
        if ($this->curatt->is_night_shift && $shiftOutTime->lessThanOrEqualTo($shiftInTime)) {
            $shiftOutTime->addDay();
        }

        if (
            $firstHalfEnd === null
            || $secondHalfStart === null
            || ! $firstHalfEnd->greaterThan($shiftInTime)
            || ! $firstHalfEnd->lessThan($shiftOutTime)
            || $secondHalfStart->lessThan($firstHalfEnd)
            || ! $secondHalfStart->lessThan($shiftOutTime)
        ) {
            return $requireSingleHalf ? null : [$fallbackStatus, 'Half Day'];
        }

        $firstHalfMinutes = $this->overlapMinutes($punchInTime, $punchOutTime, $shiftInTime, $firstHalfEnd);
        $secondHalfMinutes = $this->overlapMinutes($punchInTime, $punchOutTime, $secondHalfStart, $shiftOutTime);
        if ($requireSingleHalf) {
            if ($firstHalfMinutes > 0 && $secondHalfMinutes === 0) {
                return ['PA', 'Half Day | Is First Half'];
            }

            if ($secondHalfMinutes > 0 && $firstHalfMinutes === 0) {
                return ['AP', 'Half Day | Is Second Half'];
            }

            return null;
        }

        if ($firstHalfMinutes > $secondHalfMinutes) {
            return ['PA', 'Half Day | Is First Half'];
        }

        if ($secondHalfMinutes > $firstHalfMinutes) {
            return ['AP', 'Half Day | Is Second Half'];
        }

        return $requireSingleHalf ? null : [$fallbackStatus, 'Half Day'];
    }

    private function countAttendanceFlagBetweenDates(
        int $userId,
        string $flag,
        Carbon $from,
        Carbon $to,
        bool $resetOnHalfDay = false,
    ): int {
        if ($from->toDateString() > $to->toDateString()) {
            return 0;
        }

        $count = 0;
        $fromDate = $from->copy()->startOfDay();
        $toDate = $to->copy()->startOfDay();
        if ($resetOnHalfDay) {
            $cycleResetDate = $this->halfDayCycleResetDateBefore($userId, $toDate);
            if ($cycleResetDate !== null && $cycleResetDate >= $fromDate->toDateString()) {
                $fromDate = Carbon::parse($cycleResetDate)->addDay()->startOfDay();
            }
        }
        if ($fromDate->gt($toDate)) {
            return 0;
        }

        for ($year = $fromDate->year; $year <= $toDate->year; $year++) {
            $yearStart = $fromDate->copy()->max(Carbon::create($year, 1, 1)->startOfDay());
            $yearEnd = $toDate->copy()->min(Carbon::create($year, 12, 31)->startOfDay());

            $count += Attendance::year($year)
                ->where('user_id', $userId)
                ->where($flag, true)
                ->where('is_locked', false)
                ->whereBetween('date', [$yearStart->toDateString(), $yearEnd->toDateString()])
                ->count();
        }

        return $count;
    }

    private function countFlagOnPreviousWorkingDays(int $userId, string $flag, Carbon $date, int $workingDays): int
    {
        $remainingDays = max(0, $workingDays - 1);
        $count = 0;
        $year = $date->year;
        $endDate = $date->copy()->subDay()->toDateString();

        while ($remainingDays > 0 && $year >= 1900) {
            if (Schema::hasTable('attendances'.$year)) {
                $attendanceDays = Attendance::year($year)
                    ->where('user_id', $userId)
                    ->where('is_locked', false)
                    ->where('is_weekoff', false)
                    ->where('is_holiday', false)
                    ->whereDate('date', '<=', $endDate)
                    ->orderByDesc('date')
                    ->limit($remainingDays)
                    ->get(['date', $flag]);

                foreach ($attendanceDays as $attendanceDay) {
                    if ($attendanceDay->{$flag}) {
                        $count++;
                    }
                }

                $remainingDays -= $attendanceDays->count();
            }

            $year--;
        }

        return $count;
    }

    private function halfDayCycleResetDateBefore(int $userId, Carbon $date): ?string
    {
        if (! $this->log->user?->category?->reset_halfday_rule_cycle) {
            return null;
        }

        if ($this->halfDayCycleResetDateResolved) {
            return $this->halfDayCycleResetDate;
        }

        $this->halfDayCycleResetDateResolved = true;
        for ($year = $date->year; $year >= 1900; $year--) {
            if (! Schema::hasTable('attendances'.$year)) {
                continue;
            }

            $attendance = Attendance::year($year)
                ->where('user_id', $userId)
                ->where('is_locked', false)
                ->where('is_half_day', true)
                ->whereDate('date', '<', $date->toDateString())
                ->orderByDesc('date')
                ->first(['date']);

            if ($attendance !== null) {
                $this->halfDayCycleResetDate = $attendance->date->toDateString();

                return $this->halfDayCycleResetDate;
            }
        }

        return null;
    }

    private function applyHalfDayResult(string $statusCode, string $tagName): void
    {
        $statusMaster = StatusMaster::where('code', $statusCode)->firstOrFail();
        $this->curatt->is_half_day = true;
        $this->curatt->is_absent = false;
        $this->curatt->status_master_id = $statusMaster->id;
        $this->curatt->save();

        StatusMuster::where('user_id', $this->log->user->id)
            ->where('is_locked', false)
            ->whereDate('date', $this->log->datetime->toDateString())
            ->update([
                'status_master_id' => $statusMaster->id,
                'day_count' => 0.5,
            ]);

        $this->curatt->process_tags()
            ->whereIn('name', ['Half Day | Is First Half', 'Half Day | Is Second Half', 'Half Day'])
            ->delete();

        $this->curatt->process_tags()->create([
            'name' => $tagName,
            'color' => 'danger',
            'icon' => 'heroicon-o-document-duplicate',
        ]);
    }

    private function syncHalfDayTimingFlags(): void
    {
        if (! $this->curatt->is_half_day) {
            return;
        }

        $halfdayRule = $this->log->user?->half_day_rule;
        if ($halfdayRule !== null && (int) $halfdayRule->status === 1) {
            $this->clearTimingFlags(
                ! (bool) $halfdayRule->mark_late_on_half_day,
                ! (bool) $halfdayRule->mark_early_on_half_day,
            );

            return;
        }

        $halfDayTags = $this->curatt->process_tags()
            ->whereIn('name', ['Half Day | Is First Half', 'Half Day | Is Second Half'])
            ->pluck('name');

        if ($halfDayTags->contains('Half Day | Is First Half')) {
            $this->clearTimingFlags(false, true);
        } elseif ($halfDayTags->contains('Half Day | Is Second Half')) {
            $this->clearTimingFlags(true, false);
        }
    }

    private function syncAbsentTimingFlags(): void
    {
        if (! $this->curatt->is_absent) {
            return;
        }

        $absentRule = $this->log->user?->absent_rule;
        if ($absentRule === null || (int) $absentRule->status !== 1) {
            return;
        }

        $this->clearTimingFlags(
            ! (bool) $absentRule->mark_late_on_absent,
            ! (bool) $absentRule->mark_early_on_absent,
        );
    }

    private function clearTimingFlags(bool $clearLate, bool $clearEarly): void
    {
        $attendanceChanged = false;

        if ($clearLate) {
            $attendanceChanged = $attendanceChanged || (bool) $this->curatt->is_late;
            $this->curatt->is_late = false;
            $this->curatt->process_tags()->where('name', 'Late Coming')->delete();
        }

        if ($clearEarly) {
            $attendanceChanged = $attendanceChanged || (bool) $this->curatt->is_early;
            $this->curatt->is_early = false;
            $this->curatt->process_tags()->where('name', 'Early Going')->delete();
        }

        if ($attendanceChanged) {
            $this->curatt->save();
        }
    }

    private function clearHalfDayStatus(): void
    {
        if ($this->curatt->is_half_day) {
            $presentStatus = StatusMaster::where('code', $this->presentStatusCode())->firstOrFail();
            $this->curatt->is_half_day = false;
            $this->curatt->status_master_id = $presentStatus->id;
            $this->curatt->save();

            StatusMuster::where('user_id', $this->log->user->id)
                ->where('is_locked', false)
                ->whereDate('date', $this->log->datetime->toDateString())
                ->update([
                    'status_master_id' => $presentStatus->id,
                    'day_count' => 1.0,
                ]);
        }

        $this->curatt->process_tags()
            ->whereIn('name', ['Half Day | Is First Half', 'Half Day | Is Second Half', 'Half Day'])
            ->delete();
    }

    private function clearSpecialDayRuleFlags(): void
    {
        if (! $this->curatt->is_absent && ! $this->curatt->is_half_day) {
            return;
        }

        $statusCode = $this->presentStatusCode();
        if (
            in_array($this->weekOffType, [2, 3], true)
            && $this->curatt->in_time === null
            && $this->curatt->out_time === null
        ) {
            $statusCode = $this->weekOffType === 3 ? 'AWO' : 'WOA';
        }

        $statusMaster = StatusMaster::where('code', $statusCode)->firstOrFail();
        $this->curatt->is_absent = false;
        $this->curatt->is_half_day = in_array($this->weekOffType, [2, 3], true);
        $this->curatt->status_master_id = $statusMaster->id;
        $this->curatt->save();

        StatusMuster::where('user_id', $this->log->user->id)
            ->where('is_locked', false)
            ->whereDate('date', $this->log->datetime->toDateString())
            ->update([
                'status_master_id' => $statusMaster->id,
                'day_count' => $this->curatt->is_half_day ? 0.5 : 1.0,
            ]);

        $this->curatt->process_tags()
            ->whereIn('name', ['Absent', 'Half Day | Is First Half', 'Half Day | Is Second Half', 'Half Day'])
            ->delete();
    }

    private function syncHalfWeekOffAttendanceStatus(): void
    {
        $weekOffType = $this->currentWeekOffType();
        $periods = $this->halfWeekOffPeriods();

        if ($periods === null) {
            $this->debug('Cannot classify half-day week-off attendance because shift half boundaries are missing');

            return;
        }

        $punchInTime = $this->curatt->in_time ? Carbon::parse($this->curatt->in_time) : null;
        $punchOutTime = $this->curatt->out_time ? Carbon::parse($this->curatt->out_time) : null;
        $isPresent = false;
        $presentMinutes = 0;
        $halfDayRule = $this->log->user->half_day_rule;

        if (
            $punchInTime !== null
            && $punchOutTime !== null
            && $punchOutTime->greaterThan($punchInTime)
        ) {
            $presentMinutes = $this->workedMinutesWithin($punchInTime, $punchOutTime, $periods['present']);
            if ($halfDayRule !== null && (int) $halfDayRule->status === 1 && $halfDayRule->work_hr_less_than_minutes > 0) {
                // A half-day week off only requires the threshold for one working half.
                $minimumPresentMinutes = (int) ceil((int) $halfDayRule->work_hr_less_than_minutes / 2);
                $presentPeriodMinutes = $periods['present'][0]->diffInMinutes($periods['present'][1]);
                $isPresent = $presentMinutes >= min($minimumPresentMinutes, $presentPeriodMinutes);
            } else {
                $isPresent = $punchInTime->lessThanOrEqualTo($periods['present'][0])
                    && $punchOutTime->greaterThanOrEqualTo($periods['present'][1]);
            }
        } elseif (
            $punchInTime !== null
            && $punchOutTime === null
            && $this->log->user->category?->single_punch_allowed_present
            && $punchInTime->greaterThanOrEqualTo($periods['present'][0])
            && $punchInTime->lessThanOrEqualTo($periods['present'][1])
        ) {
            $isPresent = true;
        }

        $statusCode = match ([$weekOffType, $isPresent]) {
            [2, true] => 'WOP',
            [2, false] => 'WOA',
            [3, true] => 'PWO',
            [3, false] => 'AWO',
        };
        $statusMaster = StatusMaster::where('code', $statusCode)->firstOrFail();
        $this->curatt->is_weekoff = true;
        $this->curatt->is_half_day = ! $isPresent;
        $this->curatt->is_absent = ! $isPresent;
        $this->curatt->status_master_id = $statusMaster->id;
        $this->curatt->save();

        if ($isPresent) {
            $this->curatt->process_tags()
                ->whereIn('name', ['Half Day | Is First Half', 'Half Day | Is Second Half', 'Half Day'])
                ->delete();
        }

        StatusMuster::where('user_id', $this->log->user->id)
            ->where('is_locked', false)
            ->whereDate('date', $this->curatt->date)
            ->update([
                'status_master_id' => $statusMaster->id,
                'day_count' => $isPresent ? 0.5 : 0.0,
            ]);

        $this->debug('Half-day week-off attendance resolved as '.$statusCode.' with '.$presentMinutes.' minutes in the assigned working half');
    }

    private function clearHalfWeekOffTimingFlag(string $timing): bool
    {
        $weekOffType = $this->currentWeekOffType();
        $isNonWorkingHalf = ($timing === 'early' && $weekOffType === 3)
            || ($timing === 'late' && $weekOffType === 2);

        if (! $isNonWorkingHalf) {
            return false;
        }

        $flag = $timing === 'early' ? 'is_early' : 'is_late';
        $tag = $timing === 'early' ? 'Early Going' : 'Late Coming';
        if ($this->curatt->{$flag}) {
            $this->curatt->{$flag} = false;
            $this->curatt->save();
        }
        $this->curatt->process_tags()->where('name', $tag)->delete();
        $this->debug('Skipping '.$tag.' because that half is assigned as week off');

        return true;
    }

    /**
     * @return array{present: array{0: Carbon, 1: Carbon}, weekoff: array{0: Carbon, 1: Carbon}}|null
     */
    private function halfWeekOffPeriods(): ?array
    {
        $weekOffType = $this->currentWeekOffType();
        $shift = $this->curatt?->shift;
        if (! in_array($weekOffType, [2, 3], true) || $shift === null || $this->curatt->shift_in_time === null || $this->curatt->shift_out_time === null) {
            return null;
        }

        $shiftInTime = Carbon::parse($this->curatt->shift_in_time);
        $shiftOutTime = Carbon::parse($this->curatt->shift_out_time);
        if ($this->curatt->is_night_shift && $shiftOutTime->lessThanOrEqualTo($shiftInTime)) {
            $shiftOutTime->addDay();
        }

        $shiftBoundary = static function ($time) use ($shiftInTime): ?Carbon {
            if ($time === null) {
                return null;
            }

            $boundary = Carbon::parse($time)
                ->setDate($shiftInTime->year, $shiftInTime->month, $shiftInTime->day);
            if ($boundary->lessThanOrEqualTo($shiftInTime)) {
                $boundary->addDay();
            }

            return $boundary;
        };

        $firstHalfEnd = $shiftBoundary($shift->first_half_end_time);
        $secondHalfStart = $shiftBoundary($shift->second_half_start_time);
        if (
            $firstHalfEnd === null
            || $secondHalfStart === null
            || ! $firstHalfEnd->greaterThan($shiftInTime)
            || ! $firstHalfEnd->lessThan($shiftOutTime)
            || ! $secondHalfStart->greaterThan($shiftInTime)
            || ! $secondHalfStart->lessThan($shiftOutTime)
            || $secondHalfStart->lessThan($firstHalfEnd)
        ) {
            return null;
        }

        if ($weekOffType === 2) {
            return [
                'present' => [$secondHalfStart, $shiftOutTime],
                'weekoff' => [$shiftInTime, $firstHalfEnd],
            ];
        }

        return [
            'present' => [$shiftInTime, $firstHalfEnd],
            'weekoff' => [$secondHalfStart, $shiftOutTime],
        ];
    }

    /**
     * @param  array{0: Carbon, 1: Carbon}  $period
     */
    private function workedMinutesWithin(Carbon $punchInTime, Carbon $punchOutTime, array $period): int
    {
        $minutes = $this->overlapMinutes($punchInTime, $punchOutTime, $period[0], $period[1]);
        if ($minutes === 0 || ! $this->log->user?->category?->ignore_break_in_attendance) {
            return $minutes;
        }

        $workStart = $punchInTime->max($period[0]);
        $workEnd = $punchOutTime->min($period[1]);

        return max(0, $minutes - $this->breakMinutesToDeduct($workStart, $workEnd));
    }

    public function isMonthEnd($date)
    {
        $date = Carbon::parse($date);

        return $date->isLastOfMonth() || $date->isStartOfMonth();
    }

    public function checkAbsentRule(): void
    {
        if (
            $this->curatt !== null
            && $this->log->user !== null
            && $this->log->datetime !== null
            && $this->approvedLeaveApplicationForDate($this->log->datetime->toDateString()) === null
            && $this->approvedCoffApplicationForDate($this->log->datetime->toDateString()) !== null
        ) {
            $this->debug('Skipping regular absent rules because an approved COFF application controls this attendance date');

            return;
        }

        if ($this->curatt !== null && $this->applySinglePunchPresentStatus()) {
            return;
        }

        if ($this->curatt !== null && $this->hasSinglePunch()) {
            $this->debug('Skipping absent rules because attendance has only one punch');

            return;
        }

        if ($this->curatt !== null && $this->shouldBypassTimingRules()) {
            $this->debug('Skipping absent rules because the category bypasses timing rules');

            return;
        }

        if ($this->curatt !== null && $this->normalizeNightShiftEndTime()) {
            $this->curatt->save();
        }

        $leave_application = $this->approvedLeaveApplicationForDate($this->log->datetime->toDateString());

        $coff = Coff::where('user_id', $this->log->user->id)
            ->where('from_date', '<=', $this->log->datetime->format('Y-m-d'))
            ->where('to_date', '>=', $this->log->datetime->format('Y-m-d'))
            ->first();

        if ($leave_application === null && $coff === null) {
            if ($this->curatt->is_weekoff && ! $this->curatt->is_holiday && in_array($this->currentWeekOffType(), [2, 3], true)) {
                $this->syncHalfWeekOffAttendanceStatus();
                $this->debug('Skipping absent rules because the attendance is a half-day week off');

                return;
            }

            if ($this->curatt->is_weekoff || $this->curatt->is_holiday) {
                $this->clearSpecialDayRuleFlags();
                $this->debug('Skipping absent rules because attendance is a week off or holiday');

                return;
            }

            $this->debug('~~~Checking Absent Rule');
            $absentRule = $this->log->user->absent_rule;
            if ($absentRule !== null && (int) $absentRule->status !== 1) {
                $this->debug('Skipping absent check because the assigned rule is inactive');

                return;
            }

            if ($absentRule !== null && $this->curatt && $this->curatt->shift) {
                $this->absentRuleLateFlag = false;
                $this->absentRuleEarlyFlag = false;
                $this->absentRuleWorkHourFlag = false;

                $punchInTime = $this->curatt->in_time ? Carbon::parse($this->curatt->in_time) : null;
                $punchOutTime = $this->curatt->out_time ? Carbon::parse($this->curatt->out_time) : null;
                if (
                    $punchInTime !== null
                    && $punchOutTime !== null
                    && (int) $this->curatt->work_time <= 0
                ) {
                    $this->debug('Skipping absent rules because recorded work time is not greater than zero');
                    $this->syncAbsentTimingFlags();

                    return;
                }

                $shiftInTime = $this->curatt->shift_in_time ? Carbon::parse($this->curatt->shift_in_time) : null;
                $shiftOutTime = $this->curatt->shift_out_time ? Carbon::parse($this->curatt->shift_out_time) : null;

                $differenceInMinutes = $punchInTime && $shiftInTime && $punchInTime->greaterThan($shiftInTime)
                    ? $shiftInTime->diffInMinutes($punchInTime)
                    : 0;
                $differenceOutMinutes = $punchOutTime && $shiftOutTime && $punchOutTime->lessThan($shiftOutTime)
                    ? $punchOutTime->diffInMinutes($shiftOutTime)
                    : 0;

                $isFlexibleShift = $this->isFlexibleShift();
                $work_difference = $isFlexibleShift
                    ? (int) $this->curatt->work_time
                    : ($punchInTime && $punchOutTime
                        ? $punchInTime->diffInMinutes($punchOutTime)
                        : null);
                // 1. Check is allow single punch
                if ($absentRule->allow_single_punch && $punchInTime && $punchOutTime === null) {
                    $this->debug('Single Punch Allowed');

                    $this->curatt->is_absent = false;
                    $this->curatt->save();

                    $processTags = $this->curatt->process_tags();
                    $statusMaster = StatusMaster::where('code', $this->presentStatusCode())->firstOrFail();
                    $this->curatt->status_master_id = $statusMaster->id;
                    $this->curatt->save();

                    StatusMuster::where('user_id', $this->log->user->id)
                        ->where('is_locked', false)
                        ->where('date', $this->log->datetime->format('Y-m-d'))
                        ->update([
                            'status_master_id' => $statusMaster->id,
                            'day_count' => 1.0,
                        ]);

                    $processTags->where('name', 'Absent')->delete();
                } else {
                    // 2. Check punch in time and out time
                    if (($punchInTime && $punchInTime != null) && ($punchOutTime && $punchOutTime != null)) {
                        $wasAbsent = (bool) $this->curatt->is_absent;
                        $this->curatt->is_absent = false;
                        $this->curatt->save();

                        $processTags = $this->curatt->process_tags();

                        $processTags->where('name', 'Absent')->delete();

                        // 3. Check work hours with user work time]
                        if ($isFlexibleShift) {
                            $this->absentRuleWorkHourFlag = $work_difference !== null
                                && $absentRule->work_hr_less_than_minutes > 0
                                && $work_difference < $absentRule->work_hr_less_than_minutes;

                            if ($this->absentRuleWorkHourFlag) {
                                $this->debug('Flexible shift work time is below the absent-rule minimum');
                                $this->curatt->is_absent = true;
                                $this->curatt->is_half_day = false;
                                $this->curatt->status_master_id = StatusMaster::where('code', 'AA')->firstOrFail()->id;
                                $this->curatt->save();

                                StatusMuster::where('user_id', $this->log->user->id)
                                    ->where('is_locked', false)
                                    ->where('date', $this->log->datetime->format('Y-m-d'))
                                    ->update([
                                        'status_master_id' => StatusMaster::where('code', 'AA')->first()->id,
                                        'day_count' => 0.0,
                                    ]);

                                $this->curatt->process_tags()
                                    ->whereIn('name', ['Half Day | Is First Half', 'Half Day | Is Second Half', 'Half Day'])
                                    ->delete();
                                $this->curatt->process_tags()->create([
                                    'name' => 'Absent',
                                    'color' => 'danger',
                                    'icon' => 'heroicon-o-document-duplicate',
                                ]);
                            }
                        } elseif ($work_difference < $absentRule->work_hr_less_than_minutes && $absentRule->work_hr_less_than_minutes > 0) {
                            $this->debug('Check User Work Time To Work Hours Less Than Time');
                            $this->absentRuleWorkHourFlag = true;
                            $absentStatus = StatusMaster::where('code', 'AA')->firstOrFail();
                            $this->curatt->is_absent = true;
                            $this->curatt->is_half_day = false;
                            $this->curatt->status_master_id = $absentStatus->id;
                            $this->curatt->save();

                            StatusMuster::where('user_id', $this->log->user->id)
                                ->where('is_locked', false)
                                ->whereDate('date', $this->log->datetime->toDateString())
                                ->update([
                                    'status_master_id' => $absentStatus->id,
                                    'day_count' => 0.0,
                                ]);

                            $processTags = $this->curatt->process_tags();
                            $processTags->whereIn('name', ['Half Day | Is First Half', 'Half Day | Is Second Half', 'Half Day', 'Absent'])->delete();
                            $processTags->create(['name' => 'Absent', 'color' => 'danger', 'icon' => 'heroicon-o-document-duplicate']);
                        } else {
                            $this->debug('User Work Time Not Less Than To Work Hours Less Than Time');
                            if ($this->halfdayRuleWorkHourFlag == false) {
                                $this->clearHalfDayStatus();
                            }
                        }

                        // 4. Check user is late | early minutes and no of late | early to compare
                        if (! $isFlexibleShift && $differenceInMinutes > $absentRule->late_coming_minutes && $absentRule->late_coming_minutes > 0) {
                            $today = $this->log->datetime;

                            $consecutiveLateDays = (int) ceil((float) $absentRule->consecutive_late_coming);
                            $att_of_late_with_days = $this->countFlagOnPreviousWorkingDays(
                                $this->log->user->id,
                                'is_late',
                                $today,
                                $consecutiveLateDays,
                            ) + 1;
                            $att_of_late = $this->countAttendanceFlagBetweenDates(
                                $this->log->user->id,
                                'is_late',
                                $today->copy()->startOfMonth(),
                                $today->copy()->subDay(),
                            ) + 1;

                            if ($att_of_late_with_days >= $absentRule->consecutive_late_coming && $absentRule->consecutive_late_coming > 0) {
                                if ($absentRule->ignore_month_end_late && $this->isMonthEnd($this->log->datetime->format('Y-m-d'))) {
                                    $this->debug('User has exceeded the consecutive late coming limit but is not marked as Absent due to ignore month end late');
                                } else {
                                    $this->debug('User has exceeded the consecutive late coming limit');
                                    $this->absentRuleLateFlag = true;
                                }
                            } elseif ($att_of_late > $absentRule->no_of_late && $absentRule->no_of_late > 0) {
                                $this->debug('User has exceeded the no late limit');
                                $this->absentRuleLateFlag = true;
                            } else {
                                $this->debug('User has not exceeded his limit');
                                $this->absentRuleLateFlag = false;
                            }

                            if ($this->absentRuleLateFlag) {
                                $this->curatt->is_absent = true;
                                $this->curatt->save();

                                $this->curatt->status_master_id = StatusMaster::where('code', 'AA')->first()->id;
                                $this->curatt->save();

                                StatusMuster::where('user_id', $this->log->user->id)
                                    ->where('is_locked', false)
                                    ->where('date', $this->log->datetime->format('Y-m-d'))
                                    ->update([
                                        'status_master_id' => StatusMaster::where('code', 'AA')->first()->id,
                                        'day_count' => 0.0,
                                    ]);

                                $processTags = $this->curatt->process_tags();
                                $processTags->where('name', 'Absent')->delete();
                                $processTags->create(['name' => 'Absent', 'color' => 'danger', 'icon' => 'heroicon-o-document-duplicate']);
                            }
                        } else {
                            $this->debug('Absent Rule is not calculate | User not cross the limit of late coming');
                        }

                        if (! $isFlexibleShift && $differenceOutMinutes > $absentRule->early_going_minutes && $absentRule->early_going_minutes > 0) {
                            $today = $this->log->datetime;

                            $consecutiveEarlyDays = (int) ceil((float) $absentRule->consecutive_early_going);
                            $att_of_early_with_days = $this->countFlagOnPreviousWorkingDays(
                                $this->log->user->id,
                                'is_early',
                                $today,
                                $consecutiveEarlyDays,
                            ) + 1;
                            $att_of_early = $this->countAttendanceFlagBetweenDates(
                                $this->log->user->id,
                                'is_early',
                                $today->copy()->startOfMonth(),
                                $today->copy()->subDay(),
                            ) + 1;

                            if ($att_of_early_with_days >= $absentRule->consecutive_early_going && $absentRule->consecutive_early_going > 0) {
                                if ($absentRule->ignore_month_end_early && $this->isMonthEnd($this->log->datetime->format('Y-m-d'))) {
                                    $this->debug('User has exceeded the consecutive early going limit but is not marked as Absent due to ignore month end late');
                                } else {
                                    $this->debug('User has exceeded the consecutive early going limit');
                                    $this->absentRuleEarlyFlag = true;
                                }
                            } elseif ($att_of_early > $absentRule->no_of_early && $absentRule->no_of_early > 0) {
                                $this->debug('User has exceeded the no early limit');
                                $this->absentRuleEarlyFlag = true;
                            } else {
                                $this->debug('User has not exceeded his limit');
                                $this->absentRuleEarlyFlag = false;
                            }

                            if ($this->absentRuleEarlyFlag) {
                                $this->curatt->is_absent = true;
                                $this->curatt->save();

                                $this->curatt->status_master_id = StatusMaster::where('code', 'AA')->first()->id;
                                $this->curatt->save();

                                StatusMuster::where('user_id', $this->log->user->id)
                                    ->where('is_locked', false)
                                    ->where('date', $this->log->datetime->format('Y-m-d'))
                                    ->update([
                                        'status_master_id' => StatusMaster::where('code', 'AA')->first()->id,
                                        'day_count' => 0.0,
                                    ]);

                                $processTags = $this->curatt->process_tags();
                                $processTags->where('name', 'Absent')->delete();
                                $processTags->create(['name' => 'Absent', 'color' => 'danger', 'icon' => 'heroicon-o-document-duplicate']);
                            }
                        } else {
                            $this->debug('Absent Rule is not calculate | User not cross the limit of early going');
                        }

                        if (
                            ! $this->absentRuleWorkHourFlag
                            && ! $this->absentRuleLateFlag
                            && ! $this->absentRuleEarlyFlag
                            && ($this->curatt->is_absent || $wasAbsent)
                        ) {
                            $this->curatt->is_absent = false;
                            $statusCode = $this->curatt->is_half_day ? 'PA' : $this->presentStatusCode();
                            $statusMaster = StatusMaster::where('code', $statusCode)->firstOrFail();
                            $dayCount = $this->curatt->is_half_day ? 0.5 : 1.0;
                            $this->curatt->status_master_id = $statusMaster->id;
                            $this->curatt->save();

                            StatusMuster::where('user_id', $this->log->user->id)
                                ->where('is_locked', false)
                                ->whereDate('date', $this->log->datetime->toDateString())
                                ->update([
                                    'status_master_id' => $statusMaster->id,
                                    'day_count' => $dayCount,
                                ]);

                            $processTags = $this->curatt->process_tags();
                            $processTags->where('name', 'Absent')->delete();
                        }
                    } else {
                        $this->debug('Not have user punch in time | out time');
                        $this->curatt->is_absent = true;
                        $this->curatt->save();

                        $this->curatt->status_master_id = StatusMaster::where('code', 'AA')->first()->id;
                        $this->curatt->save();

                        StatusMuster::where('user_id', $this->log->user->id)
                            ->where('is_locked', false)
                            ->where('date', $this->log->datetime->format('Y-m-d'))
                            ->update([
                                'status_master_id' => StatusMaster::where('code', 'AA')->first()->id,
                                'day_count' => 0.0,
                            ]);
                        $processTags = $this->curatt->process_tags();
                        $processTags->where('name', 'Absent')->delete();
                        $processTags->create(['name' => 'Absent', 'color' => 'danger', 'icon' => 'heroicon-o-document-duplicate']);
                    }
                }
            } else {
                if ($this->curatt && $this->curatt->shift) {
                    $punchInTime = $this->curatt->in_time ? Carbon::parse($this->curatt->in_time) : null;
                    $punchOutTime = $this->curatt->out_time ? Carbon::parse($this->curatt->out_time) : null;
                    $shiftInTime = $this->curatt->shift_in_time ? Carbon::parse($this->curatt->shift_in_time) : null;
                    $shiftOutTime = $this->curatt->shift_out_time ? Carbon::parse($this->curatt->shift_out_time) : null;

                    $differenceInMinutes = $punchInTime && $shiftInTime ? $shiftInTime->diffInMinutes($punchInTime) : 0;
                    $differenceOutMinutes = $punchOutTime && $shiftOutTime ? $punchOutTime->diffInMinutes($shiftOutTime) : 0;

                    $work_difference = $punchInTime && $punchOutTime
                        ? $punchInTime->diffInMinutes($punchOutTime)
                        : null;

                    $shift_hrs = $shiftInTime && $shiftOutTime
                        ? $shiftInTime->diffInMinutes($shiftOutTime)
                        : 0;
                    $shift_half_hrs = $shift_hrs ? $shift_hrs / 2 : 0;
                    // 1. Check is allow single punch
                    if ($this->log->user->category->single_punch_allowed_present && $punchInTime && $punchInTime != null && $punchOutTime == null) {
                        $this->debug('Single Punch Allowed');

                        $this->curatt->is_absent = false;
                        $this->curatt->save();

                        $processTags = $this->curatt->process_tags();
                        $statusMaster = StatusMaster::where('code', $this->presentStatusCode())->firstOrFail();
                        $this->curatt->status_master_id = $statusMaster->id;
                        $this->curatt->save();

                        StatusMuster::where('user_id', $this->log->user->id)
                            ->where('is_locked', false)
                            ->where('date', $this->log->datetime->format('Y-m-d'))
                            ->update([
                                'status_master_id' => $statusMaster->id,
                                'day_count' => 1.0,
                            ]);

                        $processTags->where('name', 'Absent')->delete();
                    } else {
                        // 2. Check punch in time and out time
                        if (($punchInTime && $punchInTime != null) && ($punchOutTime && $punchOutTime != null)) {
                            $this->curatt->is_absent = false;
                            $this->curatt->save();

                            $processTags = $this->curatt->process_tags();

                            $processTags->where('name', 'Absent')->delete();

                            // 3. Check work hours with user work time]
                            if ($work_difference !== null && $work_difference < $shift_half_hrs && $shift_half_hrs > 0) {
                                $this->debug('Check User Work Time To Work Hours Less Than Time');

                                if ($this->halfdayRuleWorkHourFlag == false) {
                                    $this->curatt->is_half_day = true;
                                    $this->curatt->save();

                                    $processTags = $this->curatt->process_tags();
                                    $this->curatt->status_master_id = StatusMaster::where('code', 'PA')->first()->id;
                                    $this->curatt->save();

                                    StatusMuster::where('user_id', $this->log->user->id)
                                        ->where('is_locked', false)
                                        ->where('date', $this->log->datetime->format('Y-m-d'))
                                        ->update([
                                            'status_master_id' => StatusMaster::where('code', 'PA')->first()->id,
                                            'day_count' => 0.5,
                                        ]);

                                    $processTags->where('name', 'Half Day | Is First Half')->orWhere('name', 'Half Day | Is Second Half')->orWhere('name', 'Half Day')->delete();
                                    $processTags->create(['name' => 'Half Day', 'color' => 'danger', 'icon' => 'heroicon-o-document-duplicate']);
                                }
                            } else {
                                $this->debug('User Work Time Not Less Than To Work Hours Less Than Time');
                                if ($this->halfdayRuleWorkHourFlag == false) {
                                    if ($this->curatt->is_half_day) {
                                        $this->curatt->is_half_day = false;
                                        $this->curatt->save();

                                        $processTags = $this->curatt->process_tags();
                                        $processTags->where('name', 'Half Day')->delete();
                                    }
                                }
                            }

                            if ($this->absentRuleWorkHourFlag == false && $this->absentRuleLateFlag == false && $this->absentRuleEarlyFlag == false) {
                                if ($this->curatt->is_absent) {
                                    $this->curatt->is_absent = false;
                                    $this->curatt->save();

                                    $processTags = $this->curatt->process_tags();
                                    $processTags->where('name', 'Absent')->delete();
                                }
                            }
                        } else {
                            $this->debug('Not have user punch in time | out time');
                            $this->curatt->is_absent = true;
                            $this->curatt->save();

                            $this->curatt->status_master_id = StatusMaster::where('code', 'AA')->first()->id;
                            $this->curatt->save();

                            StatusMuster::where('user_id', $this->log->user->id)
                                ->where('is_locked', false)
                                ->where('date', $this->log->datetime->format('Y-m-d'))
                                ->update([
                                    'status_master_id' => StatusMaster::where('code', 'AA')->first()->id,
                                    'day_count' => 0.0,
                                ]);
                            $processTags = $this->curatt->process_tags();
                            $processTags->where('name', 'Absent')->delete();
                            $processTags->create(['name' => 'Absent', 'color' => 'danger', 'icon' => 'heroicon-o-document-duplicate']);
                        }
                    }
                } else {
                    $this->debug('Absent Rule is not calculate | User Shift not assign');
                    if ($this->curatt && $this->curatt->is_absent) {
                        $this->curatt->is_absent = false;
                        $this->curatt->save();

                        $processTags = $this->curatt->process_tags();
                        $processTags->where('name', 'Absent')->delete();
                    }
                }
            }

            $this->syncAbsentTimingFlags();
        }
    }

    public function checkEarlyGoingRule(): void
    {
        if ($this->curatt === null || $this->log->user === null) {
            $this->debug('Skipping early-going check because attendance or user is missing');

            return;
        }

        $coffApplicationDate = $this->curatt->date?->toDateString() ?? $this->log->datetime?->toDateString();
        $hasApprovedCoffApplication = $coffApplicationDate !== null
            && $this->approvedCoffApplicationForDate($coffApplicationDate) !== null;
        if (! $hasApprovedCoffApplication && $this->applySinglePunchPresentStatus(checkTimingRules: true)) {
            return;
        }

        if ($this->clearHalfWeekOffTimingFlag('early')) {
            return;
        }

        if ($this->shouldBypassTimingRules()) {
            $this->debug('Skipping early-going rule because the category bypasses timing rules');

            return;
        }

        if ($this->isFlexibleShift()) {
            $this->debug('Skipping early-going check for a flexible shift');
            $this->curatt->is_early = false;
            $this->curatt->save();
            $this->curatt->process_tags()->where('name', 'Early Going')->delete();

            return;
        }

        if ($this->normalizeNightShiftEndTime()) {
            $this->curatt->save();
        }
        $date = $this->log->datetime->format('Y-m-d');
        $leaveApplication = $this->approvedLeaveApplicationForDate($date);
        $coff = Coff::where('user_id', $this->log->user->id)
            ->where('from_date', '<=', $date)
            ->where('to_date', '>=', $date)
            ->first();
        $coffApplication = $coff === null
            ? $this->approvedCoffApplicationForDate($date)
            : null;

        $statusCode = $this->presentStatusCode();
        if ($leaveApplication !== null) {
            if (! $leaveApplication->is_first_half || $leaveApplication->to_date != $date) {
                return;
            }

            $statusCode = $this->leaveApplicationHalfStatusCode($leaveApplication, $date)
                ?? $leaveApplication->leave_type->code.'P';
        } elseif ($coff !== null) {
            if (! $coff->is_first_half || $coff->to_date != $date) {
                return;
            }

            $statusCode = 'COP';
        } elseif ($coffApplication !== null) {
            if (
                ! $coffApplication->is_first_half
                || $coffApplication->coff_to_date->toDateString() !== $date
            ) {
                return;
            }

            $statusCode = $this->coffApplicationPunchStatusCode($coffApplication, $date);
        }

        $updateStatusMuster = $leaveApplication === null && $coff === null && $coffApplication === null;
        $punchInTime = $this->curatt->in_time;
        if (
            $punchInTime !== null
            && $this->curatt->out_time === null
            && $this->log->user->category?->single_punch_allowed_present
        ) {
            $this->debug('Single Punch Allowed');
            $this->updateEarlyGoingAttendance($statusCode, false, false, true);

            return;
        }

        $earlyGoingRule = $this->log->user->early_going_rule;
        $ruleGraceMinutes = $earlyGoingRule !== null && (int) $earlyGoingRule->status === 1
            ? max(0, (int) $earlyGoingRule->ignore_early_going_minutes)
            : 0;
        $graceMinutes = $ruleGraceMinutes;

        if ($this->curatt->shift_out_time === null || $this->curatt->out_time === null) {
            $this->debug('Skipping early-going check because shift end or punch-out time is missing');
            $this->updateEarlyGoingAttendance($statusCode, false, $updateStatusMuster);

            return;
        }

        $shiftOutTime = Carbon::parse($this->curatt->shift_out_time);
        $punchOutTime = Carbon::parse($this->curatt->out_time);
        $earlyMinutes = $punchOutTime->lessThan($shiftOutTime)
            ? $punchOutTime->diffInMinutes($shiftOutTime)
            : 0;
        $isEarly = $earlyMinutes > $graceMinutes;

        $this->debug($isEarly
            ? 'Punch-out exceeds the applicable early-going grace period by '.$earlyMinutes.' minutes'
            : 'Punch-out is within the applicable early-going grace period');

        $this->updateEarlyGoingAttendance($statusCode, $isEarly, $updateStatusMuster);
    }

    private function updateEarlyGoingAttendance(string $statusCode, bool $isEarly, bool $updateStatusMuster, bool $forceStatusUpdate = false): void
    {
        $wasEarly = (bool) $this->curatt->is_early;

        if ($isEarly || $wasEarly || $forceStatusUpdate) {
            $this->curatt->is_early = $isEarly;
            if (! $this->curatt->is_half_day) {
                $statusMaster = StatusMaster::where('code', $statusCode)->firstOrFail();
                $this->curatt->status_master_id = $statusMaster->id;
                $this->curatt->save();

                if ($updateStatusMuster) {
                    StatusMuster::where('user_id', $this->log->user->id)
                        ->where('is_locked', false)
                        ->where('date', $this->log->datetime->format('Y-m-d'))
                        ->update([
                            'status_master_id' => $statusMaster->id,
                            'day_count' => $this->attendanceDayCount(),
                        ]);
                }
            } else {
                $this->curatt->save();
            }
        }

        $processTags = $this->curatt->process_tags();
        $processTags->where('name', 'Early Going')->delete();

        if ($isEarly) {
            $processTags->create(['name' => 'Early Going', 'color' => 'danger', 'icon' => 'heroicon-o-document-duplicate']);
        }
    }

    public function checkLateComingRule(): void
    {
        if ($this->curatt === null || $this->log->user === null) {
            $this->debug('Skipping late coming check because attendance or user is missing');

            return;
        }

        $coffApplicationDate = $this->curatt->date?->toDateString() ?? $this->log->datetime?->toDateString();
        $hasApprovedCoffApplication = $coffApplicationDate !== null
            && $this->approvedCoffApplicationForDate($coffApplicationDate) !== null;
        if (! $hasApprovedCoffApplication && $this->applySinglePunchPresentStatus(checkTimingRules: true)) {
            return;
        }

        if ($this->clearHalfWeekOffTimingFlag('late')) {
            return;
        }

        if ($this->shouldBypassTimingRules()) {
            $this->debug('Skipping late-coming rule because the category bypasses timing rules');

            return;
        }

        if ($this->isFlexibleShift()) {
            $this->debug('Skipping late-coming check for a flexible shift');
            $this->updateLateComingStatus(false);

            return;
        }

        if ($this->curatt->shift_in_time === null || $this->curatt->in_time === null) {
            $this->debug('Skipping late coming check because shift start or punch-in time is missing');
            $this->updateLateComingStatus(false);

            return;
        }

        $lateComingRule = $this->log->user->late_coming_rule;
        if ($lateComingRule === null || (int) $lateComingRule->status !== 1) {
            $this->debug('Skipping late coming check because the user has no active late-coming rule');
            $this->updateLateComingStatus(false);

            return;
        }

        $date = $this->log->datetime->format('Y-m-d');
        $leaveApplication = $this->approvedLeaveApplicationForDate($date);
        $coff = Coff::where('user_id', $this->log->user->id)
            ->where('from_date', '<=', $date)
            ->where('to_date', '>=', $date)
            ->first();
        $coffApplication = $coff === null
            ? $this->approvedCoffApplicationForDate($date)
            : null;

        $statusCode = $this->presentStatusCode();

        if ($leaveApplication !== null) {
            $statusCode = $this->leaveApplicationHalfStatusCode($leaveApplication, $date)
                ?? 'P'.$leaveApplication->leave_type->code;
        } elseif ($coff !== null) {
            $statusCode = 'PCO';
        } elseif ($coffApplication !== null) {
            $statusCode = $this->coffApplicationPunchStatusCode($coffApplication, $date);
        }

        $ruleGraceMinutes = max(0, (int) $lateComingRule->ignore_late_coming_minutes);
        $graceMinutes = $ruleGraceMinutes;
        $shiftInTime = Carbon::parse($this->curatt->shift_in_time);
        $punchInTime = Carbon::parse($this->curatt->in_time);
        $lateMinutes = $punchInTime->greaterThan($shiftInTime)
            ? $shiftInTime->diffInMinutes($punchInTime)
            : 0;
        $isLate = $lateMinutes > $graceMinutes;

        $this->debug($isLate
            ? 'Punch-in exceeds the applicable late-coming grace period by '.$lateMinutes.' minutes'
            : 'Punch-in is within the applicable late-coming grace period');

        $this->updateLateComingStatus($isLate, $statusCode);
    }

    private function updateLateComingStatus(bool $isLate, ?string $statusCode = null): void
    {
        $statusCode ??= $this->presentStatusCode();
        $this->curatt->is_late = $isLate;

        if ($isLate && ! $this->curatt->is_half_day) {
            $statusMaster = StatusMaster::where('code', $statusCode)->first();
            if ($statusMaster === null) {
                $this->debug('Cannot set late-coming status because status '.$statusCode.' was not found');
            } else {
                $this->curatt->status_master_id = $statusMaster->id;

                if (in_array($statusCode, ['PP', 'WOP', 'PWO', 'WHP'], true)) {
                    StatusMuster::where('user_id', $this->log->user->id)
                        ->where('is_locked', false)
                        ->where('date', $this->log->datetime->format('Y-m-d'))
                        ->update([
                            'status_master_id' => $statusMaster->id,
                            'day_count' => $this->attendanceDayCount(),
                        ]);
                }
            }
        }

        $this->curatt->save();

        $processTags = $this->curatt->process_tags();
        $processTags->where('name', 'Late Coming')->delete();

        if ($isLate) {
            $processTags->create(['name' => 'Late Coming', 'color' => 'danger', 'icon' => 'heroicon-o-document-duplicate']);
        }
    }

    public function checkOverTimeRule(): void
    {
        $this->debug('~~~Checking OverTime Rule');
        $this->curatt->row_overtime_minutes = 0;
        $this->curatt->total_overtime_minutes = 0;
        $user = $this->log->user;
        $overtimeRule = $user?->overtime_rule;
        $category = $user?->category;
        if ($category?->need_approval_for_overtime === false) {
            $this->curatt->approved_overtime_minutes = 0;
        }

        if ($category?->fix_work_hours) {
            $this->debug('Skipping overtime because fix work hours is enabled');
            $this->otFlag = false;
            $this->overtime_early = 0;
            $this->overtime_late = 0;
            $this->handleRegularHours();

            return;
        }

        if ($this->curatt->is_weekoff) {
            if ($category?->regular_ot_on_wo) {
                $this->calculateWeekOffOvertime($overtimeRule);
            } else {
                $this->debug('Skipping overtime on the week off because the category setting is disabled');
                $this->handleRegularHours();
            }

            return;
        }

        if ($this->isFlexibleShift()) {
            $this->debug('Skipping overtime calculation for a flexible shift');
            $this->otFlag = false;
            $this->overtime_early = 0;
            $this->overtime_late = 0;
            $this->curatt->is_over_time = false;
            $this->curatt->save();
            $this->curatt->process_tags()->where('name', 'Overtime')->delete();

            return;
        }

        if (! $this->curatt->shift_in_time || ! $this->curatt->shift_out_time) {
            $this->debug('Skipping overtime calculation because attendance has no shift times');
            $this->curatt->save();

            return;
        }

        if ($this->normalizeNightShiftEndTime()) {
            $this->curatt->save();
        }
        $this->otFlag = false;
        $this->overtime_early = 0;
        $this->overtime_late = 0;

        if (! $this->curatt->in_time || ! $this->curatt->out_time) {
            $this->debug('Overtime cannot be calculated without both in and out punches');
            $this->handleRegularHours();

            return;
        }

        $shiftInTime = Carbon::parse($this->curatt->shift_in_time);
        $shiftOutTime = Carbon::parse($this->curatt->shift_out_time);
        $punchInTime = Carbon::parse($this->curatt->in_time);
        $punchOutTime = Carbon::parse($this->curatt->out_time);

        if ($overtimeRule) {
            $this->debug(sprintf(
                'Using overtime rule #%d: ignore early coming %d min, ignore late coming %d min, ignore late going %s (%d min), ignore overtime %d min',
                $overtimeRule->id,
                $overtimeRule->ignoreEarlyComingMinutesValue(),
                $overtimeRule->ignoreLateComingMinutesValue(),
                $overtimeRule->ignore_late_going ? 'enabled' : 'disabled',
                (int) round((float) $overtimeRule->ignore_late_going_overtime),
                (int) round((float) $overtimeRule->ignore_overtime),
            ));

            $earlyMinutes = max(0, (int) floor(($shiftInTime->getTimestamp() - $punchInTime->getTimestamp()) / 60));
            $lateMinutes = max(0, (int) floor(($punchInTime->getTimestamp() - $shiftInTime->getTimestamp()) / 60));
            $lateGoingMinutes = max(0, (int) floor(($punchOutTime->getTimestamp() - $shiftOutTime->getTimestamp()) / 60));
            $earlyGoingMinutes = max(0, (int) floor(($shiftOutTime->getTimestamp() - $punchOutTime->getTimestamp()) / 60));
            $totalMinutes = $overtimeRule->calculateOvertimeMinutes(
                $earlyMinutes,
                $lateMinutes,
                $lateGoingMinutes,
                $earlyGoingMinutes,
            );
            $this->curatt->row_overtime_minutes = $totalMinutes;
            $comingMinutes = $overtimeRule->adjustedComingMinutes($earlyMinutes, $lateMinutes);

            $this->overtime_early = $comingMinutes['early'];
            $this->overtime_late = $comingMinutes['late'];
            $this->debug('After shift overtime minutes: '.$lateGoingMinutes);
            $this->debug(sprintf(
                'Overtime inputs: early coming %d, late coming %d, late going %d, early going %d; adjusted coming: early %d, late %d',
                $earlyMinutes,
                $lateMinutes,
                $lateGoingMinutes,
                $earlyGoingMinutes,
                $comingMinutes['early'],
                $comingMinutes['late'],
            ));
            $this->debug('Final row overtime after all rule deductions: '.$this->curatt->row_overtime_minutes);

            $slabs = $overtimeRule->overtime_slabs()
                ->get()
                ->sortByDesc(static fn (OvertimeSlab $slab): ?int => $slab->valueFromMinutes())
                ->values();

            if ($slabs->isEmpty()) {
                $this->debug('No overtime slabs configured; using final row overtime as total overtime');
                if ($this->curatt->row_overtime_minutes > 0) {
                    $this->handleOvertime(null, $this->curatt->row_overtime_minutes);
                    $this->otFlag = true;

                    return;
                }

                $this->handleRegularHours();

                return;
            }

            $slab = $slabs->first(fn ($overtimeSlab): bool => $this->curatt->row_overtime_minutes > 0
                && $overtimeSlab->containsMinutes($this->curatt->row_overtime_minutes));

            if ($slab) {
                if ($slab->headValueInMinutes() === 0) {
                    $this->debug('Matching overtime slab awards zero minutes; no overtime credited');
                    $this->handleRegularHours();

                    return;
                }

                $this->handleOvertime($slab, $this->curatt->row_overtime_minutes);
                $this->otFlag = true;

                return;
            }

            $this->handleRegularHours();

            return;
        }

        if (! $category) {
            $this->debug('No overtime rule or category is configured for the user');
            $this->handleRegularHours();

            return;
        }

        $earlyMinutes = max(0, (int) floor(($shiftInTime->getTimestamp() - $punchInTime->getTimestamp()) / 60));
        $lateMinutes = max(0, (int) floor(($punchInTime->getTimestamp() - $shiftInTime->getTimestamp()) / 60));
        $lateGoingMinutes = max(0, (int) floor(($punchOutTime->getTimestamp() - $shiftOutTime->getTimestamp()) / 60));
        $earlyGoingMinutes = max(0, (int) floor(($shiftOutTime->getTimestamp() - $punchOutTime->getTimestamp()) / 60));

        $this->overtime_early = $earlyMinutes;
        $this->overtime_late = $lateMinutes;
        $totalMinutes = max(0, $earlyMinutes + $lateGoingMinutes - $lateMinutes - $earlyGoingMinutes);
        $this->debug('Calculated overtime minutes before category skip: '.$totalMinutes);

        if ($category->skip_overtime) {
            $skipMinutes = ((int) $category->skip_overtime->format('H') * 60) + (int) $category->skip_overtime->format('i');
            $totalMinutes = max(0, $totalMinutes - $skipMinutes);
            $this->debug('Overtime after applying category skip: '.$totalMinutes.' minutes');
        }
        $this->curatt->row_overtime_minutes = $totalMinutes;

        if ($totalMinutes > 0) {
            $this->debug('User get overtime '.sprintf('%02d:%02d', intdiv($totalMinutes, 60), $totalMinutes % 60).' Hour');
            $this->markOvertime($totalMinutes);
            $this->otFlag = true;

            return;
        }

        $this->handleRegularHours();
    }

    private function handleOvertime(?OvertimeSlab $overtimeSlab, int $totalMinutes): void
    {
        $overtimeMinutes = $overtimeSlab?->headValueInMinutes() ?? $totalMinutes;
        $this->debug($overtimeSlab
            ? 'User get overtime '.$overtimeSlab->formattedHeadValue().' Hour'
            : 'User get overtime '.sprintf('%02d:%02d', intdiv($overtimeMinutes, 60), $overtimeMinutes % 60).' Hour (no slab configured)');
        $this->markOvertime($overtimeMinutes);
    }

    private function markOvertime(int $totalMinutes): void
    {
        if (
            $this->curatt->is_holiday
            && $this->log->user?->category?->give_double_ot_in_public_holiday
        ) {
            $totalMinutes *= 2;
            $this->debug('Doubled final overtime because the category doubles overtime on public holidays');
        }

        if ($this->curatt->is_weekoff || $this->curatt->is_holiday) {
            $coffDays = $this->calculateWeekOffHolidayCOffDays((int) $this->curatt->work_time);
            $this->curatt->c_off_days = $coffDays;
        } else {
            $coffDays = $this->calculateOvertimeCOffDays($totalMinutes);
        }
        $this->setCoffCreditDays($coffDays);

        $overtimeStatus = StatusMaster::where('code', 'PPO')->firstOrFail();
        $this->curatt->status_master_id = $overtimeStatus->id;
        $this->curatt->is_over_time = true;
        $this->curatt->total_overtime_minutes = $totalMinutes;
        if ($this->log->user?->category?->need_approval_for_overtime === false) {
            $this->curatt->approved_overtime_minutes = $totalMinutes;
        }
        $this->curatt->save();

        StatusMuster::where('user_id', $this->log->user->id)
            ->where('is_locked', false)
            ->where('date', $this->log->datetime->format('Y-m-d'))
            ->update([
                'status_master_id' => $overtimeStatus->id,
                'day_count' => $this->attendanceDayCount(),
            ]);

        $processTags = $this->curatt->process_tags();
        $processTags->where('name', 'Overtime')->delete();
        $processTags->create(['name' => 'Overtime', 'color' => 'danger', 'icon' => 'heroicon-o-document-duplicate']);
    }

    private function handleRegularHours(): void
    {
        $this->debug('User does not qualify for overtime');
        if ($this->curatt->is_weekoff || $this->curatt->is_holiday) {
            $coffDays = $this->calculateWeekOffHolidayCOffDays((int) $this->curatt->work_time);
            $this->curatt->c_off_days = $coffDays;
        } else {
            $coffDays = 0.0;
        }
        $this->setCoffCreditDays($coffDays);
        $this->curatt->is_over_time = false;
        $this->curatt->total_overtime_minutes = 0;
        if ($this->log->user?->category?->need_approval_for_overtime === false) {
            $this->curatt->approved_overtime_minutes = 0;
        }
        $this->curatt->save();

        $processTags = $this->curatt->process_tags();
        $processTags->where('name', 'Overtime')->delete();
    }

    // TODO: Add method to check today leave or not

    public function createOrUpdateInOutMuster(): void
    {
        if (! $this->log->is_ignored) {
            $this->debug('~~~Creating or updating in out muster');
            if ($this->log->is_manual) {
                if ($this->log->is_out) {
                    $this->handelFixedOut();
                } else {
                    $this->handelFixedIn();
                }
            } elseif ($this->machine?->access_direction == 'in' || $this->machine?->access_direction == '1') {
                $this->handelFixedIn();
            } elseif ($this->machine?->access_direction == 'out' || $this->machine?->access_direction == '2') {
                $this->handelFixedOut();
            } else {
                if ($this->log->is_out) {
                    $this->handelFixedOut();
                } else {
                    $this->handelFixedIn();
                }
            }
        } else {
            $this->debug('In/Out punch is duplicate, not create or update InOut Muster');
        }
    }

    public function syncAttendanceWorkTime(): void
    {
        if ($this->curatt === null || $this->log->user === null) {
            return;
        }

        $inTime = $this->curatt->in_time ? Carbon::parse($this->curatt->in_time) : null;
        $outTime = $this->curatt->out_time ? Carbon::parse($this->curatt->out_time) : null;
        $category = $this->log->user->category;

        if ($category?->ignore_before_after_shift_punch) {
            [$inTime, $outTime] = $this->limitPunchesToShift($inTime, $outTime);
            $this->curatt->in_time = $inTime;
            $this->curatt->out_time = $outTime;
        }

        $workTime = $inTime !== null && $outTime !== null && $outTime->greaterThan($inTime)
            ? $this->roundedMinutesBetween($inTime, $outTime)
            : 0;

        $workTime = max(0, (int) $workTime);
        if ($category?->ignore_break_in_attendance) {
            $breakMinutes = $this->breakMinutesToDeduct($inTime, $outTime);
            $workTime = max(0, $workTime - $breakMinutes);
            $this->debug('Deducted '.$breakMinutes.' break minutes from attendance work time');
        }

        $workTime = $this->fixedWorkTime($workTime);
        $this->curatt->work_time = $workTime;
        $coffDays = $this->calculateWeekOffHolidayCOffDays($workTime);
        $this->curatt->c_off_days = $coffDays;
        $this->setCoffCreditDays($coffDays);
        $this->curatt->save();
        $this->syncApprovedCoffApplicationStatus();
        $this->syncApprovedLeaveApplicationStatus();
        $this->debug('Updated attendance work time to '.$this->curatt->work_time.' minutes');
    }

    private function shouldBypassTimingRules(): bool
    {
        return (bool) ($this->log->user?->category?->bypass_timing_rule ?? false);
    }

    private function applySinglePunchPresentStatus(bool $checkTimingRules = false): bool
    {
        if (! $this->hasSinglePunch()) {
            return false;
        }

        $date = $this->curatt->date?->toDateString() ?? $this->log->datetime->toDateString();
        $leaveApplication = $this->approvedLeaveApplicationForDate($date);
        if (
            $leaveApplication !== null
            && $this->leaveApplicationHalfStatusCode($leaveApplication, $date) !== null
        ) {
            $this->debug('Skipping generic single-punch status because an approved half-leave application controls this date');

            return false;
        }

        $category = $this->log->user?->category;

        if ($category?->single_punch_allowed_half_day) {
            $this->curatt->process_tags()
                ->whereIn('name', [
                    'Half Day | Is First Half',
                    'Half Day | Is Second Half',
                    'Half Day',
                    'Absent',
                ])
                ->delete();

            $this->applyHalfDayResult('PA', 'Half Day');
            $this->debug('Single punch is treated as half day');

            return ! $checkTimingRules;
        }

        if (! $category?->single_punch_allowed_present) {
            if ($category?->single_punch_allowed_half_day !== false) {
                return false;
            }

            $this->debug('Skipping half-day and absent rules because attendance has only one punch');

            return ! $checkTimingRules;
        }

        $statusCode = $this->presentStatusCode();
        $statusMaster = StatusMaster::where('code', $statusCode)->firstOrFail();
        $this->curatt->is_late = false;
        $this->curatt->is_early = false;
        $this->curatt->is_half_day = false;
        $this->curatt->is_absent = false;
        $this->curatt->status_master_id = $statusMaster->id;
        $this->curatt->save();

        StatusMuster::where('user_id', $this->log->user->id)
            ->where('is_locked', false)
            ->whereDate('date', $date)
            ->update([
                'status_master_id' => $statusMaster->id,
                'day_count' => 1,
            ]);

        $this->curatt->process_tags()
            ->whereIn('name', [
                'Late Coming',
                'Early Going',
                'Half Day | Is First Half',
                'Half Day | Is Second Half',
                'Half Day',
                'Absent',
            ])
            ->delete();

        $this->debug('Single punch is treated as present; timing rules were skipped');

        return true;
    }

    private function hasSinglePunch(): bool
    {
        return ($this->curatt->in_time !== null) !== ($this->curatt->out_time !== null);
    }

    /**
     * @return array{0: ?Carbon, 1: ?Carbon}
     */
    private function limitPunchesToShift(?Carbon $inTime, ?Carbon $outTime): array
    {
        if ($this->curatt->shift_in_time === null || $this->curatt->shift_out_time === null) {
            return [$inTime, $outTime];
        }

        $shiftInTime = Carbon::parse($this->curatt->shift_in_time);
        $shiftOutTime = Carbon::parse($this->curatt->shift_out_time);
        if ($this->curatt->is_night_shift && $shiftOutTime->lessThanOrEqualTo($shiftInTime)) {
            $shiftOutTime->addDay();
        }

        if ($inTime !== null) {
            $inTime = $inTime->max($shiftInTime)->min($shiftOutTime);
        }
        if ($outTime !== null) {
            $outTime = $outTime->max($shiftInTime)->min($shiftOutTime);
        }

        return [$inTime, $outTime];
    }

    private function roundedMinutesBetween(Carbon $start, Carbon $end): int
    {
        return max(0, (int) round(abs($start->diffInSeconds($end)) / 60));
    }

    private function fixedWorkTime(int $workTime): int
    {
        $category = $this->log->user?->category;
        if (! $category?->fix_work_hours) {
            return $workTime;
        }

        if ($category->fix_work_hours_as_per_shift) {
            if ($this->curatt->shift_in_time === null || $this->curatt->shift_out_time === null) {
                return $workTime;
            }

            $shiftInTime = Carbon::parse($this->curatt->shift_in_time);
            $shiftOutTime = Carbon::parse($this->curatt->shift_out_time);
            if ($this->curatt->is_night_shift && $shiftOutTime->lessThanOrEqualTo($shiftInTime)) {
                $shiftOutTime->addDay();
            }
            $shiftMinutes = (int) $shiftInTime->diffInMinutes($shiftOutTime);
            if ($workTime <= $shiftMinutes) {
                return $workTime;
            }

            $this->debug('Capped work time to the assigned shift duration of '.$shiftMinutes.' minutes');

            return $shiftMinutes;
        }

        $fixedMinutes = $this->durationValueToMinutes($category->fix_work_hours_value);
        if ($fixedMinutes === null || $workTime <= $fixedMinutes) {
            if ($fixedMinutes === null) {
                $this->debug('Fix work hours is enabled but its configured value is invalid; retaining calculated work time');
            }

            return $workTime;
        }

        $this->debug('Replaced work time with the configured '.$fixedMinutes.' minute value');

        return $fixedMinutes;
    }

    private function breakMinutesToDeduct(?Carbon $inTime, ?Carbon $outTime): int
    {
        $shift = $this->curatt->shift;
        if (
            $inTime === null
            || $outTime === null
            || $shift?->brack_start_time === null
            || $shift?->brack_end_time === null
            || $this->curatt->shift_in_time === null
        ) {
            return 0;
        }

        $shiftInTime = Carbon::parse($this->curatt->shift_in_time);
        $breakStart = Carbon::parse($shift->brack_start_time)
            ->setDate($shiftInTime->year, $shiftInTime->month, $shiftInTime->day);
        $breakEnd = Carbon::parse($shift->brack_end_time)
            ->setDate($shiftInTime->year, $shiftInTime->month, $shiftInTime->day);
        if ($breakStart->lessThanOrEqualTo($shiftInTime)) {
            $breakStart->addDay();
        }
        if ($breakEnd->lessThanOrEqualTo($breakStart)) {
            $breakEnd->addDay();
        }

        $scheduledOverlap = $this->overlapMinutes($inTime, $outTime, $breakStart, $breakEnd);
        if ($scheduledOverlap === 0) {
            return 0;
        }

        $logs = AttendanceLog::query()
            ->where('user_id', $this->log->user->id)
            ->where('is_ignored', false)
            ->whereBetween('datetime', [$inTime, $outTime])
            ->orderBy('datetime')
            ->orderBy('id')
            ->get(['datetime', 'is_out']);

        $pendingOutTime = null;
        $actualBreakMinutes = 0;
        $foundBreakPair = false;
        foreach ($logs as $punch) {
            $punchTime = Carbon::parse($punch->datetime);
            if ($punch->is_out) {
                $pendingOutTime = $punchTime;

                continue;
            }

            if ($pendingOutTime !== null && $punchTime->greaterThan($pendingOutTime)) {
                $overlap = $this->overlapMinutes($pendingOutTime, $punchTime, $breakStart, $breakEnd);
                if ($overlap > 0) {
                    $foundBreakPair = true;
                    $actualBreakMinutes += $overlap;
                }
            }
            $pendingOutTime = null;
        }

        return $foundBreakPair
            ? min($scheduledOverlap, $actualBreakMinutes)
            : $scheduledOverlap;
    }

    private function overlapMinutes(Carbon $start, Carbon $end, Carbon $windowStart, Carbon $windowEnd): int
    {
        $overlapStart = $start->max($windowStart);
        $overlapEnd = $end->min($windowEnd);

        return $overlapEnd->greaterThan($overlapStart)
            ? (int) $overlapStart->diffInMinutes($overlapEnd)
            : 0;
    }

    private function calculateWeekOffHolidayCOffDays(int $workTime): float
    {
        $category = $this->log->user?->category;
        if (
            ! $category?->is_eligible_for_c_off
            || $workTime <= 0
        ) {
            return 0.0;
        }

        $isPaidHoliday = (bool) $this->curatt->is_holiday && (bool) $category->is_holiday_paid;
        $isPaidWeekOff = (bool) $this->curatt->is_weekoff && (bool) $category->is_week_off_paid;
        if (! $isPaidHoliday && ! $isPaidWeekOff) {
            return 0.0;
        }

        $workedMinutes = $workTime;
        $creditDays = 0.0;
        foreach ($category->c_off_against_wo_hl_slabs()->orderBy('id')->get() as $slab) {
            $fromMinutes = $this->timeValueToMinutes($slab->getRawOriginal('from_time'));
            $toMinutes = $this->timeValueToMinutes($slab->getRawOriginal('to_time'));
            if (
                ($fromMinutes === null || $workedMinutes >= $fromMinutes)
                && ($toMinutes === null || $workedMinutes <= $toMinutes)
            ) {
                $creditDays = (float) ($slab->credit_days ?? 0);
                break;
            }
        }

        if ($this->curatt->is_holiday && $category->give_double_coff_in_public_holiday) {
            $creditDays *= 2;
            $this->debug('Doubled C-Off credit because the category doubles C-Off on public holidays');
        }

        $this->debug('Calculated '.$creditDays.' C-Off credit days from '.$workedMinutes.' worked minutes');

        return $creditDays;
    }

    private function calculateOvertimeCOffDays(int $overtimeMinutes): float
    {
        $category = $this->log->user?->category;
        if (! $category?->is_eligible_for_c_off || $overtimeMinutes <= 0) {
            return 0.0;
        }

        foreach ($category->c_off_against_ot_slabs()->orderBy('id')->get() as $slab) {
            $fromMinutes = $this->durationValueToMinutes($slab->getRawOriginal('from_hours'));
            $toMinutes = $this->durationValueToMinutes($slab->getRawOriginal('to_hours'));
            if (
                ($fromMinutes === null || $overtimeMinutes >= $fromMinutes)
                && ($toMinutes === null || $overtimeMinutes <= $toMinutes)
            ) {
                $creditDays = (float) ($slab->credit_days ?? 0);
                $this->debug('Calculated '.$creditDays.' C-Off credit days from '.$overtimeMinutes.' credited overtime minutes');

                return $creditDays;
            }
        }

        $this->debug('No C-Off overtime slab matched '.$overtimeMinutes.' credited overtime minutes');

        return 0.0;
    }

    private function setCoffCreditDays(float $creditDays): void
    {
        $this->curatt->is_coff = $creditDays > 0;
        $this->curatt->coff_credit_dayes = $creditDays;
    }

    private function timeValueToMinutes(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (preg_match('/^(\d{1,3}):([0-5]\d)(?::[0-5]\d)?$/', (string) $value, $matches) !== 1) {
            return null;
        }

        return ((int) $matches[1] * 60) + (int) $matches[2];
    }

    private function durationValueToMinutes(mixed $value): ?int
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }

        $duration = trim((string) $value);
        if ($duration === '') {
            return null;
        }

        if (str_contains($duration, ':')) {
            return $this->timeValueToMinutes($duration);
        }

        if (! is_numeric($duration) || (float) $duration < 0) {
            return null;
        }

        return (int) round((float) $duration * 60);
    }

    private function calculateWeekOffOvertime(?OvertimeRule $overtimeRule): void
    {
        $weekOffType = $this->currentWeekOffType();
        $workMinutes = max(0, (int) $this->curatt->work_time);
        if (in_array($weekOffType, [2, 3], true)) {
            $periods = $this->halfWeekOffPeriods();
            $punchInTime = $this->curatt->in_time ? Carbon::parse($this->curatt->in_time) : null;
            $punchOutTime = $this->curatt->out_time ? Carbon::parse($this->curatt->out_time) : null;

            if ($periods === null || $punchInTime === null || $punchOutTime === null) {
                $this->debug('Cannot calculate half-day week-off overtime because punches or shift half boundaries are missing');
                $workMinutes = 0;
            } else {
                $workMinutes = $this->workedMinutesWithin($punchInTime, $punchOutTime, $periods['weekoff']);
                $this->debug('Week-off half work time counted as overtime: '.$workMinutes.' minutes');
            }
        }

        if ($workMinutes === 0) {
            $this->debug('No work time recorded on the week off; no overtime awarded');
            $this->handleRegularHours();

            return;
        }

        $this->curatt->row_overtime_minutes = $workMinutes;
        $this->debug('Week-off work time counted as overtime: '.$workMinutes.' minutes');

        if ($overtimeRule !== null) {
            $slabs = $overtimeRule->overtime_slabs()
                ->get()
                ->sortByDesc(static fn (OvertimeSlab $slab): ?int => $slab->valueFromMinutes())
                ->values();
            if ($slabs->isEmpty()) {
                $this->handleOvertime(null, $workMinutes);
                $this->otFlag = true;

                return;
            }

            $slab = $slabs->first(fn (OvertimeSlab $overtimeSlab): bool => $overtimeSlab->containsMinutes($workMinutes));
            if ($slab !== null) {
                $this->handleOvertime($slab, $workMinutes);
                $this->otFlag = true;

                return;
            }

            $this->handleRegularHours();

            return;
        }

        $this->markOvertime($workMinutes);
        $this->otFlag = true;
    }

    public function handelFixedIn(): void
    {
        $existing = InOutMuster::year($this->f_years)
            ->where('in_log_id', $this->log->id)
            ->where('is_locked', false)
            ->first();

        if ($existing) {
            $this->debug('Updating InOutMuster #'.$existing->id.' from its existing IN log');
            $existing->date = $this->attendance_date;
            $existing->area_id = $this->area?->id;
            $existing->shift_id = $this->shift?->id;
            $existing->in_time = $this->log->datetime;

            if ($existing->out_time !== null && $existing->out_time->lt($this->log->datetime)) {
                $existing->out_time = null;
                $existing->out_log_id = null;
            }

            $existing->check_time = $existing->out_time !== null
                && $existing->out_time->gt($this->log->datetime)
                ? $existing->out_time
                : $this->log->datetime;
            $existing->work_time = $existing->out_time === null
                ? null
                : $this->roundedMinutesBetween($this->log->datetime, $existing->out_time);
            $existing->save();

            return;
        }

        $updating = $this->queryFixedInEntry($this->f_years);

        if ($updating) {
            if ($updating->in_time == null && $updating->area_id == $this->area?->id) {
                $this->debug('Updating InOutMuster #'.$updating->id);
                $updating->in_time = $this->log->datetime;
                $updating->in_log_id = $this->log->id;
                if ($updating->check_time->lt($this->log->datetime)) {
                    $updating->check_time = $this->log->datetime;
                }
                $updating->work_time = $updating->out_time === null
                    ? null
                    : $this->roundedMinutesBetween($this->log->datetime, $updating->out_time);
                $updating->save();
                $muster = $updating;
            } elseif ($updating->in_time != null && $updating->in_time->eq($this->log->datetime) && $updating->area_id == $this->area?->id) {
                $this->debug('InOutMuster #'.$updating->id.' is already updated');
                $muster = $updating;
            } elseif ($updating->in_time != null && $updating->in_time->lt($this->log->datetime) && $updating->area_id == $this->area?->id) {
                if ($updating->out_time != null && $updating->out_time->gt($this->log->datetime)) {

                    $out_time = $updating->out_time;
                    $out_log_id = $updating->out_log_id;
                    $updating->check_time = $updating->in_time;
                    $updating->out_time = null;
                    $updating->out_log_id = null;
                    $updating->work_time = null;
                    $updating->save();
                    $this->debug('Updating InOutMuster TO OUT BLANK FOR MOVE TO NEW. OLD IS #'.$updating->id);
                    $muster = InOutMuster::year($this->f_years)->updateOrCreate(
                        [
                            'user_id' => $this->log->user->id,
                            'date' => $this->attendance_date, // $this->log->datetime->toDateString(),
                            'area_id' => $this->area?->id,
                            'in_time' => $this->log->datetime,
                            'in_log_id' => $this->log->id,
                            'is_locked' => false,
                        ],
                        [

                            'shift_id' => $this->shift?->id,
                            'check_time' => $out_time,
                            'out_time' => $out_time,
                            'out_log_id' => $out_log_id,
                            'work_time' => $this->roundedMinutesBetween($this->log->datetime, $out_time),
                            'is_locked' => false,
                            'has_error' => false,
                            'remarks' => null,
                        ]
                    );
                    $this->debug('InOutMuster created : #'.$muster->id);
                } else {
                    $this->debug('Creating new InOutMuster because of in time is less than previous in time');
                    $muster = InOutMuster::year($this->f_years)->updateOrCreate([
                        'user_id' => $this->log->user->id,
                        'area_id' => $this->area?->id,
                        'date' => $this->attendance_date, // $this->log->datetime->toDateString(),
                        'in_time' => $this->log->datetime,
                        'in_log_id' => $this->log->id,
                        'is_locked' => false,
                    ], [
                        'check_time' => $this->log->datetime,
                        'shift_id' => $this->shift?->id,
                        // 'out_time' => null,
                        // 'out_log_id' => null,
                        // 'work_time' => null,
                        'is_locked' => false,
                        'has_error' => false,
                        'remarks' => null,
                    ]);
                    $this->debug('InOutMuster created : '.$muster->id);
                }
            } else {
                $this->debug('Creating new InOutMuster because of in time is greater than previous in time');
                $this->debug('InOutMuster #'.$updating->id.'|IN:'.$updating->in_time.'|OUT:'.$updating->out_time.'|CHECK:'.$updating->check_time);
                $muster = InOutMuster::year($this->f_years)->updateOrCreate([
                    'user_id' => $this->log->user->id,
                    'area_id' => $this->area?->id,
                    'date' => $this->attendance_date, // $this->log->datetime->toDateString(),
                    'in_time' => $this->log->datetime,
                    'in_log_id' => $this->log->id,
                    'is_locked' => false,
                ], [

                    'check_time' => $this->log->datetime,
                    'shift_id' => $this->shift?->id,
                    // 'out_time' => null,
                    // 'out_log_id' => null,
                    // 'work_time' => null,
                    'is_locked' => false,
                    'has_error' => false,
                    'remarks' => null,
                ]);
                $this->debug('InOutMuster created : '.$muster->id);
            }
        } else {
            $muster = InOutMuster::year($this->f_years)->updateOrCreate([
                'user_id' => $this->log->user->id,
                'area_id' => $this->area?->id,
                'date' => $this->attendance_date, // $this->log->datetime->toDateString(),
                'in_time' => $this->log->datetime,
                'in_log_id' => $this->log->id,
                'is_locked' => false,
            ], [
                'shift_id' => $this->shift?->id,
                'check_time' => $this->log->datetime,
                // 'out_time' => null,
                // 'out_log_id' => null,
                // 'work_time' => null,
                'is_locked' => false,
                'has_error' => false,
                'remarks' => null,
            ]);
            $this->debug('InOutMuster created : '.$muster->id);
        }
    }

    public function queryFixedInEntry($year)
    {
        // dd($this->log->datetime);
        $inquery = InOutMuster::year($year)
            ->where('user_id', $this->log->user->id)
            ->where('area_id', $this->area?->id)
            ->where('is_locked', false)
            ->where('check_time', '>=', $this->log->datetime)
            // ->where(function (Builder $query) {
            //     $query->where('check_time', '>=', $this->log->datetime)
            //         ->orWhere('in_time', '<=', $this->log->datetime);
            // })
            ->where('check_time', '<=', $this->log->datetime->copy()->addDay()->endOfDay())
            ->where(function (Builder $query) {
                $query->whereNULL('in_time')->orWhere('in_time', '<=', $this->log->datetime);
            })
            ->orderBy('check_time', 'asc')
            ->limit(1)
            ->first();
        // $this->debug('Query:' . DB::getQueryLog()[0]['query'] . ' Bindings:' . json_encode(DB::getQueryLog()[0]['bindings']));
        // dd($inquery);
        $this->debug('InQueryResult : '.($inquery ? $inquery->id : 'NULL'));

        return $inquery;
    }

    public function handelFixedOut()
    {
        $updating = $this->queryFixedOutEntry($this->f_years);
        if ($updating) {
            if ($updating->out_time == null && $updating->area_id == $this->area?->id) {
                $this->debug('Updating InOutMuster #'.$updating->id);
                $updating->out_time = $this->log->datetime;
                $updating->out_log_id = $this->log->id;
                if ($updating->check_time->lt($this->log->datetime)) {
                    $updating->check_time = $this->log->datetime;
                }
                $updating->work_time = $updating->in_time === null
                    ? null
                    : $updating->in_time->diffInMinutes($this->log->datetime);
                $updating->save();
                $muster = $updating;
            } elseif ($updating->out_time != null && $updating->out_time->eq($this->log->datetime) && $updating->area_id == $this->area?->id) {
                $this->debug('InOutMuster #'.$updating->id.' is already updated');
                $muster = $updating;
            } elseif ($updating->out_time != null && $updating->out_time->gt($this->log->datetime) && $updating->area_id == $this->area?->id) {
                if ($updating->in_time != null && $updating->in_time->lt($this->log->datetime)) {
                    $in_time = $updating->in_time;
                    $in_log_id = $updating->in_log_id;
                    $updating->in_time = null;
                    $updating->in_log_id = null;
                    $updating->work_time = null;
                    $updating->save();
                    $this->debug('Updating InOutMuster TO IN BLANK FOR MOVE TO NEW #'.$updating->id);
                    $muster = InOutMuster::year($this->f_years)->updateOrCreate(
                        [
                            'user_id' => $this->log->user->id,
                            'area_id' => $this->area?->id,
                            'date' => $this->attendance_date, // $this->log->datetime->toDateString(),
                            'out_time' => $this->log->datetime,
                            'out_log_id' => $this->log->id,
                            'is_locked' => false,
                        ],
                        [

                            'shift_id' => $this->shift?->id,
                            'check_time' => $this->log->datetime,
                            'in_time' => $in_time,
                            'in_log_id' => $in_log_id,
                            'work_time' => $in_time->diffInMinutes($this->log->datetime),
                            'is_locked' => false,
                            'has_error' => false,
                            'remarks' => null,
                        ]
                    );
                    $this->debug('InOutMuster created : #'.$muster->id);
                } else {
                    $this->debug('Creating new InOutMuster because of out time is greater than previous out time');
                    $muster = InOutMuster::year($this->f_years)->updateOrCreate([
                        'user_id' => $this->log->user->id,
                        'area_id' => $this->area?->id,
                        'out_time' => $this->log->datetime,
                        'out_log_id' => $this->log->id,
                        'is_locked' => false,
                    ], [

                        'shift_id' => $this->shift?->id,
                        'date' => $this->attendance_date, // $this->log->datetime->toDateString(),
                        'check_time' => $this->log->datetime,
                        // 'in_time' => null,
                        // 'in_log_id' => null,
                        // 'work_time' => null,
                        'is_locked' => false,
                        'has_error' => false,
                        'remarks' => null,
                    ]);
                    $this->debug('InOutMuster created : '.$muster->id);
                }
            } else {
                $this->debug('Creating new InOutMuster because of out time is less than previous out time');
                $muster = InOutMuster::year($this->f_years)->updateOrCreate([
                    'user_id' => $this->log->user->id,
                    'area_id' => $this->area?->id,
                    'out_time' => $this->log->datetime,
                    'out_log_id' => $this->log->id,
                    'is_locked' => false,
                ], [

                    'date' => $this->attendance_date, // $this->log->datetime->toDateString(),
                    'shift_id' => $this->shift?->id,
                    'check_time' => $this->log->datetime,
                    // 'in_time' => null,
                    // 'in_log_id' => null,
                    // 'work_time' => null,
                    'is_locked' => false,
                    'has_error' => false,
                    'remarks' => null,
                ]);
                $this->debug('InOutMuster created : '.$muster->id);
            }
        } else {
            $muster = InOutMuster::year($this->f_years)->updateOrCreate([
                'user_id' => $this->log->user->id,
                'area_id' => $this->area?->id,
                'date' => $this->attendance_date, // $this->log->datetime->toDateString(),
                'out_time' => $this->log->datetime,
                'out_log_id' => $this->log->id,
                'is_locked' => false,
            ], [
                'shift_id' => $this->shift?->id,
                'check_time' => $this->log->datetime,
                // 'in_time' => null,
                // 'in_log_id' => null,
                // 'work_time' => null,
                'is_locked' => false,
                'has_error' => false,
                'remarks' => null,
            ]);
            $this->debug('InOutMuster created : '.$muster->id);
        }
    }

    public function queryFixedOutEntry($year)
    {
        $this->debug('Querying InOutMuster for year '.$year);

        $outmuster = InOutMuster::year($year)
            ->where('user_id', $this->log->user->id)
            ->where('area_id', $this->area?->id)
            ->where('is_locked', false)
            ->whereNotNull('in_time')
            ->where('in_time', '<=', $this->log->datetime)
            ->where(function (Builder $query) {
                $query->whereNull('out_time')
                    ->orWhere('out_time', '>=', $this->log->datetime);
            })
            ->where('check_time', '>=', $this->log->datetime->copy()->subDay()->startOfDay())
            ->orderBy('in_time', 'desc')
            ->orderBy('check_time', 'desc')
            ->limit(1)
            ->first();
        if ($outmuster) {
            $this->debug('Querying Old InOutMuster found #'.$outmuster->id.'|'.$outmuster->in_time.'|'.$outmuster->out_time.'|'.$outmuster->check_time);
        } else {
            $this->debug('Querying Old InOutMuster not found');
        }

        return $outmuster;
    }

    // TODO:uncomment code is requried visitor entry
    // public function createOrUpdateVisitorInOutMuster(): void
    // {

    //     $this->debug('~~~Creating or updating in out muster');
    //     if ($this->log->is_manual) {
    //         if ($this->log->is_out) {
    //             $this->log->punch_type = '2';
    //             $this->handelFixedVisitorOut();
    //         } else {
    //             $this->log->punch_type = '1';
    //             $this->handelFixedVisitorIn();
    //         }
    //     } elseif ($this->log->punch_type == 'In Device' || $this->log->punch_type == '1') {
    //         $this->handelFixedVisitorIn();
    //     } elseif ($this->log->punch_type == 'Out Device' || $this->log->punch_type == '2') {
    //         $this->handelFixedVisitorOut();
    //     } else {
    //         if ($this->log->is_out) {
    //             $this->handelFixedVisitorOut();
    //         } else {
    //             $this->handelFixedVisitorIn();
    //         }
    //     }
    // }

    // public function handelFixedVisitorIn(): void
    // {
    //     $updating = $this->queryFixedVisitorInEntry($this->f_years);
    //     if ($updating) {
    //         if ($updating->in_time == null && $updating->area_id == $this->area->id) {
    //             $this->debug('Updating VisitorInOutMuster #' . $updating->id);
    //             $updating->in_time = $this->log->datetime;
    //             $updating->in_log_id = $this->log->id;
    //             if ($updating->check_time->lt($this->log->datetime)) {
    //                 $updating->check_time = $this->log->datetime;
    //             }
    //             $updating->work_time = $this->log->datetime->diffInMinutes($updating->out_time);
    //             $updating->save();
    //             $muster = $updating;
    //         } elseif ($updating->in_time != null && $updating->in_time->eq($this->log->datetime) && $updating->area_id == $this->area->id) {
    //             $this->debug('VisitorInOutMuster #' . $updating->id . ' is already updated');
    //             $muster = $updating;
    //         } elseif ($updating->in_time != null && $updating->in_time->lt($this->log->datetime) && $updating->area_id == $this->area->id) {
    //             if ($updating->out_time != null && $updating->out_time->gt($this->log->datetime)) {
    //                 $out_time = $updating->out_time;
    //                 $out_log_id = $updating->out_log_id;
    //                 $updating->check_time = $updating->in_time;
    //                 $updating->out_time = null;
    //                 $updating->out_log_id = null;
    //                 $updating->work_time = null;
    //                 $updating->save();
    //                 $this->debug('Updating VisitorInOutMuster TO OUT BLANK FOR MOVE TO NEW. OLD IS #' . $updating->id);
    //                 $muster = VisitorInOutMuster::year($this->f_years)->updateOrCreate(
    //                     [
    //                         'visitor_id' => $this->log->visitor->id,
    //                         'date' => $this->attendance_date, // $this->log->datetime->toDateString(),
    //                         'area_id' => $this->area->id,
    //                         'in_time' => $this->log->datetime,
    //                         'in_log_id' => $this->log->id,
    //                     ],
    //                     [

    //                         'location_id' => $this->log->visitor->location_id,
    //                         'company_id' => $this->log->visitor->company_id,
    //                         'department_id' => $this->log->visitor->department_id,
    //                         'sub_department_id' => $this->log->visitor->sub_department_id,
    //                         'shift_id' => $this->shift?->id,
    //                         'check_time' => $out_time,
    //                         'out_time' => $out_time,
    //                         'out_log_id' => $out_log_id,
    //                         'work_time' => $this->log->datetime->diffInMinutes($out_time),
    //                         'is_locked' => false,
    //                         'has_error' => false,
    //                         'remarks' => null,
    //                     ]
    //                 );
    //                 $this->debug('VisitorInOutMuster created : #' . $muster->id);
    //             } else {
    //                 $this->debug('Creating new VisitorInOutMuster because of in time is less than previous in time');
    //                 $muster = VisitorInOutMuster::year($this->f_years)->updateOrCreate([
    //                     'visitor_id' => $this->log->visitor->id,
    //                     'area_id' => $this->area->id,
    //                     'date' => $this->attendance_date, // $this->log->datetime->toDateString(),
    //                     'in_time' => $this->log->datetime,
    //                     'in_log_id' => $this->log->id,
    //                 ], [
    //                     'location_id' => $this->log->visitor->location_id,
    //                     'company_id' => $this->log->visitor->company_id,
    //                     'department_id' => $this->log->visitor->department_id,
    //                     'sub_department_id' => $this->log->visitor->sub_department_id,
    //                     'check_time' => $this->log->datetime,
    //                     'shift_id' => $this->shift?->id,
    //                     // 'out_time' => null,
    //                     // 'out_log_id' => null,
    //                     // 'work_time' => null,
    //                     'is_locked' => false,
    //                     'has_error' => false,
    //                     'remarks' => null,
    //                 ]);
    //                 $this->debug('VisitorInOutMuster created : ' . $muster->id);
    //             }
    //         } else {
    //             $this->debug('Creating new VisitorInOutMuster because of in time is greater than previous in time');
    //             $this->debug('VisitorInOutMuster #' . $updating->id . '|IN:' . $updating->in_time . '|OUT:' . $updating->out_time . '|CHECK:' . $updating->check_time);
    //             $muster = VisitorInOutMuster::year($this->f_years)->updateOrCreate([
    //                 'visitor_id' => $this->log->visitor->id,
    //                 'area_id' => $this->area->id,
    //                 'date' => $this->attendance_date, //$this->log->datetime->toDateString(),
    //                 'in_time' => $this->log->datetime,
    //                 'in_log_id' => $this->log->id,
    //             ], [

    //                 'location_id' => $this->log->visitor->location_id,
    //                 'company_id' => $this->log->visitor->company_id,
    //                 'department_id' => $this->log->visitor->department_id,
    //                 'sub_department_id' => $this->log->visitor->sub_department_id,
    //                 'check_time' => $this->log->datetime,
    //                 'shift_id' => $this->shift?->id,
    //                 // 'out_time' => null,
    //                 // 'out_log_id' => null,
    //                 // 'work_time' => null,
    //                 'is_locked' => false,
    //                 'has_error' => false,
    //                 'remarks' => null,
    //             ]);
    //             $this->debug('VisitorInOutMuster created : ' . $muster->id);
    //         }
    //     } else {
    //         $muster = VisitorInOutMuster::year($this->f_years)->updateOrCreate([
    //             'visitor_id' => $this->log->visitor->id,
    //             'area_id' => $this->area->id,
    //             'date' => $this->attendance_date, //$this->log->datetime->toDateString(),
    //             'in_time' => $this->log->datetime,
    //             'in_log_id' => $this->log->id,
    //         ], [
    //             'location_id' => $this->log->visitor->location_id,
    //             'company_id' => $this->log->visitor->company_id,
    //             'department_id' => $this->log->visitor->department_id,
    //             'sub_department_id' => $this->log->visitor->sub_department_id,
    //             'shift_id' => $this->shift?->id,
    //             'check_time' => $this->log->datetime,
    //             // 'out_time' => null,
    //             // 'out_log_id' => null,
    //             // 'work_time' => null,
    //             'is_locked' => false,
    //             'has_error' => false,
    //             'remarks' => null,
    //         ]);
    //         $this->debug('VisitorInOutMuster created : ' . $muster->id);
    //     }
    // }

    // public function queryFixedVisitorInEntry($year)
    // {
    //     $inquery =  VisitorInOutMuster::year($year)
    //         ->where('visitor_id', $this->log->visitor->id)
    //         ->where(function (Builder $query) {
    //             $query->where('check_time', '>=', $this->log->datetime)
    //                 ->orWhere('in_time', '<=', $this->log->datetime);
    //         })
    //         ->where('check_time', '<=', $this->log->datetime->copy()->addDay()->endOfDay())
    //         ->where(function (Builder $query) {
    //             $query->whereNULL('in_time')->orWhere('in_time', '<=', $this->log->datetime);
    //         })
    //         ->orderBy('check_time', 'desc')
    //         ->limit(1)
    //         ->first();
    //     // $this->debug('Query:' . DB::getQueryLog()[0]['query'] . ' Bindings:' . json_encode(DB::getQueryLog()[0]['bindings']));
    //     //dd($inquery);
    //     $this->debug("InQueryResult : " . ($inquery ? $inquery->id : "NULL"));
    //     return $inquery;
    // }

    // public function handelFixedVisitorOut()
    // {
    //     $updating = $this->queryFixedVisitorOutEntry($this->f_years);
    //     if ($updating) {
    //         if ($updating->out_time == null  && $updating->area_id == $this->area->id) {
    //             $this->debug('Updating VisitorInOutMuster #' . $updating->id);
    //             $updating->out_time = $this->log->datetime;
    //             $updating->out_log_id = $this->log->id;
    //             if ($updating->check_time->lt($this->log->datetime)) {
    //                 $updating->check_time = $this->log->datetime;
    //             }
    //             $updating->work_time = $updating->in_time->diffInMinutes($this->log->datetime);
    //             $updating->save();
    //             $muster = $updating;
    //         } elseif ($updating->out_time != null && $updating->out_time->eq($this->log->datetime) && $updating->area_id == $this->area->id) {
    //             $this->debug('VisitorInOutMuster #' . $updating->id . ' is already updated');
    //             $muster = $updating;
    //         } elseif ($updating->out_time != null && $updating->out_time->gt($this->log->datetime)  && $updating->area_id == $this->area->id) {
    //             if ($updating->in_time != null && $updating->in_time->lt($this->log->datetime)) {
    //                 $in_time = $updating->in_time;
    //                 $in_log_id = $updating->in_log_id;
    //                 $updating->in_time = null;
    //                 $updating->in_log_id = null;
    //                 $updating->work_time = null;
    //                 $updating->save();
    //                 $this->debug('Updating VisitorInOutMuster TO IN BLANK FOR MOVE TO NEW #' . $updating->id);
    //                 $muster = VisitorInOutMuster::year($this->f_years)->updateOrCreate(
    //                     [
    //                         'visitor_id' => $this->log->visitor->id,
    //                         'area_id' => $this->area->id,
    //                         'date' => $this->attendance_date, //$this->log->datetime->toDateString(),
    //                         'out_time' => $this->log->datetime,
    //                         'out_log_id' => $this->log->id,
    //                     ],
    //                     [

    //                         'location_id' => $this->log->visitor->location_id,
    //                         'company_id' => $this->log->visitor->company_id,
    //                         'department_id' => $this->log->visitor->department_id,
    //                         'sub_department_id' => $this->log->visitor->sub_department_id,
    //                         'shift_id' => $this->shift?->id,
    //                         'check_time' => $this->log->datetime,
    //                         'in_time' => $in_time,
    //                         'in_log_id' => $in_log_id,
    //                         'work_time' => $in_time->diffInMinutes($this->log->datetime),
    //                         'is_locked' => false,
    //                         'has_error' => false,
    //                         'remarks' => null,
    //                     ]
    //                 );
    //                 $this->debug('VisitorInOutMuster created : #' . $muster->id);
    //             } else {
    //                 $this->debug('Creating new VisitorInOutMuster because of out time is greater than previous out time');
    //                 $muster = VisitorInOutMuster::year($this->f_years)->updateOrCreate([
    //                     'visitor_id' => $this->log->visitor->id,
    //                     'area_id' => $this->area->id,
    //                     'out_time' => $this->log->datetime,
    //                     'out_log_id' => $this->log->id,
    //                 ], [

    //                     'location_id' => $this->log->visitor->location_id,
    //                     'company_id' => $this->log->visitor->company_id,
    //                     'department_id' => $this->log->visitor->department_id,
    //                     'sub_department_id' => $this->log->visitor->sub_department_id,
    //                     'shift_id' => $this->shift?->id,
    //                     'date' => $this->attendance_date, //$this->log->datetime->toDateString(),
    //                     'check_time' => $this->log->datetime,
    //                     // 'in_time' => null,
    //                     // 'in_log_id' => null,
    //                     // 'work_time' => null,
    //                     'is_locked' => false,
    //                     'has_error' => false,
    //                     'remarks' => null,
    //                 ]);
    //                 $this->debug('VisitorInOutMuster created : ' . $muster->id);
    //             }
    //         } else {
    //             $this->debug('Creating new VisitorInOutMuster because of out time is less than previous out time');
    //             $muster = VisitorInOutMuster::year($this->f_years)->updateOrCreate([
    //                 'visitor_id' => $this->log->visitor->id,
    //                 'area_id' => $this->area->id,
    //                 'out_time' => $this->log->datetime,
    //                 'out_log_id' => $this->log->id,
    //             ], [

    //                 'location_id' => $this->log->visitor->location_id,
    //                 'company_id' => $this->log->visitor->company_id,
    //                 'department_id' => $this->log->visitor->department_id,
    //                 'sub_department_id' => $this->log->visitor->sub_department_id,
    //                 'date' => $this->attendance_date, //$this->log->datetime->toDateString(),
    //                 'shift_id' => $this->shift?->id,
    //                 'check_time' => $this->log->datetime,
    //                 // 'in_time' => null,
    //                 // 'in_log_id' => null,
    //                 // 'work_time' => null,
    //                 'is_locked' => false,
    //                 'has_error' => false,
    //                 'remarks' => null,
    //             ]);
    //             $this->debug('VisitorInOutMuster created : ' . $muster->id);
    //         }
    //     } else {
    //         $muster = VisitorInOutMuster::year($this->f_years)->updateOrCreate([
    //             'visitor_id' => $this->log->visitor->id,
    //             'area_id' => $this->area->id,
    //             'date' => $this->attendance_date, //$this->log->datetime->toDateString(),
    //             'out_time' => $this->log->datetime,
    //             'out_log_id' => $this->log->id,
    //         ], [
    //             'location_id' => $this->log->visitor->location_id,
    //             'company_id' => $this->log->visitor->company_id,
    //             'department_id' => $this->log->visitor->department_id,
    //             'shift_id' => $this->shift?->id,
    //             'sub_department_id' => $this->log->visitor->sub_department_id,
    //             'check_time' => $this->log->datetime,
    //             // 'in_time' => null,
    //             // 'in_log_id' => null,
    //             // 'work_time' => null,
    //             'is_locked' => false,
    //             'has_error' => false,
    //             'remarks' => null,
    //         ]);
    //         $this->debug('VisitorInOutMuster created : ' . $muster->id);
    //     }
    // }

    // public function queryFixedVisitorOutEntry($year)
    // {
    //     $this->debug('Querying VisitorInOutMuster for year ' . $year);

    //     $outmuster = VisitorInOutMuster::year($year)
    //         ->where('visitor_id', $this->log->visitor->id)
    //         ->where(function (Builder $query) {
    //             $query->where('check_time', '<=', $this->log->datetime)
    //                 ->orWhere('out_time', '>=', $this->log->datetime);
    //         })
    //         ->where('check_time', '>=',  $this->log->datetime->copy()->subDay()->startOfDay())
    //         ->where(function (Builder $query) {
    //             $query->whereNULL('out_time')->orWhere('out_time', '<=', $this->log->datetime);
    //         })
    //         ->orderBy('check_time', 'desc')
    //         ->limit(1)
    //         ->first();
    //     if ($outmuster) {
    //         $this->debug('Querying Old VisitorInOutMuster found #' . $outmuster->id . "|" . $outmuster->in_time . "|" . $outmuster->out_time . "|" . $outmuster->check_time);
    //     } else {
    //         $this->debug('Querying Old VisitorInOutMuster not found');
    //     }
    //     return $outmuster;
    // }
}
