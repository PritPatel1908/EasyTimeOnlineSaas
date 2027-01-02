<?php

namespace Database\Seeders\Tenant;

use App\Models\Tenant\CustomReport;
use App\Models\Tenant\StatusMaster;
use App\Support\CustomReportDateRange;
use Illuminate\Database\Seeder;

class AttendanceSpecificStatusReportSeeder extends Seeder
{
    private const REPORT_NAME = 'Attendance Specific Status Report';

    private const DEFAULT_STATUS_CODES = ['AA', 'AP', 'PA', 'AWO', 'WOP', 'AHL', 'HLA'];

    public function run(): void
    {
        foreach ([
            'AA' => 'The individual is absent.',
            'AP' => 'The individual is absent in the second half.',
            'PA' => 'The individual is present in the second half.',
            'AWO' => 'The individual is absent on a week off.',
            'WOP' => 'The individual is present in week off.',
            'AHL' => 'The individual is absent on a public or designated holiday.',
            'HLA' => 'The individual is absent on a public or designated holiday.',
        ] as $code => $description) {
            StatusMaster::query()->firstOrCreate(
                ['code' => $code],
                [
                    'alias' => $code,
                    'description' => $description,
                ],
            );
        }

        $statusMasterIds = StatusMaster::query()
            ->whereIn('code', self::DEFAULT_STATUS_CODES)
            ->pluck('id', 'code')
            ->all();

        $selectedStatusIds = array_map(
            static fn (string $code): int => (int) $statusMasterIds[$code],
            self::DEFAULT_STATUS_CODES,
        );
        $dateRange = app(CustomReportDateRange::class)->resolve('this_month');
        $report = CustomReport::query()->firstOrCreate(
            ['report_name' => self::REPORT_NAME],
            [
                'from_date' => $dateRange['from']->toDateString(),
                'to_date' => $dateRange['to']->toDateString(),
                'date_range_preset' => 'this_month',
                'report_orientation' => 'vertical',
                'summary_orientation' => 'horizontal',
                'status' => 1,
            ],
        );

        $fieldNames = [
            'emp_code',
            'emp_card',
            'name',
            'company_name',
            'department_name',
            'designation_name',
            'category_name',
            'date',
            'attendance_specific_status',
        ];
        $fields = array_map(static function (string $fieldName) use ($selectedStatusIds): array {
            $isSpecificStatus = $fieldName === 'attendance_specific_status';

            return [
                'field_name' => $fieldName,
                'date_time_format' => 'default',
                'minute_format' => 'default',
                'status_master_ids' => $isSpecificStatus ? $selectedStatusIds : [],
                'use_in_summary' => $isSpecificStatus,
                'half_status_count_as_half' => false,
            ];
        }, $fieldNames);

        $report->custom_report_details()->firstOrCreate([], [
            'custom_report_fields' => $fields,
            'custom_report_filter' => [],
        ]);
    }
}
