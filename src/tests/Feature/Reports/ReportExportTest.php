<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Exports\Reports\FacultyProgressExport;
use App\Exports\Reports\GradeSheetExport;
use App\Exports\Reports\PerformanceReportExport;
use App\Models\Role;
use App\Models\User;
use App\Services\Reports\FacultyProgressService;
use App\Services\Reports\GradeSheetService;
use App\Services\Reports\PerformanceReportService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Tests\Concerns\CreatesReportData;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class ReportExportTest extends TestCase
{
    use CreatesReportData;
    use CreatesUsers;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $this->admin = $this->userWithRole('admin');
    }

    public function test_export_requires_both_view_and_export_permissions(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Инженерия');
        $diary = $this->reportDiary($this->reportStudent($faculty, $department, $group), $this->userWithRole('teacher'));
        $this->reportWeek($diary, 1, 'draft');

        $exportOnly = Role::findOrCreate('export_only', 'web');
        $exportOnly->syncPermissions(['reports.export']);
        $exporter = $this->userWithRole('export_only');

        $this->actingAs($exporter)
            ->get('/api/v1/reports/performance/export')
            ->assertForbidden();

        $viewOnly = Role::findOrCreate('view_only', 'web');
        $viewOnly->syncPermissions(['reports.view']);
        $viewer = $this->userWithRole('view_only');

        $this->actingAs($viewer)
            ->get('/api/v1/reports/performance/export')
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->get('/api/v1/reports/performance/export')
            ->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $this->admin->id,
            'action' => 'report.exported',
        ]);
    }

    public function test_all_exports_have_the_documented_headings(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Инженерия');
        $tutor = $this->userWithRole('teacher');
        $diary = $this->reportDiary($this->reportStudent($faculty, $department, $group, 'Иванов'), $tutor);
        $this->reportWeek($diary, 1, 'checked');
        $this->reportReviewer($diary, $tutor, 80);

        $performance = app(PerformanceReportService::class)->build($this->admin, ['min_overdue' => 0]);
        $performanceSheet = $this->sheet(new PerformanceReportExport($performance['rows']));
        $this->assertSame('Студент', $performanceSheet->getCell('A1')->getValue());
        $this->assertSame('Просрочено', $performanceSheet->getCell('M1')->getValue());
        $this->assertSame('Статус', $performanceSheet->getCell('R1')->getValue());
        $this->assertSame('Иванов Иван', $performanceSheet->getCell('A2')->getValue());

        $gradeSheet = app(GradeSheetService::class)->build($this->admin, []);
        $gradeSheetSheet = $this->sheet(new GradeSheetExport($gradeSheet['rows']));
        $this->assertSame('Студент', $gradeSheetSheet->getCell('A1')->getValue());
        $this->assertSame('Опубликован', $gradeSheetSheet->getCell('L1')->getValue());

        $progress = app(FacultyProgressService::class)->build($this->admin, []);
        $progressSheet = $this->sheet(new FacultyProgressExport($progress['rows']));
        $this->assertSame('Факультет', $progressSheet->getCell('A1')->getValue());
        $this->assertSame('Успешно опубликованных (> 70)', $progressSheet->getCell('M1')->getValue());
    }

    public function test_formula_like_values_are_written_as_text(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Инженерия');
        $tutor = $this->userWithRole('teacher');
        $student = $this->reportStudent($faculty, $department, $group, '=1+1');
        $diary = $this->reportDiary($student, $tutor);
        $this->reportWeek($diary, 1, 'draft');

        $result = app(PerformanceReportService::class)->build($this->admin, ['min_overdue' => 0]);
        $sheet = $this->sheet(new PerformanceReportExport($result['rows']));
        $cell = $sheet->getCell('A2');

        $this->assertSame(DataType::TYPE_STRING, $cell->getDataType());
        $this->assertStringContainsString('=1+1', (string) $cell->getValue());
    }

    private function sheet(Export $export): Worksheet
    {
        $raw = Excel::raw($export, ExcelWriter::XLSX);
        $path = sys_get_temp_dir().'/report-'.bin2hex(random_bytes(6)).'.xlsx';

        file_put_contents($path, $raw);

        $sheet = IOFactory::load($path)->getActiveSheet();
        unlink($path);

        return $sheet;
    }
}
