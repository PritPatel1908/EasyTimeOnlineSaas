<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Tenant\Attendance;
use App\Models\Tenant\AttendanceLog;
use App\Models\Tenant\BloodGroup;
use App\Models\Tenant\CanteenFacility;
use App\Models\Tenant\Category;
use App\Models\Tenant\Company;
use App\Models\Tenant\DataPolicy;
use App\Models\Tenant\Department;
use App\Models\Tenant\Designation;
use App\Models\Tenant\GeneralConfiguration;
use App\Models\Tenant\Holiday;
use App\Models\Tenant\InOutMuster;
use App\Models\Tenant\LegacyLeaveGroup;
use App\Models\Tenant\Location;
use App\Models\Tenant\Machine;
use App\Models\Tenant\ManualPunch;
use App\Models\Tenant\ManualPunchApplication;
use App\Models\Tenant\MasterSnapshot;
use App\Models\Tenant\Role;
use App\Models\Tenant\Shift;
use App\Models\Tenant\StatusMaster;
use App\Models\Tenant\SubDepartment;
use App\Models\Tenant\Team;
use App\Models\Tenant\Unit;
use App\Models\Tenant\User;
use App\Models\Tenant\WeekOffMuster;
use DateInterval;
use DatePeriod;
use DateTimeImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class CustomReportTableBuilder
{
    private ?array $defaultReportFormats = null;

    private const SNAPSHOT_FIELDS = [
        'role' => ['model' => Role::class, 'column' => null, 'value' => 'name'],
        'data_policy' => ['model' => DataPolicy::class, 'column' => 'data_policy_id', 'value' => 'name'],
        'location_name' => ['model' => Location::class, 'column' => 'location_id', 'value' => 'name'],
        'location_code' => ['model' => Location::class, 'column' => 'location_id', 'value' => 'code'],
        'company_name' => ['model' => Company::class, 'column' => 'company_id', 'value' => 'name'],
        'company_code' => ['model' => Company::class, 'column' => 'company_id', 'value' => 'code'],
        'department_name' => ['model' => Department::class, 'column' => 'department_id', 'value' => 'name'],
        'department_code' => ['model' => Department::class, 'column' => 'department_id', 'value' => 'code'],
        'sub_department_name' => ['model' => SubDepartment::class, 'column' => 'sub_department_id', 'value' => 'name'],
        'sub_department_code' => ['model' => SubDepartment::class, 'column' => 'sub_department_id', 'value' => 'code'],
        'designation_name' => ['model' => Designation::class, 'column' => 'designation_id', 'value' => 'name'],
        'designation_code' => ['model' => Designation::class, 'column' => 'designation_id', 'value' => 'code'],
        'unit_mill_name' => ['model' => Unit::class, 'column' => 'unit_id', 'value' => 'name'],
        'unit_mill_code' => ['model' => Unit::class, 'column' => 'unit_id', 'value' => 'code'],
        'leave_group_name' => ['model' => LegacyLeaveGroup::class, 'column' => 'leave_group_id', 'value' => 'name'],
        'team_name' => ['model' => Team::class, 'column' => 'team_id', 'value' => 'name'],
        'team_code' => ['model' => Team::class, 'column' => 'team_id', 'value' => 'code'],
        'canteen_facility_name' => ['model' => CanteenFacility::class, 'column' => 'canteen_facility_id', 'value' => 'name'],
        'canteen_facility_code' => ['model' => CanteenFacility::class, 'column' => 'canteen_facility_id', 'value' => 'code'],
        'category_name' => ['model' => Category::class, 'column' => 'category_id', 'value' => 'name'],
        'category_code' => ['model' => Category::class, 'column' => 'category_id', 'value' => 'code'],
    ];

    /**
     * @param  array<int, array<string, mixed>>  $fields
     * @param  iterable<User>  $employees
     * @return array{headers: array<int, string>, rows: array<int, array<int, string>>}
     */
    public function buildForEmployees(
        array $fields,
        string $fromDate,
        string $toDate,
        string $orientation,
        iterable $employees,
        string $summaryOrientation = 'vertical',
    ): array {
        $this->defaultReportFormats = null;
        $selectedPeriodDays = (int) (new DateTimeImmutable($fromDate))
            ->diff(new DateTimeImmutable($toDate))
            ->format('%a') + 1;
        $employees = collect($employees)->values();
        $fieldLabels = CustomReportFieldOptions::all();
        $fields = array_values(array_filter($fields, 'is_array'));
        $fields = $this->expandManualPunchFields($fields);
        $hasNoPunch = in_array('no_punch', array_column($fields, 'field_name'), true);
        $machineInOutSequences = $this->machineInOutSequenceDefinitions($fields);
        $hasMachineInOut = in_array('machine_in_out', array_column($fields, 'field_name'), true);
        $hasInOut = in_array('in_out', array_column($fields, 'field_name'), true);
        $statusMasterFilterIds = $this->selectedStatusMasterIds($fields);
        $selectedStatusCodes = $statusMasterFilterIds === []
            ? []
            : StatusMaster::query()
                ->whereIn('id', $statusMasterFilterIds)
                ->orderBy('code')
                ->pluck('code')
                ->map(static fn (mixed $code): string => (string) $code)
                ->all();
        foreach ($fields as &$field) {
            if (CustomReportFieldOptions::supportsStatusSelection((string) ($field['field_name'] ?? ''))) {
                $field['_selected_status_codes'] = $selectedStatusCodes;
            }
        }
        unset($field);
        $labels = array_map(
            static fn (array $field): string => $field['_label']
                ?? $fieldLabels[$field['field_name'] ?? '']
                ?? (string) ($field['field_name'] ?? ''),
            $fields,
        );
        $dateIndexes = [];
        foreach ($fields as $index => $field) {
            if (($field['field_name'] ?? '') === 'date') {
                $dateIndexes[] = $index;
            }
        }

        $dates = [];
        $hasManualPunch = in_array(
            true,
            array_map(
                static fn (array $field): bool => str_starts_with((string) ($field['field_name'] ?? ''), 'manual_punch_'),
                $fields,
            ),
            true,
        );
        if ($dateIndexes !== [] || $hasMachineInOut || $hasInOut || $hasManualPunch || $hasNoPunch) {
            $start = new DateTimeImmutable($fromDate);
            $end = (new DateTimeImmutable($toDate))->modify('+1 day');
            foreach (new DatePeriod($start, new DateInterval('P1D'), $end) as $date) {
                $dates[] = $date;
            }
        }

        $snapshotFields = array_intersect(
            array_column($fields, 'field_name'),
            array_merge(array_keys(self::SNAPSHOT_FIELDS), ['approvers']),
        );
        $snapshots = $this->snapshots($snapshotFields, $employees);
        $liveMasterValues = $this->liveMasterValues($fields, $employees, $snapshots['assignments']);
        $showFixedHours = collect($fields)->contains(
            static fn (array $field): bool => ($field['field_name'] ?? '') === 'working_hrs'
                && filter_var($field['show_fixed_hrs'] ?? false, FILTER_VALIDATE_BOOLEAN),
        );
        $fixedWorkHourCategories = $showFixedHours
            ? $this->fixedWorkHourCategories($employees)
            : [];
        $attendanceValues = $this->attendanceValues(
            $fields,
            $employees,
            $fromDate,
            $toDate,
            $machineInOutSequences,
            $fixedWorkHourCategories,
        );
        $rows = [];

        $hasManualPunch = in_array(
            true,
            array_map(
                static fn (array $field): bool => str_starts_with((string) ($field['field_name'] ?? ''), 'manual_punch_'),
                $fields,
            ),
            true,
        );
        if (($dateIndexes !== [] || $hasMachineInOut || $hasInOut || $hasManualPunch || $hasNoPunch) && $orientation === 'horizontal') {
            $masterIndexes = [];
            $detailIndexes = [];
            foreach ($fields as $index => $field) {
                if ($this->isSummaryOnlyField($field)) {
                    continue;
                }
                $fieldName = $field['field_name'] ?? '';
                if ($fieldName === 'date') {
                    continue;
                }
                if (in_array($fieldName, CustomReportFieldOptions::dateDetailFields(), true)) {
                    $detailIndexes[] = $index;
                } else {
                    $masterIndexes[] = $index;
                }
            }

            $dateFormat = $dateIndexes === []
                ? $this->dateFormat($this->defaultReportFormat('date'))
                : $this->dateFormat($this->fieldFormat($fields[$dateIndexes[0]]));

            foreach ($employees as $employee) {
                $employeeId = (int) $employee->getKey();
                $employeeDates = $dates;
                if ($rows !== []) {
                    $rows[] = [];
                }

                $masterHeaders = array_map(static fn (int $index): string => $labels[$index], $masterIndexes);
                $masterValues = [];
                foreach ($masterIndexes as $index) {
                    $field = $fields[$index];
                    $masterValues[] = $this->masterSectionValue(
                        $employee,
                        $field['field_name'] ?? '',
                        $snapshots,
                        $liveMasterValues,
                        $attendanceValues,
                        $this->fieldFormat($field),
                        $fromDate,
                        $toDate,
                        $dateFormat,
                        $selectedPeriodDays,
                    );
                }
                if ($masterHeaders === []) {
                    $masterHeaders = ['Employee'];
                    $masterValues[] = (string) ($employee->name ?: $employee->code ?: $employee->getKey());
                }
                $rows[] = $masterHeaders;
                $rows[] = array_values($masterValues);

                $rows[] = [];
                $rows[] = array_merge(
                    ['Date'],
                    array_map(static fn (DateTimeImmutable $date): string => $date->format($dateFormat), $employeeDates),
                );
                foreach ($detailIndexes as $index) {
                    $field = $fields[$index];
                    $fieldName = $field['field_name'] ?? '';
                    if ($fieldName === 'machine_in_out') {
                        $sequences = $machineInOutSequences[$index] ?? [];
                        if ($sequences === []) {
                            $detailRow = [$labels[$index]];
                            foreach ($employeeDates as $_date) {
                                $detailRow[] = '';
                            }
                            $rows[] = $detailRow;

                            continue;
                        }

                        foreach ($sequences as $sequence => $definition) {
                            $detailRow = [$definition['label']];
                            foreach ($employeeDates as $date) {
                                $dateKey = $date->format('Y-m-d');
                                $detailRow[] = $attendanceValues[$employeeId][$dateKey]['machine_in_out'][$index][$sequence] ?? '';
                            }
                            $rows[] = $detailRow;
                        }

                        continue;
                    }
                    if ($fieldName === 'in_out') {
                        $detailRows = [
                            'In Out' => 'in_out',
                            'Actual Working Hrs' => 'in_out_actual_working_minutes',
                            'Break Hrs' => 'in_out_break_minutes',
                        ];
                        foreach ($detailRows as $detailLabel => $detailKey) {
                            $detailRow = [$detailLabel];
                            foreach ($employeeDates as $date) {
                                $dateKey = $date->format('Y-m-d');
                                $value = $attendanceValues[$employeeId][$dateKey][$detailKey] ?? '';
                                if ($detailKey !== 'in_out' && $value !== '') {
                                    $inOutDetails = is_array($field['in_out_details'] ?? null) ? $field['in_out_details'] : [];
                                    $detailConfig = $inOutDetails[$detailKey === 'in_out_actual_working_minutes'
                                        ? 'actual_working_hrs'
                                        : 'break_hrs'] ?? [];
                                    $value = $this->formatMinutes(
                                        (int) $value,
                                        $detailConfig['minute_format'] ?? 'default',
                                    );
                                }
                                $detailRow[] = $value;
                            }
                            $rows[] = $detailRow;
                        }

                        continue;
                    }

                    $detailRow = [$labels[$index]];
                    foreach ($employeeDates as $dateIndex => $date) {
                        $detailRow[] = $this->employeeValue(
                            $employee,
                            $fieldName,
                            $snapshots,
                            $liveMasterValues,
                            $attendanceValues,
                            $this->fieldFormat($field),
                            $date,
                            $selectedPeriodDays,
                            $dateIndex + 1,
                        );
                    }
                    $rows[] = $detailRow;
                }

                $this->appendSummaryRows(
                    $rows,
                    $fields,
                    [$employeeId => $attendanceValues[$employeeId] ?? []],
                    $summaryOrientation,
                    $selectedPeriodDays,
                );
            }

            return ['headers' => [], 'rows' => $rows];
        }

        if ($dateIndexes !== [] || $hasMachineInOut || $hasInOut || $hasManualPunch || $hasNoPunch) {
            $masterIndexes = [];
            $detailIndexes = [];
            foreach ($fields as $index => $field) {
                if ($this->isSummaryOnlyField($field)) {
                    continue;
                }
                if (($field['field_name'] ?? '') === 'date') {
                    $detailIndexes[] = $index;
                } elseif (in_array($field['field_name'] ?? '', CustomReportFieldOptions::dateDetailFields(), true)) {
                    $detailIndexes[] = $index;
                } else {
                    $masterIndexes[] = $index;
                }
            }
            usort($detailIndexes, static function (int $left, int $right) use ($fields): int {
                $leftIsDate = ($fields[$left]['field_name'] ?? '') === 'date';
                $rightIsDate = ($fields[$right]['field_name'] ?? '') === 'date';

                return $leftIsDate === $rightIsDate ? $left <=> $right : ($leftIsDate ? -1 : 1);
            });

            $headers = [];
            $detailHeaders = ['Date'];
            foreach ($detailIndexes as $index) {
                $fieldName = $fields[$index]['field_name'] ?? '';
                if ($fieldName === 'date') {
                    continue;
                }
                if ($fieldName === 'machine_in_out') {
                    $sequences = $machineInOutSequences[$index] ?? [];
                    if ($sequences === []) {
                        $detailHeaders[] = $labels[$index];
                    } else {
                        foreach ($sequences as $definition) {
                            $detailHeaders[] = $definition['label'];
                        }
                    }

                    continue;
                }
                if ($fieldName === 'in_out') {
                    $detailHeaders[] = 'In Out';
                    $detailHeaders[] = 'Actual Working Hrs';
                    $detailHeaders[] = 'Break Hrs';
                    continue;
                }
                $detailHeaders[] = $labels[$index];
            }
            $startDate = new DateTimeImmutable($fromDate);
            $dateFormat = $dateIndexes === []
                ? $this->dateFormat($this->defaultReportFormat('date'))
                : $this->dateFormat($this->fieldFormat($fields[$dateIndexes[0]]));

            foreach ($employees as $employeeIndex => $employee) {
                $employeeId = (int) $employee->getKey();
                $employeeDates = $dates;
                if ($employeeIndex > 0) {
                    $rows[] = [];
                }

                $masterValues = [];
                foreach ($masterIndexes as $index) {
                    $field = $fields[$index];
                    $masterValues[$index] = $this->masterSectionValue(
                        $employee,
                        $field['field_name'] ?? '',
                        $snapshots,
                        $liveMasterValues,
                        $attendanceValues,
                        $this->fieldFormat($field),
                        $fromDate,
                        $toDate,
                        $dateFormat,
                        $selectedPeriodDays,
                    );
                }
                $masterHeaders = array_map(static fn (int $index): string => $labels[$index], $masterIndexes);
                if ($masterHeaders === []) {
                    $masterHeaders = ['Employee'];
                    $masterValues[] = (string) ($employee->name ?: $employee->code ?: $employee->getKey());
                }
                $rows[] = $masterHeaders;
                $rows[] = array_values($masterValues);
                $rows[] = [];
                $rows[] = $detailHeaders;

                foreach ($employeeDates as $dateIndex => $date) {
                    $row = [$date->format($dateFormat)];
                    foreach ($detailIndexes as $index) {
                        $field = $fields[$index];
                        $fieldName = $field['field_name'] ?? '';
                        if ($fieldName === 'date') {
                            continue;
                        }
                        if ($fieldName === 'machine_in_out') {
                            $sequences = $machineInOutSequences[$index] ?? [];
                            if ($sequences === []) {
                                $row[] = '';
                            } else {
                                $dateKey = $date->format('Y-m-d');
                                foreach ($sequences as $sequence => $_definition) {
                                    $row[] = $attendanceValues[$employeeId][$dateKey]['machine_in_out'][$index][$sequence] ?? '';
                                }
                            }

                            continue;
                        }
                        if ($fieldName === 'in_out') {
                            $dateKey = $date->format('Y-m-d');
                            $row[] = $attendanceValues[$employeeId][$dateKey]['in_out'] ?? '';
                            $actualValue = $attendanceValues[$employeeId][$dateKey]['in_out_actual_working_minutes'] ?? '';
                            $breakValue = $attendanceValues[$employeeId][$dateKey]['in_out_break_minutes'] ?? '';
                            $inOutDetails = is_array($field['in_out_details'] ?? null) ? $field['in_out_details'] : [];
                            $actualConfig = $inOutDetails['actual_working_hrs'] ?? [];
                            $breakConfig = $inOutDetails['break_hrs'] ?? [];
                            $row[] = $actualValue === ''
                                ? ''
                                : $this->formatMinutes((int) $actualValue, $actualConfig['minute_format'] ?? 'default');
                            $row[] = $breakValue === ''
                                ? ''
                                : $this->formatMinutes((int) $breakValue, $breakConfig['minute_format'] ?? 'default');
                            continue;
                        }

                        $row[] = $this->employeeValue(
                            $employee,
                            $fieldName,
                            $snapshots,
                            $liveMasterValues,
                            $attendanceValues,
                            $this->fieldFormat($field),
                            $date,
                            $selectedPeriodDays,
                            $dateIndex + 1,
                        );
                    }
                    $rows[] = $row;
                }

                $this->appendSummaryRows(
                    $rows,
                    $fields,
                    [$employeeId => $attendanceValues[$employeeId] ?? []],
                    $summaryOrientation,
                    $selectedPeriodDays,
                );
            }

            return ['headers' => $headers, 'rows' => $rows];
        }

        $visibleFields = array_values(array_filter(
            $fields,
            fn (array $field): bool => ! $this->isSummaryOnlyField($field),
        ));
        $headers = array_map(
            static fn (array $field): string => $field['_label']
                ?? $fieldLabels[$field['field_name'] ?? '']
                ?? (string) ($field['field_name'] ?? ''),
            $visibleFields,
        );
        $statusCodes = $summaryOrientation === 'horizontal'
            ? $this->summaryStatusCodes($fields, $attendanceValues, $selectedPeriodDays)
            : [];
        if ($summaryOrientation === 'horizontal') {
            $headers = array_merge($headers, $this->horizontalSummaryHeaders($fields, $statusCodes, $selectedPeriodDays));
        }
        foreach ($employees as $employee) {
            $employeeId = (int) $employee->getKey();
            $row = array_map(
                fn (array $field): string => $this->employeeValue(
                    $employee,
                    $field['field_name'] ?? '',
                    $snapshots,
                    $liveMasterValues,
                    $attendanceValues,
                    $this->fieldFormat($field),
                    null,
                    $selectedPeriodDays,
                ),
                $visibleFields,
            );
            if ($summaryOrientation === 'horizontal') {
                $row = array_merge(
                    $row,
                    $this->horizontalSummaryValues($fields, $attendanceValues[$employeeId] ?? [], $statusCodes, $selectedPeriodDays),
                );
                $rows[] = $row;
            } else {
                $rows[] = $row;
                $this->appendSummaryRows(
                    $rows,
                    $fields,
                    [$employeeId => $attendanceValues[$employeeId] ?? []],
                    $summaryOrientation,
                    $selectedPeriodDays,
                );
            }
        }

        return ['headers' => $headers, 'rows' => $rows];
    }

    /**
     * @param  array<string, mixed>  $field
     */
    private function isSummaryOnlyField(array $field): bool
    {
        return ($field['field_name'] ?? '') === 'month_total_days'
            && filter_var($field['use_only_in_summary'] ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @param  array<int, array<string, mixed>>  $fields
     */
    private function fieldFormat(array $field): mixed
    {
        $fieldName = (string) ($field['field_name'] ?? '');
        if (CustomReportFieldOptions::supportsMinuteFormat($fieldName)) {
            return $this->minuteFormat($field);
        }

        $format = $field['date_time_format'] ?? 'default';
        if ($format !== 'default') {
            return $format;
        }

        if (in_array($fieldName, CustomReportFieldOptions::dateOnlyFields(), true)) {
            return $this->defaultReportFormat('date');
        }
        if (in_array($fieldName, CustomReportFieldOptions::timeOnlyFields(), true)) {
            return $this->defaultReportFormat('time');
        }

        return $this->defaultReportFormat('datetime');
    }

    private function defaultReportFormat(string $format): string
    {
        if ($this->defaultReportFormats === null) {
            $this->defaultReportFormats = [
                'date' => 'default',
                'time' => 'default',
                'datetime' => 'default',
            ];
            if (Schema::hasTable('general_configurations')) {
                $settingKeys = [
                    'date_format' => 'date',
                    'time_format' => 'time',
                    'datetime_format' => 'datetime',
                ];
                $settings = GeneralConfiguration::query()
                    ->whereIn('key', array_keys($settingKeys))
                    ->pluck('value', 'key');

                foreach ($settingKeys as $key => $type) {
                    $value = $settings->get($key);
                    if (is_string($value) && trim($value) !== '') {
                        $this->defaultReportFormats[$type] = $value;
                    }
                }
            }
        }

        return $this->defaultReportFormats[$format] ?? 'default';
    }

    /**
     * @param  array<string, mixed>  $field
     */
    private function minuteFormat(array $field): string
    {
        if (isset($field['minute_format'])) {
            return (string) $field['minute_format'];
        }

        return in_array($field['date_time_format'] ?? 'default', ['H:i', 'h:i A'], true)
            ? 'hh_mm'
            : 'default';
    }

    /**
     * @param  array<int, array<string, mixed>>  $fields
     * @param  array<int, array<string, array<string, string>>>  $attendanceValues
     * @return array{minute_totals: array<string, string>, period_days: array<string, string>, status_counts: array<string, int|float>}
     */
    private function summaryData(array $fields, array $attendanceValues, int $selectedPeriodDays): array
    {
        $summaryFields = array_values(array_filter(
            $fields,
            static fn (array $field): bool => (
                filter_var($field['use_in_summary'] ?? false, FILTER_VALIDATE_BOOLEAN)
                    || filter_var($field['use_only_in_summary'] ?? false, FILTER_VALIDATE_BOOLEAN)
            )
                && (CustomReportFieldOptions::supportsMinuteFormat((string) ($field['field_name'] ?? ''))
                    || in_array($field['field_name'] ?? '', ['attendance_status', 'attendance_specific_status', 'no_punch', 'month_total_days'], true)),
        ));
        $minuteTotals = [];
        $periodDays = [];
        $statusFields = ['attendance_status', 'attendance_specific_status'];
        $statusSelected = array_intersect(
            $statusFields,
            array_column($summaryFields, 'field_name'),
        ) !== [];

        foreach ($summaryFields as $field) {
            $fieldName = (string) ($field['field_name'] ?? '');
            if ($fieldName === 'no_punch') {
                $count = 0;
                foreach ($attendanceValues as $dailyValues) {
                    foreach ($dailyValues as $values) {
                        if (($values['no_punch'] ?? '') === 'AA') {
                            $count++;
                        }
                    }
                }
                $periodDays[$fieldName] = (string) $count;

                continue;
            }
            if ($fieldName === 'month_total_days') {
                $periodDays[$fieldName] = (string) $selectedPeriodDays;

                continue;
            }
            if (! CustomReportFieldOptions::supportsMinuteFormat($fieldName)) {
                continue;
            }

            $total = 0;
            foreach ($attendanceValues as $dailyValues) {
                foreach ($dailyValues as $values) {
                    $minutes = $values[$fieldName] ?? null;
                    if (is_numeric($minutes)) {
                        $total += (int) $minutes;
                    }
                }
            }
            $minuteTotals[$fieldName] = $this->formatMinutes($total, $this->minuteFormat($field));
        }

        $statusCounts = [];
        if ($statusSelected) {
            $statusField = in_array('attendance_specific_status', array_column($summaryFields, 'field_name'), true)
                ? 'attendance_specific_status'
                : 'attendance_status';
            $halfStatusCountAsHalf = $this->countsHalfStatusAsHalf($summaryFields);

            foreach ($summaryFields as $field) {
                if (($field['field_name'] ?? '') !== 'attendance_specific_status') {
                    continue;
                }
                foreach ($field['_selected_status_codes'] ?? [] as $statusCode) {
                    if (is_string($statusCode) && $statusCode !== '') {
                        $statusCounts[$statusCode] = 0;
                    }
                }
            }

            foreach ($attendanceValues as $dailyValues) {
                foreach ($dailyValues as $values) {
                    $status = $values[$statusField] ?? '';
                    if ($status !== '') {
                        $count = $halfStatusCountAsHalf && ($values['is_half_day'] ?? '0') === '1'
                            ? 0.5
                            : 1;
                        $statusCounts[$status] = ($statusCounts[$status] ?? 0) + $count;
                    }
                }
            }
            $statusCounts = array_filter(
                $statusCounts,
                static fn (int|float $count): bool => $count > 0,
            );
            ksort($statusCounts);
        }

        return [
            'minute_totals' => $minuteTotals,
            'period_days' => $periodDays,
            'status_counts' => $statusCounts,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $fields
     * @param  array<int, array<string, array<string, string>>>  $attendanceValues
     * @return array<int, string>
     */
    private function summaryStatusCodes(array $fields, array $attendanceValues, int $selectedPeriodDays): array
    {
        return array_keys($this->summaryData($fields, $attendanceValues, $selectedPeriodDays)['status_counts']);
    }

    /**
     * @param  array<int, array<string, mixed>>  $fields
     * @param  array<int, string>  $statusCodes
     * @return array<int, string>
     */
    private function horizontalSummaryHeaders(array $fields, array $statusCodes, int $selectedPeriodDays): array
    {
        $summary = $this->summaryData($fields, [], $selectedPeriodDays);
        $periodTotals = array_merge($summary['minute_totals'], $summary['period_days']);
        $headers = array_map(
            static fn (string $fieldName): string => 'Summary - '.CustomReportFieldOptions::all()[$fieldName],
            array_keys($periodTotals),
        );

        foreach ($statusCodes as $statusCode) {
            $headers[] = 'Summary - Attendance Status '.$statusCode.' Count';
        }
        if ($statusCodes !== []) {
            $headers[] = 'Summary - Attendance Status Grand Total Count';
        }

        return $headers;
    }

    /**
     * @param  array<int, array<string, mixed>>  $fields
     * @param  array<string, array<string, string>>  $employeeAttendanceValues
     * @param  array<int, string>  $statusCodes
     * @return array<int, string>
     */
    private function horizontalSummaryValues(
        array $fields,
        array $employeeAttendanceValues,
        array $statusCodes,
        int $selectedPeriodDays,
    ): array {
        $summary = $this->summaryData($fields, [0 => $employeeAttendanceValues], $selectedPeriodDays);
        $values = array_values(array_merge($summary['minute_totals'], $summary['period_days']));
        foreach ($statusCodes as $statusCode) {
            $count = $summary['status_counts'][$statusCode] ?? 0;
            $values[] = $count > 0 ? (string) $count : '';
        }
        if ($statusCodes !== []) {
            $values[] = (string) array_sum($summary['status_counts']);
        }

        return $values;
    }

    /**
     * @param  array<int, array<string, mixed>>  $fields
     * @param  array<int, array<string, array<string, string>>>  $attendanceValues
     * @param  array<int, array<int, string>>  $rows
     */
    private function appendSummaryRows(
        array &$rows,
        array $fields,
        array $attendanceValues,
        string $orientation,
        int $selectedPeriodDays,
    ): void {
        $summary = $this->summaryData($fields, $attendanceValues, $selectedPeriodDays);
        $periodTotals = array_merge($summary['minute_totals'], $summary['period_days']);
        if ($periodTotals === [] && $summary['status_counts'] === []) {
            return;
        }

        $rows[] = [];
        $rows[] = ['Summary'];
        if ($orientation === 'horizontal') {
            if ($periodTotals !== []) {
                $rows[] = array_map(
                    static fn (string $fieldName): string => CustomReportFieldOptions::all()[$fieldName],
                    array_keys($periodTotals),
                );
                $rows[] = array_values($periodTotals);
            }
            if ($summary['status_counts'] !== []) {
                $rows[] = ['Attendance Status'];
                $rows[] = array_merge(['Status'], array_keys($summary['status_counts']), ['Grand Total']);
                $rows[] = array_merge(
                    ['Count'],
                    array_map('strval', array_values($summary['status_counts'])),
                    [(string) array_sum($summary['status_counts'])],
                );
            }

            return;
        }

        foreach ($periodTotals as $fieldName => $total) {
            $rows[] = [CustomReportFieldOptions::all()[$fieldName], $total];
        }
        if ($summary['status_counts'] !== []) {
            $rows[] = ['Attendance Status'];
            $rows[] = ['Status', 'Count'];
            foreach ($summary['status_counts'] as $status => $count) {
                $rows[] = [(string) $status, (string) $count];
            }
            $rows[] = ['Grand Total', (string) array_sum($summary['status_counts'])];
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $fields
     * @return array<int, int>
     */
    private function selectedStatusMasterIds(array $fields): array
    {
        $ids = [];
        foreach ($fields as $field) {
            if (! CustomReportFieldOptions::supportsStatusSelection((string) ($field['field_name'] ?? ''))) {
                continue;
            }

            $selectedIds = $field['status_master_ids'] ?? [];
            if (! is_array($selectedIds)) {
                continue;
            }

            foreach ($selectedIds as $id) {
                if (is_numeric($id) && (int) $id > 0) {
                    $ids[] = (int) $id;
                }
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param  array<int, array<string, mixed>>  $fields
     */
    private function countsHalfStatusAsHalf(array $fields): bool
    {
        foreach ($fields as $field) {
            if (in_array($field['field_name'] ?? '', ['attendance_status', 'attendance_specific_status'], true)
                && filter_var($field['use_in_summary'] ?? false, FILTER_VALIDATE_BOOLEAN)
                && filter_var($field['half_status_count_as_half'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                return true;
            }
        }

        return false;
    }

    private function expandManualPunchFields(array $fields): array
    {
        $expanded = [];

        foreach ($fields as $field) {
            if (($field['field_name'] ?? '') !== 'manual_punch') {
                $expanded[] = $field;

                continue;
            }

            foreach (CustomReportFieldOptions::manualPunchSubfields() as $fieldName => $_label) {
                $expanded[] = array_merge($field, [
                    'field_name' => $fieldName,
                    '_label' => CustomReportFieldOptions::manualPunchSubfields()[$fieldName],
                ]);
            }
        }

        return $expanded;
    }

    /**
     * @param  array<int, string>  $fields
     * @param  Collection<int, User>  $employees
     * @return array{assignments: Collection<int, MasterSnapshot>, values: Collection<int, MasterSnapshot>, approvers: Collection<int, MasterSnapshot>}
     */
    private function snapshots(array $fields, Collection $employees): array
    {
        if ($fields === []) {
            return ['assignments' => collect(), 'values' => collect(), 'approvers' => collect()];
        }

        $snapshotFields = array_intersect($fields, array_keys(self::SNAPSHOT_FIELDS));
        $models = array_values(array_unique(array_map(
            static fn (string $field): string => self::SNAPSHOT_FIELDS[$field]['model'],
            $snapshotFields,
        )));
        $employeeIds = $employees->pluck('id')->filter()->map(static fn ($id): int => (int) $id)->all();
        $assignments = $models === [] ? collect() : MasterSnapshot::query()
            ->whereIn('master_type', $models)
            ->where('for_all', false)
            ->whereIn('user_id', $employeeIds)
            ->orderBy('from_date')
            ->orderBy('id')
            ->get();

        $masterIds = $assignments->pluck('master_id')->map(static fn ($id): int => (int) $id)->all();
        foreach ($snapshotFields as $field) {
            $column = self::SNAPSHOT_FIELDS[$field]['column'];
            if ($column === null) {
                foreach ($employees as $employee) {
                    foreach ($this->roleIds($employee) as $id) {
                        $masterIds[] = $id;
                    }
                }

                continue;
            }

            foreach ($employees as $employee) {
                $masterIds = array_merge($masterIds, $this->attributeIds($employee->getAttribute($column)));
            }
        }
        $masterIds = array_values(array_unique($masterIds));

        $values = $masterIds === [] || $models === [] ? collect() : MasterSnapshot::query()
            ->whereIn('master_type', $models)
            ->whereIn('master_id', $masterIds)
            ->where('for_all', true)
            ->orderBy('from_date')
            ->orderBy('id')
            ->get();

        $approvers = in_array('approvers', $fields, true) && $employeeIds !== []
            ? MasterSnapshot::query()
                ->where('master_type', MasterSnapshot::APPROVERS_SNAPSHOT_TYPE)
                ->whereIn('master_id', $employeeIds)
                ->whereIn('user_id', $employeeIds)
                ->where('for_all', false)
                ->orderBy('from_date')
                ->orderBy('id')
                ->get()
            : collect();

        return ['assignments' => $assignments, 'values' => $values, 'approvers' => $approvers];
    }

    /**
     * @param  array<int, array<string, mixed>>  $fields
     * @param  Collection<int, User>  $employees
     * @param  Collection<int, MasterSnapshot>  $assignmentSnapshots
     * @return array<string, array<int, string>>
     */
    private function liveMasterValues(array $fields, Collection $employees, Collection $assignmentSnapshots): array
    {
        $relations = [
            'blood_group' => ['column' => 'blood_group_id', 'model' => BloodGroup::class, 'value' => 'name'],
        ];
        $models = [];
        foreach ($fields as $field) {
            $fieldName = (string) ($field['field_name'] ?? '');
            $definition = self::SNAPSHOT_FIELDS[$fieldName] ?? $relations[$fieldName] ?? null;
            if ($definition === null) {
                continue;
            }

            $model = $definition['model'];
            $column = $definition['column'] ?? null;
            $ids = [];
            foreach ($employees as $employee) {
                $ids = array_merge(
                    $ids,
                    $column === null
                        ? $this->roleIds($employee)
                        : $this->attributeIds($employee->getAttribute($column)),
                );
            }
            $ids = array_merge(
                $ids,
                $assignmentSnapshots
                    ->where('master_type', $model)
                    ->pluck('master_id')
                    ->map(static fn (mixed $id): int => (int) $id)
                    ->all(),
            );
            $models[$model]['ids'] = array_merge($models[$model]['ids'] ?? [], $ids);
            $models[$model]['fields'][$fieldName] = $definition['value'];
        }

        $values = [];
        foreach ($models as $model => $modelDefinition) {
            $ids = array_values(array_unique($modelDefinition['ids']));
            if ($ids === []) {
                continue;
            }

            $columns = array_values(array_unique(array_merge(['id'], array_values($modelDefinition['fields']))));
            foreach ($model::query()->whereIn('id', $ids)->get($columns) as $record) {
                foreach ($modelDefinition['fields'] as $fieldName => $valueColumn) {
                    $value = $record->getAttribute($valueColumn);
                    if (is_scalar($value) && (string) $value !== '') {
                        $values[$fieldName][(int) $record->getKey()] = (string) $value;
                    }
                }
            }
        }

        return $values;
    }

    /**
     * @param  array<int, array<string, mixed>>  $fields
     * @param  Collection<int, User>  $employees
     * @param  array<int, array<int, array{label: string, sub_sequences: array<int, array<int, array{machine_id: int, machine_name: string, dms_device_id: int|null, access_direction: string|null}>>}>>  $machineInOutSequences
     * @return array<int, array<string, array<string, mixed>>>
     */
    private function attendanceValues(
        array $fields,
        Collection $employees,
        string $fromDate,
        string $toDate,
        array $machineInOutSequences,
        array $fixedWorkHourCategories,
    ): array {
        $attendanceColumns = [
            'attendance_in_time' => 'in_time',
            'attendance_out_time' => 'out_time',
            'late_minutes' => 'late_minutes',
            'early_minutes' => 'early_minutes',
            'working_hrs' => 'work_time',
            'overtime_minutes' => 'total_overtime_minutes',
            'approved_overtime_minutes' => 'approved_overtime_minutes',
        ];
        $requestedFields = array_values(array_intersect(
            array_column($fields, 'field_name'),
            array_merge(
                array_keys($attendanceColumns),
                ['attendance_specific_status', 'attendance_status', 'no_punch', 'shift_name', 'shift_code', 'machine_in_out', 'in_out'],
                array_keys(CustomReportFieldOptions::manualPunchSubfields()),
            ),
        ));
        $requestedAttendanceFields = array_values(array_diff($requestedFields, ['machine_in_out', 'in_out']));
        $statusMasterFilterIds = $this->selectedStatusMasterIds($fields);
        $halfStatusCountAsHalf = $this->countsHalfStatusAsHalf($fields);
        $showFixedHours = collect($fields)->contains(
            static fn (array $field): bool => ($field['field_name'] ?? '') === 'working_hrs'
                && filter_var($field['show_fixed_hrs'] ?? false, FILTER_VALIDATE_BOOLEAN),
        );
        $employeeIds = $employees->pluck('id')->filter()->map(static fn (mixed $id): int => (int) $id)->all();
        $hasManualPunchFields = collect($requestedFields)->contains(
            static fn (string $field): bool => str_starts_with($field, 'manual_punch_'),
        );
        $hasInOut = in_array('in_out', $requestedFields, true);
        if ($employeeIds === [] || ($requestedAttendanceFields === [] && $machineInOutSequences === [] && ! $hasManualPunchFields && ! $hasInOut)) {
            return [];
        }

        $values = [];
        $attendanceRows = [];
        $attendanceStatusCodes = [];
        $attendanceWeekOffDates = [];
        $attendanceHolidayDates = [];
        $shiftIds = [];
        $statusMasterIds = [];
        $fieldFormats = [];
        foreach ($fields as $field) {
            $fieldFormats[$field['field_name'] ?? ''] = $this->fieldFormat($field);
        }
        $columns = ['user_id', 'date'];
        if ($halfStatusCountAsHalf) {
            $columns[] = 'is_half_day';
        }
        foreach ($requestedFields as $field) {
            if (isset($attendanceColumns[$field])) {
                $columns[] = $attendanceColumns[$field];
            }
            if ($field === 'working_hrs' && $showFixedHours) {
                $columns[] = 'shift_in_time';
                $columns[] = 'shift_out_time';
            }
            if ($field === 'shift_name' || $field === 'shift_code') {
                $columns[] = 'shift_id';
            }
            if ($field === 'attendance_status' || $field === 'attendance_specific_status' || $field === 'no_punch') {
                $columns[] = 'status_master_id';
            }
            if ($field === 'no_punch') {
                $columns[] = 'is_weekoff';
                $columns[] = 'is_holiday';
            }
            if ($field === 'late_minutes') {
                $columns[] = 'is_late';
            }
            if ($field === 'early_minutes') {
                $columns[] = 'is_early';
            }
        }
        $columns = array_values(array_unique($columns));
        $firstYear = (int) (new DateTimeImmutable($fromDate))->format('Y');
        $lastYear = (int) (new DateTimeImmutable($toDate))->format('Y');

        for ($year = $firstYear; $requestedAttendanceFields !== [] && $year <= $lastYear; $year++) {
            $yearStart = max($fromDate, $year.'-01-01');
            $yearEnd = min($toDate, $year.'-12-31');
            $attendanceQuery = Attendance::year($year)
                ->whereIn('user_id', $employeeIds)
                ->whereBetween('date', [$yearStart, $yearEnd]);
            $attendances = $attendanceQuery->get($columns);

            foreach ($attendances as $attendance) {
                $attendanceRows[] = $attendance;
                if (in_array('shift_id', $columns, true) && $attendance->shift_id !== null) {
                    $shiftIds[] = (int) $attendance->shift_id;
                }
                if (in_array('status_master_id', $columns, true) && $attendance->status_master_id !== null) {
                    $statusMasterIds[] = (int) $attendance->status_master_id;
                }
            }
        }

        $shiftIds = array_values(array_unique($shiftIds));
        $statusMasterIds = array_values(array_unique($statusMasterIds));
        $shiftSnapshots = in_array('shift_id', $columns, true) && $shiftIds !== []
            ? MasterSnapshot::query()
                ->where('master_type', Shift::class)
                ->where('for_all', true)
                ->whereNull('user_id')
                ->whereIn('master_id', $shiftIds)
                ->whereDate('from_date', '<=', $toDate)
                ->where(static function ($query) use ($fromDate): void {
                    $query->whereNull('to_date')
                        ->orWhereDate('to_date', '>', $fromDate);
                })
                ->orderBy('from_date')
                ->orderBy('id')
                ->get()
            : collect();
        $attendanceStatuses = in_array('status_master_id', $columns, true) && $statusMasterIds !== []
            ? StatusMaster::query()->whereIn('id', $statusMasterIds)->pluck('code', 'id')->all()
            : [];

        foreach ($attendanceRows as $attendance) {
            $date = $attendance->date->toDateString();
            $employeeId = (int) $attendance->user_id;
            if (in_array('is_weekoff', $columns, true) && $attendance->is_weekoff) {
                $attendanceWeekOffDates[$employeeId][$date] = true;
            }
            if (in_array('is_holiday', $columns, true) && $attendance->is_holiday) {
                $attendanceHolidayDates[$employeeId][$date] = true;
            }

            if (in_array('status_master_id', $columns, true)) {
                $statusCode = $attendanceStatuses[(int) $attendance->status_master_id] ?? null;
                if (is_scalar($statusCode) && (string) $statusCode !== '') {
                    $attendanceStatusCodes[$employeeId][$date] = (string) $statusCode;
                    if (in_array('attendance_status', $requestedFields, true)) {
                        $values[$employeeId][$date]['attendance_status'] = (string) $statusCode;
                    }
                    if (in_array('attendance_specific_status', $requestedFields, true)
                        && ($statusMasterFilterIds === [] || in_array((int) $attendance->status_master_id, $statusMasterFilterIds, true))) {
                        $values[$employeeId][$date]['attendance_specific_status'] = (string) $statusCode;
                    }
                }
                if (in_array('is_half_day', $columns, true)) {
                    $values[$employeeId][$date]['is_half_day'] = $attendance->is_half_day ? '1' : '0';
                }
            }

            if (in_array('shift_id', $columns, true) && $attendance->shift_id !== null) {
                $snapshot = $shiftSnapshots
                    ->where('master_id', (int) $attendance->shift_id)
                    ->filter(fn (MasterSnapshot $candidate): bool => $this->coversDate(
                        $candidate,
                        new DateTimeImmutable($date),
                    ))
                    ->sortByDesc(static fn (MasterSnapshot $candidate): string => $candidate->from_date->format('Y-m-d').'-'.str_pad((string) $candidate->id, 12, '0', STR_PAD_LEFT))
                    ->first();

                foreach (['shift_name' => 'name', 'shift_code' => 'code'] as $field => $snapshotKey) {
                    if (! in_array($field, $requestedFields, true)) {
                        continue;
                    }
                    $value = $snapshot?->value[$snapshotKey] ?? null;
                    if (is_scalar($value) && (string) $value !== '') {
                        $values[$employeeId][$date][$field] = (string) $value;
                    }
                }
            }

            foreach ($attendanceColumns as $field => $column) {
                if (! in_array($field, $requestedFields, true)
                    || ($field === 'late_minutes' && ! $attendance->is_late)
                    || ($field === 'early_minutes' && ! $attendance->is_early)) {
                    continue;
                }

                $value = $attendance->getAttribute($column);
                if ($field === 'working_hrs' && $showFixedHours && is_numeric($value)) {
                    $value = $this->fixedWorkHoursValue(
                        (int) $value,
                        $attendance,
                        $fixedWorkHourCategories[$employeeId] ?? null,
                    );
                }
                if ($value instanceof \DateTimeInterface) {
                    $fieldFormat = $fieldFormats[$field] ?? 'default';
                    $format = $fieldFormat === 'default' ? 'H:i:s' : $this->dateFormat($fieldFormat);
                    $value = $value->format($format);
                }
                if (is_scalar($value)) {
                    $values[$employeeId][$date][$field] = (string) $value;
                }
            }
        }

        if (in_array('no_punch', $requestedFields, true)) {
            $employeeCodes = $employees
                ->filter(static fn (User $employee): bool => is_scalar($employee->code) && trim((string) $employee->code) !== '')
                ->mapWithKeys(static fn (User $employee): array => [trim((string) $employee->code) => (int) $employee->getKey()])
                ->all();
            $employeeDmsIds = $employees
                ->filter(static fn (User $employee): bool => is_numeric($employee->dms_user_id) && (int) $employee->dms_user_id > 0)
                ->mapWithKeys(static fn (User $employee): array => [(int) $employee->dms_user_id => (int) $employee->getKey()])
                ->all();
            $employeeIdSet = array_fill_keys($employeeIds, true);
            $attendanceLogDates = [];
            foreach (AttendanceLog::query()
                ->whereBetween('datetime', [$fromDate.' 00:00:00', $toDate.' 23:59:59'])
                ->where(function ($query) use ($employeeIds, $employeeCodes, $employeeDmsIds): void {
                    $query->whereIn('user_id', $employeeIds);
                    if ($employeeCodes !== []) {
                        $query->orWhereIn('user_code', array_keys($employeeCodes));
                    }
                    if ($employeeDmsIds !== []) {
                        $query->orWhereIn('dms_user_id', array_keys($employeeDmsIds));
                    }
                })
                ->get(['user_id', 'user_code', 'dms_user_id', 'datetime']) as $attendanceLog) {
                if ($attendanceLog->datetime === null) {
                    continue;
                }
                $employeeId = $attendanceLog->user_id !== null && isset($employeeIdSet[(int) $attendanceLog->user_id])
                    ? (int) $attendanceLog->user_id
                    : ($employeeCodes[trim((string) $attendanceLog->user_code)]
                        ?? $employeeDmsIds[(int) $attendanceLog->dms_user_id] ?? null);
                if ($employeeId !== null) {
                    $attendanceLogDates[$employeeId][$attendanceLog->datetime->format('Y-m-d')] = true;
                }
            }

            $weekOffDates = [];
            foreach (WeekOffMuster::query()
                ->whereIn('user_id', $employeeIds)
                ->whereBetween('date', [$fromDate, $toDate])
                ->where('is_locked', false)
                ->whereIn('wo_type', [1, 2, 3])
                ->get(['user_id', 'date']) as $weekOff) {
                $weekOffDates[(int) $weekOff->user_id][$weekOff->date->format('Y-m-d')] = true;
            }
            $holidayDates = Holiday::query()
                ->whereBetween('date', [$fromDate, $toDate])
                ->pluck('date')
                ->map(static fn (mixed $date): string => substr((string) $date, 0, 10))
                ->flip()
                ->all();

            $start = new DateTimeImmutable($fromDate);
            $end = (new DateTimeImmutable($toDate))->modify('+1 day');
            foreach ($employees as $employee) {
                $employeeId = (int) $employee->getKey();
                foreach (new DatePeriod($start, new DateInterval('P1D'), $end) as $date) {
                    $dateKey = $date->format('Y-m-d');
                    $isAbsentAttendance = ($attendanceStatusCodes[$employeeId][$dateKey] ?? '') === 'AA';
                    if ($isAbsentAttendance
                        && ! isset($attendanceLogDates[$employeeId][$dateKey])
                        && ! isset($weekOffDates[$employeeId][$dateKey])
                        && ! isset($holidayDates[$dateKey])
                        && ! isset($attendanceWeekOffDates[$employeeId][$dateKey])
                        && ! isset($attendanceHolidayDates[$employeeId][$dateKey])) {
                        $values[$employeeId][$dateKey]['no_punch'] = 'AA';
                    }
                }
            }
        }

        if ($machineInOutSequences !== []) {
            $values = $this->machineInOutAttendanceValues(
                $values,
                $employees,
                $machineInOutSequences,
                $fromDate,
                $toDate,
            );
        }
        if (collect($fields)->contains(
            static fn (array $field): bool => str_starts_with((string) ($field['field_name'] ?? ''), 'manual_punch_'),
        )) {
            $values = $this->manualPunchAttendanceValues(
                $values,
                $employees,
                $fromDate,
                $toDate,
            );
        }
        if ($hasInOut) {
            $inOutField = collect($fields)->first(
                static fn (array $field): bool => ($field['field_name'] ?? '') === 'in_out',
            );
            $timeFormat = $this->fieldFormat(is_array($inOutField) ? $inOutField : ['field_name' => 'in_out']);
            $format = $timeFormat === 'default' ? 'h:i A' : $timeFormat;
            $firstYear = (int) (new DateTimeImmutable($fromDate))->format('Y');
            $lastYear = (int) (new DateTimeImmutable($toDate))->format('Y');
            for ($year = $firstYear; $year <= $lastYear; $year++) {
                if (! Schema::hasTable('in_out_musters'.$year)) {
                    continue;
                }
                $yearStart = max($fromDate, $year.'-01-01');
                $yearEnd = min($toDate, $year.'-12-31');
                $punches = InOutMuster::year($year)
                    ->whereIn('user_id', $employeeIds)
                    ->whereBetween('date', [$yearStart, $yearEnd])
                    ->orderBy('date')
                    ->orderBy('in_time')
                    ->get(['user_id', 'date', 'in_time', 'out_time']);

                $punchesByDate = $punches->groupBy(
                static fn (InOutMuster $punch): string => (string) $punch->user_id.'|'.$punch->date->format('Y-m-d'),
                );
                foreach ($punchesByDate as $groupKey => $dailyPunches) {
                [, $date] = explode('|', $groupKey, 2);
                $actualMinutes = 0;
                $breakMinutes = 0;
                $previousOut = null;
                foreach ($dailyPunches as $punch) {
                    $employeeId = (int) $punch->user_id;
                    $inTime = $punch->in_time;
                    $outTime = $punch->out_time;
                    $inTimeMinute = $inTime === null
                        ? null
                        : new DateTimeImmutable($inTime->format('Y-m-d H:i').':00');
                    $outTimeMinute = $outTime === null
                        ? null
                        : new DateTimeImmutable($outTime->format('Y-m-d H:i').':00');
                    if ($previousOut !== null && $inTimeMinute !== null) {
                        $gapMinutes = (int) floor(($inTimeMinute->getTimestamp() - $previousOut->getTimestamp()) / 60);
                        if ($gapMinutes > 0) {
                            $breakMinutes += $gapMinutes;
                        }
                    }
                    if ($inTimeMinute !== null && $outTimeMinute !== null) {
                        $pairMinutes = (int) floor(($outTimeMinute->getTimestamp() - $inTimeMinute->getTimestamp()) / 60);
                        if ($pairMinutes > 0) {
                            $actualMinutes += $pairMinutes;
                        }
                    }
                    if ($outTimeMinute !== null) {
                        $previousOut = $outTimeMinute;
                    }

                    $inTimeText = $inTime?->format($format) ?? '';
                    $outTimeText = $outTime?->format($format) ?? '';
                    if ($inTimeText === '' && $outTimeText === '') {
                        continue;
                    }
                    $pair = 'IN: '.($inTimeText !== '' ? $inTimeText : '--').' - OUT: '.($outTimeText !== '' ? $outTimeText : '--');
                    $existing = $values[$employeeId][$date]['in_out'] ?? '';
                    $values[$employeeId][$date]['in_out'] = $existing === '' ? $pair : $existing."\n".$pair;
                }
                foreach ($dailyPunches as $punch) {
                    $employeeId = (int) $punch->user_id;
                    $values[$employeeId][$date]['in_out_actual_working_minutes'] = $actualMinutes;
                    $values[$employeeId][$date]['in_out_break_minutes'] = $breakMinutes;
                    break;
                }
                }
            }
        }

        return $values;
    }

    /**
     * @param  Collection<int, User>  $employees
     * @return array<int, array{fix_work_hours: mixed, fix_work_hours_as_per_shift: mixed, fix_work_hours_value: mixed}>
     */
    private function fixedWorkHourCategories(Collection $employees): array
    {
        if (! Schema::hasTable('categories')) {
            return [];
        }

        $employeeCategoryIds = [];
        foreach ($employees as $employee) {
            $categoryId = $employee->getAttribute('category_id');
            if (is_string($categoryId)) {
                $decoded = json_decode($categoryId, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                    $categoryId = $decoded;
                }
            }
            if (is_array($categoryId)) {
                $categoryId = $categoryId[0] ?? null;
            }
            if (is_numeric((string) $categoryId) && (int) $categoryId > 0) {
                $employeeCategoryIds[(int) $employee->getKey()] = (int) $categoryId;
            }
        }

        if ($employeeCategoryIds === []) {
            return [];
        }

        $categories = DB::table('categories')
            ->whereIn('id', array_values(array_unique($employeeCategoryIds)))
            ->get(['id', 'fix_work_hours', 'fix_work_hours_as_per_shift', 'fix_work_hours_value'])
            ->keyBy('id');

        $settings = [];
        foreach ($employeeCategoryIds as $employeeId => $categoryId) {
            $category = $categories->get($categoryId);
            if ($category !== null) {
                $settings[$employeeId] = [
                    'fix_work_hours' => $category->fix_work_hours,
                    'fix_work_hours_as_per_shift' => $category->fix_work_hours_as_per_shift,
                    'fix_work_hours_value' => $category->fix_work_hours_value,
                ];
            }
        }

        return $settings;
    }

    /**
     * @param  array{fix_work_hours: mixed, fix_work_hours_as_per_shift: mixed, fix_work_hours_value: mixed}|null  $category
     */
    private function fixedWorkHoursValue(int $workMinutes, Attendance $attendance, ?array $category): int
    {
        if ($category === null || ! filter_var($category['fix_work_hours'], FILTER_VALIDATE_BOOLEAN)) {
            return $workMinutes;
        }

        if (filter_var($category['fix_work_hours_as_per_shift'], FILTER_VALIDATE_BOOLEAN)) {
            $shiftIn = $attendance->getAttribute('shift_in_time');
            $shiftOut = $attendance->getAttribute('shift_out_time');
            if (! $shiftIn instanceof \DateTimeInterface || ! $shiftOut instanceof \DateTimeInterface) {
                return $workMinutes;
            }

            $shiftStart = DateTimeImmutable::createFromInterface($shiftIn);
            $shiftEnd = DateTimeImmutable::createFromInterface($shiftOut);
            if ($shiftEnd <= $shiftStart) {
                $shiftEnd = $shiftEnd->modify('+1 day');
            }
            $fixedMinutes = (int) round(($shiftEnd->getTimestamp() - $shiftStart->getTimestamp()) / 60);
        } else {
            $fixedMinutes = $this->durationValueToMinutes($category['fix_work_hours_value']);
            if ($fixedMinutes === null) {
                return $workMinutes;
            }
        }

        return $workMinutes > $fixedMinutes ? $fixedMinutes : $workMinutes;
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
        if (preg_match('/^(\d{1,3}):([0-5]\d)(?::[0-5]\d)?$/', $duration, $matches) === 1) {
            return ((int) $matches[1] * 60) + (int) $matches[2];
        }
        if (! is_numeric($duration) || (float) $duration < 0) {
            return null;
        }

        return (int) round((float) $duration * 60);
    }

    /**
     * @param  array<int, array<string, mixed>>  $fields
     * @return array<int, array<int, array{label: string, sub_sequences: array<int, array<int, array{machine_id: int, machine_name: string, dms_device_id: int|null, access_direction: string|null}>>}>
     */
    private function machineInOutSequenceDefinitions(array $fields): array
    {
        $assignments = [];
        $machineIds = [];
        foreach ($fields as $fieldIndex => $field) {
            if (($field['field_name'] ?? '') !== 'machine_in_out' || ! is_array($field['machine_in_out'] ?? null)) {
                continue;
            }

            foreach ($field['machine_in_out'] as $assignment) {
                if (! is_array($assignment)) {
                    continue;
                }
                $machineId = filter_var($assignment['machine_id'] ?? null, FILTER_VALIDATE_INT);
                $sequence = filter_var($assignment['sequence'] ?? null, FILTER_VALIDATE_INT);
                $subSequence = filter_var($assignment['sub_sequence'] ?? null, FILTER_VALIDATE_INT);
                if ($machineId === false || $machineId < 1 || $sequence === false || $sequence < 1
                    || $subSequence === false || $subSequence < 1) {
                    continue;
                }

                $machineIds[] = $machineId;
                $assignments[$fieldIndex][$sequence][$subSequence][] = $machineId;
            }
        }

        $machines = $machineIds === []
            ? collect()
            : Machine::query()
                ->whereIn('id', array_values(array_unique($machineIds)))
                ->get(['id', 'name', 'dms_device_id', 'access_direction'])
                ->keyBy('id');
        $definitions = [];

        foreach ($assignments as $fieldIndex => $sequences) {
            ksort($sequences, SORT_NUMERIC);
            foreach ($sequences as $sequence => $subSequences) {
                ksort($subSequences, SORT_NUMERIC);
                $machineNames = [];
                foreach ($subSequences as $subSequence => $ids) {
                    $subSequences[$subSequence] = [];
                    foreach (array_values(array_unique($ids)) as $machineId) {
                        $machine = $machines->get($machineId);
                        $machineName = (string) ($machine?->name ?: 'Machine '.$machineId);
                        $machineNames[] = $machineName;
                        $subSequences[$subSequence][] = [
                            'machine_id' => $machineId,
                            'machine_name' => $machineName,
                            'dms_device_id' => $machine?->dms_device_id === null ? null : (int) $machine->dms_device_id,
                            'access_direction' => $machine?->access_direction === null
                                ? null
                                : strtolower((string) $machine->access_direction),
                        ];
                    }
                }
                $machineNames = array_values(array_unique($machineNames));
                $label = 'Device Seq '.$sequence;
                if ($machineNames !== []) {
                    $label .= ' ('.implode(', ', $machineNames).')';
                }
                $definitions[$fieldIndex][$sequence] = [
                    'label' => $label,
                    'sub_sequences' => $subSequences,
                ];
            }
        }

        return $definitions;
    }

    /**
     * @param  array<int, array<string, mixed>>  $values
     * @param  Collection<int, User>  $employees
     * @param  array<int, array<int, array{label: string, sub_sequences: array<int, array<int, array{machine_id: int, machine_name: string, dms_device_id: int|null, access_direction: string|null}>>}>>  $machineInOutSequences
     * @return array<int, array<string, array<string, mixed>>>
     */
    private function manualPunchAttendanceValues(
        array $values,
        Collection $employees,
        string $fromDate,
        string $toDate,
    ): array {
        $employeeIds = $employees->pluck('id')->filter()->map(static fn (mixed $id): int => (int) $id)->all();
        if ($employeeIds === []) {
            return $values;
        }

        $directPunches = ManualPunch::query()
            ->with('Users')
            ->whereBetween('punch_date', [$fromDate, $toDate])
            ->whereHas('Users', static fn ($query) => $query->whereIn('users.id', $employeeIds))
            ->orderBy('punch_date')
            ->orderBy('punch_time')
            ->orderBy('id')
            ->get();

        $directByUser = [];
        foreach ($directPunches as $punch) {
            foreach ($punch->Users as $user) {
                $employeeId = (int) $user->id;
                if (! in_array($employeeId, $employeeIds, true)) {
                    continue;
                }
                $directByUser[$employeeId][] = [
                    'punch_date' => $punch->punch_date->format('Y-m-d'),
                    'punch_time' => $punch->punch_time->format('H:i'),
                    'punch_type' => $punchType = ManualPunch::punchTypeLabel($punch->punch_type),
                    'created_at' => $punch->created_at?->format('d-m-Y H:i:s') ?? '',
                ];
            }
        }

        $approvedApplications = ManualPunchApplication::query()
            ->with(['Users', 'approval_statuses'])
            ->whereBetween('punch_date', [$fromDate, $toDate])
            ->whereHas('Users', static fn ($query) => $query->whereIn('users.id', $employeeIds))
            ->orderBy('punch_date')
            ->orderBy('punch_time')
            ->orderBy('id')
            ->get()
            ->filter(static fn (ManualPunchApplication $application): bool => $application->overallApprovalStatus() === 'approved'
            );

        foreach ($approvedApplications as $application) {
            foreach ($application->Users as $user) {
                $employeeId = (int) $user->id;
                if (! in_array($employeeId, $employeeIds, true)) {
                    continue;
                }
                $date = $application->punch_date->format('Y-m-d');
                $directPunchesOnDate = collect($directByUser[$employeeId] ?? [])
                    ->where('punch_date', $date);
                if ($directPunchesOnDate->contains(
                    static fn (array $punch): bool => $punch['punch_time'] === $application->punch_time->format('H:i')
                        && $punch['punch_type'] === ManualPunch::punchTypeLabel($application->punch_type)
                        && $application->manual_punch_id !== null
                )) {
                    continue;
                }

                $directByUser[$employeeId][] = [
                    'punch_date' => $date,
                    'punch_time' => $application->punch_time->format('H:i'),
                    'punch_type' => ManualPunch::punchTypeLabel($application->punch_type),
                    'created_at' => $application->created_at?->format('d-m-Y H:i:s') ?? '',
                ];
            }
        }

        foreach ($directByUser as $employeeId => $punches) {
            foreach ($punches as $punch) {
                $date = $punch['punch_date'];
                foreach ([
                    'manual_punch_time' => $punch['punch_time'],
                    'manual_punch_type' => $punch['punch_type'],
                    'manual_punch_created_on' => $punch['created_at'],
                ] as $field => $value) {
                    $values[$employeeId][$date][$field] = isset($values[$employeeId][$date][$field])
                        ? $values[$employeeId][$date][$field].', '.$value
                        : $value;
                }
            }
        }

        return $values;
    }

    private function machineInOutAttendanceValues(
        array $values,
        Collection $employees,
        array $machineInOutSequences,
        string $fromDate,
        string $toDate,
    ): array {
        $deviceAssignments = [];
        foreach ($machineInOutSequences as $fieldIndex => $sequences) {
            foreach ($sequences as $sequence => $definition) {
                foreach ($definition['sub_sequences'] as $subSequence => $machines) {
                    foreach ($machines as $machine) {
                        if ($machine['dms_device_id'] === null) {
                            continue;
                        }
                        $deviceAssignments[$machine['dms_device_id']][] = [
                            'field_index' => $fieldIndex,
                            'sequence' => $sequence,
                            'sub_sequence' => $subSequence,
                            'access_direction' => $machine['access_direction'],
                        ];
                    }
                }
            }
        }

        if ($deviceAssignments === []) {
            return $values;
        }

        $employeeIds = $employees->pluck('id')->filter()
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();
        $employeeCodes = $employees
            ->filter(static fn (User $employee): bool => is_scalar($employee->code) && trim((string) $employee->code) !== '')
            ->mapWithKeys(static fn (User $employee): array => [trim((string) $employee->code) => (int) $employee->getKey()])
            ->all();
        $employeeDmsIds = $employees
            ->filter(static fn (User $employee): bool => $employee->dms_user_id !== null)
            ->mapWithKeys(static fn (User $employee): array => [(int) $employee->dms_user_id => (int) $employee->getKey()])
            ->all();

        $attendanceWindows = [];
        $windowStarts = [];
        $windowEnds = [];
        $firstYear = (int) (new DateTimeImmutable($fromDate))->format('Y');
        $lastYear = (int) (new DateTimeImmutable($toDate))->format('Y');
        for ($year = $firstYear; $year <= $lastYear; $year++) {
            $yearStart = max($fromDate, $year.'-01-01');
            $yearEnd = min($toDate, $year.'-12-31');
            foreach (Attendance::year($year)
                ->whereIn('user_id', $employeeIds)
                ->whereBetween('date', [$yearStart, $yearEnd])
                ->get(['user_id', 'date', 'in_time', 'out_time', 'shift_in_time', 'shift_out_time']) as $attendance) {
                // Device punches must fall within the attendance record's actual
                // in/out punch window, not shift timings or neighbouring dates.
                $start = $attendance->in_time;
                $end = $attendance->out_time;
                if ($start === null || $end === null) {
                    continue;
                }

                $start = DateTimeImmutable::createFromInterface($start);
                $end = DateTimeImmutable::createFromInterface($end);
                if ($end < $start) {
                    continue;
                }

                $attendanceWindows[(int) $attendance->user_id][] = [
                    'date' => $attendance->date->format('Y-m-d'),
                    'start' => $start,
                    'end' => $end,
                ];
                $windowStarts[] = $start;
                $windowEnds[] = $end;
            }
        }

        if ($attendanceWindows === []) {
            return $values;
        }

        $logStart = min($windowStarts)->format('Y-m-d H:i:s');
        $logEnd = max($windowEnds)->format('Y-m-d H:i:s');
        $punches = [];
        $employeeCodeValues = array_map(
            static fn (mixed $code): string => (string) $code,
            array_keys($employeeCodes),
        );
        foreach (AttendanceLog::query()
            ->where(function ($query) use ($employeeIds, $employeeCodeValues, $employeeDmsIds): void {
                $query->whereIn('user_id', $employeeIds);
                if ($employeeCodeValues !== []) {
                    $query->orWhereIn('user_code', $employeeCodeValues);
                }
                if ($employeeDmsIds !== []) {
                    $query->orWhereIn('dms_user_id', array_keys($employeeDmsIds));
                }
            })
            ->whereIn('dms_device_id', array_keys($deviceAssignments))
            ->whereBetween('datetime', [$logStart, $logEnd])
            ->where('is_ignored', false)
            ->orderBy('datetime')
            ->select(['user_id', 'user_code', 'dms_user_id', 'dms_device_id', 'datetime', 'is_out'])
            ->cursor() as $punch) {
            if ($punch->datetime === null) {
                continue;
            }
            $employeeId = $punch->user_id !== null && in_array((int) $punch->user_id, $employeeIds, true)
                ? (int) $punch->user_id
                : null;
            if ($employeeId === null && $punch->user_code !== null) {
                $employeeId = $employeeCodes[trim((string) $punch->user_code)] ?? null;
            }
            if ($employeeId === null && $punch->dms_user_id !== null) {
                $employeeId = $employeeDmsIds[(int) $punch->dms_user_id] ?? null;
            }
            if ($employeeId === null) {
                continue;
            }
            $punchTime = DateTimeImmutable::createFromInterface($punch->datetime);
            $attendanceDate = null;
            $matchedWindowStart = null;
            foreach ($attendanceWindows[$employeeId] ?? [] as $window) {
                if ($punchTime < $window['start'] || $punchTime > $window['end']) {
                    continue;
                }
                if ($matchedWindowStart === null || $window['start'] > $matchedWindowStart) {
                    $attendanceDate = $window['date'];
                    $matchedWindowStart = $window['start'];
                }
            }
            if ($attendanceDate === null) {
                continue;
            }

            foreach ($deviceAssignments[(int) $punch->dms_device_id] ?? [] as $assignment) {
                // Both-direction devices use the punch direction resolved during attendance processing.
                $direction = (bool) $punch->is_out ? 'out' : 'in';
                $accessDirection = $assignment['access_direction'];
                if (in_array($accessDirection, ['in', '1'], true)) {
                    $direction = 'in';
                } elseif (in_array($accessDirection, ['out', '2'], true)) {
                    $direction = 'out';
                }
                $punchSlot = &$punches[$employeeId][$attendanceDate][$assignment['field_index']][$assignment['sequence']][$assignment['sub_sequence']][$direction];
                if ($direction === 'out' || ! isset($punchSlot)) {
                    $punchSlot = $punch->datetime;
                }
                unset($punchSlot);
            }
        }

        foreach ($punches as $employeeId => $dailyPunches) {
            foreach ($dailyPunches as $date => $fieldPunches) {
                foreach ($fieldPunches as $fieldIndex => $sequencePunches) {
                    foreach ($sequencePunches as $sequence => $subSequencePunches) {
                        $inTime = null;
                        // Ordered sub-sequences define which configured endpoint is used for each direction.
                        foreach ($machineInOutSequences[$fieldIndex][$sequence]['sub_sequences'] ?? [] as $subSequence => $_machines) {
                            $time = $subSequencePunches[$subSequence]['in'] ?? null;
                            if ($time !== null) {
                                $inTime = $time;
                                break;
                            }
                        }

                        $outTime = null;
                        foreach (array_reverse($machineInOutSequences[$fieldIndex][$sequence]['sub_sequences'] ?? [], true) as $subSequence => $_machines) {
                            $time = $subSequencePunches[$subSequence]['out'] ?? null;
                            if ($time !== null) {
                                $outTime = $time;
                                break;
                            }
                        }

                        $values[$employeeId][$date]['machine_in_out'][$fieldIndex][$sequence]
                            = $this->formatMachineInOutPair(
                                $inTime,
                                $outTime,
                                $this->defaultReportFormat('time'),
                            );
                    }
                }
            }
        }

        return $values;
    }

    private function formatMachineInOutPair(
        ?\DateTimeInterface $inTime,
        ?\DateTimeInterface $outTime,
        string $timeFormat,
    ): string {
        $format = $timeFormat === 'default' ? 'h:i A' : $timeFormat;
        $in = $inTime?->format($format) ?? '';
        $out = $outTime?->format($format) ?? '';
        if ($in === '' && $out === '') {
            return '';
        }
        if ($in === '' || $out === '') {
            return $in.' - '.$out;
        }

        $duration = $outTime->getTimestamp() >= $inTime->getTimestamp()
            ? ' ('.$this->formatMinutes((int) floor(($outTime->getTimestamp() - $inTime->getTimestamp()) / 60), 'hh_mm').')'
            : '';

        return $in.' - '.$out.$duration;
    }

    /**
     * @param  array{assignments: Collection<int, MasterSnapshot>, values: Collection<int, MasterSnapshot>, approvers: Collection<int, MasterSnapshot>}  $snapshots
     * @param  array<string, array<int, string>>  $liveMasterValues
     * @param  array<int, array<string, array<string, string>>>  $attendanceValues
     */
    private function masterSectionValue(
        User $employee,
        string $field,
        array $snapshots,
        array $liveMasterValues,
        array $attendanceValues,
        mixed $format,
        string $fromDate,
        string $toDate,
        string $dateFormat,
        int $selectedPeriodDays,
    ): string {
        if (! isset(self::SNAPSHOT_FIELDS[$field])) {
            $date = $field === 'approvers'
                ? new DateTimeImmutable($toDate)
                : new DateTimeImmutable($fromDate);

            return $this->employeeValue(
                $employee,
                $field,
                $snapshots,
                $liveMasterValues,
                $attendanceValues,
                $format,
                $date,
                $selectedPeriodDays,
            );
        }

        $periods = [];
        $start = new DateTimeImmutable($fromDate);
        $end = (new DateTimeImmutable($toDate))->modify('+1 day');
        foreach (new DatePeriod($start, new DateInterval('P1D'), $end) as $date) {
            $value = $this->snapshotValue($employee, $field, $snapshots, $liveMasterValues, $date);
            $lastIndex = count($periods) - 1;
            if ($lastIndex >= 0 && $periods[$lastIndex]['value'] === $value) {
                $periods[$lastIndex]['to'] = $date;

                continue;
            }

            $periods[] = ['value' => $value, 'from' => $date, 'to' => $date];
        }

        $distinctValues = array_values(array_unique(array_filter(
            array_column($periods, 'value'),
            static fn (string $value): bool => $value !== '',
        )));
        if (count($distinctValues) <= 1) {
            return $distinctValues[0] ?? '';
        }

        $descriptions = [];
        foreach ($periods as $period) {
            if ($period['value'] === '') {
                continue;
            }

            $from = $period['from']->format($dateFormat);
            $to = $period['to']->format($dateFormat);
            $range = $from === $to ? $from : $from.' to '.$to;
            $descriptions[] = $period['value'].' ('.$range.')';
        }

        return implode(', ', $descriptions);
    }

    /**
     * @param  array{assignments: Collection<int, MasterSnapshot>, values: Collection<int, MasterSnapshot>, approvers: Collection<int, MasterSnapshot>}  $snapshots
     * @param  array<string, array<int, string>>  $liveMasterValues
     * @param  array<int, array<string, array<string, string>>>  $attendanceValues
     */
    private function employeeValue(
        User $employee,
        string $field,
        array $snapshots,
        array $liveMasterValues,
        array $attendanceValues,
        mixed $format,
        ?DateTimeImmutable $date,
        int $selectedPeriodDays,
        ?int $periodDayNumber = null,
    ): string {
        if ($field === 'month_total_days') {
            return (string) ($periodDayNumber ?? $selectedPeriodDays);
        }

        if ($field === 'approvers') {
            $employeeId = $employee->getKey();
            if ($employeeId === null) {
                return '';
            }

            $dateToCheck = $date ?? new DateTimeImmutable('today');
            $snapshot = $snapshots['approvers']
                ->where('user_id', $employeeId)
                ->where('master_id', $employeeId)
                ->filter(fn (MasterSnapshot $candidate): bool => $this->coversDate($candidate, $dateToCheck))
                ->sortByDesc(static fn (MasterSnapshot $candidate): string => $candidate->from_date->format('Y-m-d').'-'.str_pad((string) $candidate->id, 12, '0', STR_PAD_LEFT))
                ->first();
            $approvalFlows = $snapshot?->value['approval_flows'] ?? null;
            if (! is_array($approvalFlows)) {
                $legacyApprovers = $snapshot?->value['approvers'] ?? [];

                return is_array($legacyApprovers)
                    ? implode(', ', array_filter(array_map(static fn (mixed $name): string => is_scalar($name) ? (string) $name : '', $legacyApprovers)))
                    : '';
            }

            $flowDescriptions = [];
            foreach ($approvalFlows as $approvalFlow) {
                if (! is_array($approvalFlow)) {
                    continue;
                }

                $levels = [];
                foreach ($approvalFlow['levels'] ?? [] as $level) {
                    if (! is_array($level)) {
                        continue;
                    }

                    $approvers = [];
                    foreach ($level['approvers'] ?? [] as $approver) {
                        if (! is_array($approver)) {
                            continue;
                        }

                        $name = trim((string) ($approver['name'] ?? ''));
                        $code = trim((string) ($approver['code'] ?? ''));
                        $identity = $name !== '' ? $name : $code;
                        if ($identity === '') {
                            $identity = (string) ($approver['id'] ?? '');
                        } elseif ($code !== '' && $code !== $name) {
                            $identity .= ' ('.$code.')';
                        }
                        if ($identity !== '') {
                            $approvers[] = $identity;
                        }
                    }

                    $levels[] = 'Level '.(int) ($level['level'] ?? 0).': '.($approvers === [] ? '—' : implode(', ', $approvers));
                }

                $module = trim((string) ($approvalFlow['module'] ?? 'Approval Flow'));
                $flowCode = trim((string) ($approvalFlow['flow_code'] ?? ''));
                $flowLabel = $module.($flowCode !== '' ? ' ('.$flowCode.')' : '');
                $flowDescriptions[] = $flowLabel.($levels === [] ? '' : ' - '.implode('; ', $levels));
            }

            return implode(' | ', $flowDescriptions);
        }

        if (in_array($field, [
            'shift_name',
            'shift_code',
            'attendance_in_time',
            'attendance_out_time',
            'attendance_specific_status',
            'attendance_status',
            'no_punch',
            'late_minutes',
            'early_minutes',
            'working_hrs',
            'in_out',
            'overtime_minutes',
            'approved_overtime_minutes',
            'manual_punch_time',
            'manual_punch_type',
            'manual_punch_created_on',
        ], true)) {
            $employeeValues = $attendanceValues[(int) $employee->getKey()] ?? [];
            $formatValue = fn (string $value): string => CustomReportFieldOptions::supportsMinuteFormat($field)
                ? $this->formatMinutes((int) $value, $format)
                : $value;
            if ($date !== null) {
                $value = $employeeValues[$date->format('Y-m-d')][$field] ?? '';
                if ($value === '' && in_array($field, ['late_minutes', 'early_minutes'], true)) {
                    return $this->formatMinutes(0, $format);
                }

                return $value === '' ? '' : $formatValue($value);
            }

            return implode(', ', array_values(array_unique(array_filter(array_map(
                fn (array $dailyValues): string => isset($dailyValues[$field])
                    ? $formatValue($dailyValues[$field])
                    : '',
                $employeeValues,
            )))));
        }

        $columns = [
            'emp_code' => 'code',
            'emp_card' => 'card',
            'name' => 'name',
            'first_name' => 'fname',
            'middle_name' => 'mname',
            'last_name' => 'lname',
            'joining_date' => 'join_date',
            'left_date' => 'left_date',
            'left_remark' => 'left_reason',
            'last_login' => 'last_login_at',
            'aadhar_card' => 'aadhar_number',
            'uan_no' => 'uan_number',
            'esic_no' => 'esic_number',
            'pan_no' => 'pan_number',
            'status' => 'status',
            'birth_date' => 'dob',
            'gender' => 'gender',
            'phone' => 'number',
            'email' => 'email',
        ];

        if (isset(self::SNAPSHOT_FIELDS[$field])) {
            return $this->snapshotValue($employee, $field, $snapshots, $liveMasterValues, $date);
        }

        if (isset($liveMasterValues[$field])) {
            return implode(', ', array_filter(array_map(
                static fn (int $id): string => $liveMasterValues[$field][$id] ?? '',
                $this->attributeIds($employee->getAttribute('blood_group_id')),
            )));
        }

        if ($field === 'height' || $field === 'width') {
            $personalInfo = $employee->relationLoaded('personalInfo') ? $employee->getRelation('personalInfo') : null;
            $value = $personalInfo?->getAttribute($field === 'height' ? 'height' : 'weight');

            return is_scalar($value) ? (string) $value : '';
        }

        if ($field === 'address' || $field === 'current_address') {
            $addresses = $employee->relationLoaded('addresses') ? $employee->getRelation('addresses') : collect();
            $address = $addresses->firstWhere('is_current_address', true) ?? $addresses->first();
            if ($address === null) {
                return '';
            }
            $prefix = $field === 'current_address' ? 'current_' : '';

            return implode(', ', array_filter(array_map(
                static fn (string $part): string => (string) ($address->getAttribute($prefix.$part) ?? ''),
                ['flat_building', 'house_no', 'flore', 'street', 'landmark', 'city', 'state', 'country', 'pincode'],
            )));
        }

        if (in_array($field, ['emergency_contact_name', 'emergency_contact_number', 'emergency_contact_address'], true)) {
            $personalInfo = $employee->relationLoaded('personalInfo') ? $employee->getRelation('personalInfo') : null;
            $attribute = [
                'emergency_contact_name' => 'emergency_name',
                'emergency_contact_number' => 'emergency_number',
                'emergency_contact_address' => 'emergency_address',
            ][$field];
            $value = $personalInfo?->getAttribute($attribute);

            return is_scalar($value) ? (string) $value : '';
        }

        if (! isset($columns[$field])) {
            return '';
        }

        $value = $employee->getAttribute($columns[$field]);
        if ($value instanceof \DateTimeInterface) {
            return $value->format($this->dateFormat($format));
        }

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * @param  array{assignments: Collection<int, MasterSnapshot>, values: Collection<int, MasterSnapshot>, approvers: Collection<int, MasterSnapshot>}  $snapshots
     * @param  array<string, array<int, string>>  $liveMasterValues
     */
    private function snapshotValue(
        User $employee,
        string $field,
        array $snapshots,
        array $liveMasterValues,
        ?DateTimeImmutable $date,
    ): string {
        $definition = self::SNAPSHOT_FIELDS[$field];
        $model = $definition['model'];
        $valueKey = $definition['value'];
        $assignedIds = $definition['column'] === null
            ? $this->roleIds($employee)
            : $this->attributeIds($employee->getAttribute($definition['column']));

        if ($date !== null && $employee->getKey() !== null) {
            $assignmentHistory = $snapshots['assignments']
                ->where('master_type', $model)
                ->where('user_id', $employee->getKey());

            if ($assignmentHistory->isNotEmpty()) {
                $effectiveAssignments = $assignmentHistory
                    ->filter(fn (MasterSnapshot $snapshot): bool => $this->coversDate($snapshot, $date))
                    ->unique('master_id');
                if ($effectiveAssignments->isNotEmpty()) {
                    $assignedIds = $effectiveAssignments->pluck('master_id')->map(static fn ($id): int => (int) $id)->all();
                }
            }
        }

        $dateString = ($date ?? new DateTimeImmutable('today'))->format('Y-m-d');
        $result = [];
        foreach ($assignedIds as $id) {
            $snapshot = $snapshots['values']
                ->where('master_type', $model)
                ->where('master_id', $id)
                ->filter(fn (MasterSnapshot $candidate): bool => $this->coversDate($candidate, new DateTimeImmutable($dateString)))
                ->sortByDesc(static fn (MasterSnapshot $candidate): string => $candidate->from_date->format('Y-m-d').'-'.str_pad((string) $candidate->id, 12, '0', STR_PAD_LEFT))
                ->first();

            $value = $snapshot?->value[$valueKey] ?? null;
            if (! is_scalar($value) || trim((string) $value) === '') {
                $value = $liveMasterValues[$field][$id] ?? null;
            }
            if ($field === 'leave_group_name' && ($value === null || $value === '')) {
                $value = $snapshot?->value['code'] ?? null;
            }
            if (is_scalar($value) && (string) $value !== '') {
                $result[] = (string) $value;
            }
        }

        return implode(', ', array_values(array_unique($result)));
    }

    private function coversDate(MasterSnapshot $snapshot, DateTimeImmutable $date): bool
    {
        $day = $date->format('Y-m-d');

        return $snapshot->from_date->format('Y-m-d') <= $day
            && ($snapshot->to_date === null || $snapshot->to_date->format('Y-m-d') > $day);
    }

    /**
     * @return array<int, int>
     */
    private function roleIds(User $employee): array
    {
        if (! $employee->relationLoaded('roles')) {
            return [];
        }

        return $employee->getRelation('roles')
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * @return array<int, int>
     */
    private function attributeIds(mixed $value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $value = $decoded;
            }
        }

        return array_values(array_filter(
            array_map(static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0, (array) $value),
            static fn (int $id): bool => $id > 0,
        ));
    }

    private function dateFormat(mixed $format): string
    {
        return is_string($format) && $format !== '' && $format !== 'default'
            ? $format
            : 'Y-m-d';
    }

    private function formatMinutes(int $minutes, mixed $format): string
    {
        return match ($format) {
            'hh_mm' => ($minutes < 0 ? '-' : '').sprintf('%02d:%02d', intdiv(abs($minutes), 60), abs($minutes) % 60),
            'decimal' => number_format($minutes / 60, 2, '.', ''),
            default => (string) $minutes,
        };
    }
}
