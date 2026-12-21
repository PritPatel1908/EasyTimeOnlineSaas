<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ReportFormat;
use App\Models\Tenant\User;
use App\Support\CustomReportExporter;
use App\Support\CustomReportTableBuilder;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Style\Border;
use Tests\TestCase;

class CustomReportExporterTest extends TestCase
{
    public function test_employee_report_includes_each_selected_employee_and_each_date_vertically(): void
    {
        $employee = new User(['code' => 'E001', 'name' => 'Employee One']);
        $table = (new CustomReportTableBuilder)->buildForEmployees(
            [
                ['field_name' => 'emp_code'],
                ['field_name' => 'name'],
                ['field_name' => 'date', 'date_time_format' => 'd/m/Y'],
            ],
            '2026-11-14',
            '2026-11-15',
            'vertical',
            [$employee],
        );

        $this->assertSame([], $table['headers']);
        $this->assertSame([
            ['Emp Code', 'Name'],
            ['E001', 'Employee One'],
            [],
            ['Date'],
            ['14/11/2026'],
            ['15/11/2026'],
        ], $table['rows']);
    }

    public function test_employee_report_uses_dates_as_columns_horizontally(): void
    {
        $employee = new User(['code' => 'E001', 'name' => 'Employee One']);
        $table = (new CustomReportTableBuilder)->buildForEmployees(
            [
                ['field_name' => 'emp_code'],
                ['field_name' => 'date'],
                ['field_name' => 'name'],
            ],
            '2026-11-14',
            '2026-11-15',
            'horizontal',
            [$employee],
        );

        $this->assertSame([], $table['headers']);
        $this->assertSame([
            ['Emp Code', 'Name'],
            ['E001', 'Employee One'],
            [],
            ['Date', '2026-11-14', '2026-11-15'],
        ], $table['rows']);
    }

    public function test_last_login_can_be_formatted_as_a_combined_date_and_time(): void
    {
        $employee = new User(['last_login_at' => '2026-11-20 09:14:00']);
        $table = (new CustomReportTableBuilder)->buildForEmployees(
            [['field_name' => 'last_login', 'date_time_format' => 'd-m-Y H:i']],
            '2026-11-20',
            '2026-11-20',
            'vertical',
            [$employee],
        );

        $this->assertSame([['20-11-2026 09:14']], $table['rows']);
    }

    public function test_csv_export_contains_the_header_row_without_data_rows(): void
    {
        Storage::fake('local');
        $path = 'custom-report-exports/test/report.csv';

        app(CustomReportExporter::class)->store(
            ReportFormat::csv,
            ['Employee Code', 'Name'],
            'Test Report',
            'vertical',
            $path,
        );

        $rows = array_map('str_getcsv', explode("\n", trim(Storage::disk('local')->get($path))));
        $this->assertSame([['Employee Code', 'Name']], $rows);
    }

    public function test_csv_export_contains_data_rows(): void
    {
        Storage::fake('local');
        $path = 'custom-report-exports/test/report-with-rows.csv';

        app(CustomReportExporter::class)->store(
            ReportFormat::csv,
            ['Date'],
            'Test Report',
            'vertical',
            $path,
            [['2026-11-14'], ['2026-11-15']],
        );

        $rows = array_map('str_getcsv', explode("\n", trim(Storage::disk('local')->get($path))));
        $this->assertSame([['Date'], ['2026-11-14'], ['2026-11-15']], $rows);
    }

    public function test_csv_export_preserves_per_employee_report_sections_without_a_shared_header(): void
    {
        Storage::fake('local');
        $path = 'custom-report-exports/test/employee-sections.csv';

        app(CustomReportExporter::class)->store(
            ReportFormat::csv,
            [],
            'Test Report',
            'vertical',
            $path,
            [
                ['Emp Code', 'Name'],
                ['E001', 'Employee One'],
                ['Date', 'Attendance Status'],
                ['2026-11-14', 'PP'],
            ],
        );

        $rows = array_map('str_getcsv', explode("\n", trim(Storage::disk('local')->get($path))));
        $this->assertSame([
            ['Emp Code', 'Name'],
            ['E001', 'Employee One'],
            ['Date', 'Attendance Status'],
            ['2026-11-14', 'PP'],
        ], $rows);
    }

    public function test_xlsx_export_contains_the_header_row_without_data_rows(): void
    {
        Storage::fake('local');
        $path = 'custom-report-exports/test/report.xlsx';

        app(CustomReportExporter::class)->store(
            ReportFormat::xlsx,
            ['Employee Code', 'Name'],
            'Test Report',
            'vertical',
            $path,
        );

        $spreadsheet = IOFactory::load(Storage::disk('local')->path($path));
        $this->assertSame([['Employee Code', 'Name']], $spreadsheet->getActiveSheet()->toArray());
    }

    public function test_xlsx_export_wraps_only_cells_containing_in_out_pairs(): void
    {
        Storage::fake('local');
        $path = 'custom-report-exports/test/in-out-lines.xlsx';

        app(CustomReportExporter::class)->store(
            ReportFormat::xlsx,
            [],
            'Test Report',
            'vertical',
            $path,
            [
                ['Emp Code', 'Name'],
                ['E001', 'Employee One'],
                [],
                ['Date', 'In Out'],
                ['21/12', "IN: 08:56 AM - OUT: 08:56 AM\nIN: 08:58 AM - OUT: 09:33 AM"],
            ],
        );

        $spreadsheet = IOFactory::load(Storage::disk('local')->path($path));
        $sheet = $spreadsheet->getActiveSheet();

        $this->assertFalse($sheet->getStyle('B2')->getAlignment()->getWrapText());
        $this->assertTrue($sheet->getStyle('B5')->getAlignment()->getWrapText());
        $this->assertGreaterThan(
            15,
            $sheet->getRowDimension(5)->getRowHeight(),
        );
    }

    public function test_xlsx_export_preserves_per_employee_report_sections_without_a_shared_header(): void
    {
        Storage::fake('local');
        $path = 'custom-report-exports/test/employee-sections.xlsx';

        app(CustomReportExporter::class)->store(
            ReportFormat::xlsx,
            [],
            'Test Report',
            'vertical',
            $path,
            [
                ['Emp Code', 'Name'],
                ['E001', 'Employee One'],
                [],
                ['Date', 'Attendance Status'],
                ['2026-11-14', 'PP'],
                [],
                ['Summary'],
                ['Late Minutes', '5'],
                [],
                ['Emp Code', 'Name'],
                ['E002', 'Employee Two'],
                ['Date', 'Attendance Status'],
                ['2026-11-14', 'AA'],
            ],
        );

        $spreadsheet = IOFactory::load(Storage::disk('local')->path($path));
        $this->assertSame([
            ['Emp Code', 'Name'],
            ['E001', 'Employee One'],
            [null, null],
            ['Date', 'Attendance Status'],
            ['2026-11-14', 'PP'],
            [null, null],
            ['Summary', null],
            ['Late Minutes', '5'],
            [null, null],
            ['Emp Code', 'Name'],
            ['E002', 'Employee Two'],
            ['Date', 'Attendance Status'],
            ['2026-11-14', 'AA'],
        ], $spreadsheet->getActiveSheet()->toArray());
        $this->assertSame(
            Border::BORDER_THIN,
            $spreadsheet->getActiveSheet()->getStyle('B5')->getBorders()->getLeft()->getBorderStyle(),
        );
        $this->assertSame(
            Border::BORDER_THIN,
            $spreadsheet->getActiveSheet()->getStyle('B5')->getBorders()->getBottom()->getBorderStyle(),
        );
        $this->assertSame(
            Border::BORDER_MEDIUM,
            $spreadsheet->getActiveSheet()->getStyle('B8')->getBorders()->getBottom()->getBorderStyle(),
        );
        $this->assertSame(
            Border::BORDER_NONE,
            $spreadsheet->getActiveSheet()->getStyle('B6')->getBorders()->getLeft()->getBorderStyle(),
        );
        $this->assertSame(
            Border::BORDER_MEDIUM,
            $spreadsheet->getActiveSheet()->getStyle('A10')->getBorders()->getTop()->getBorderStyle(),
        );
    }
}
