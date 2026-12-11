<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Enums\ReportExportStatus;
use App\Exports\Reports\FacultyProgressExport;
use App\Exports\Reports\GradeSheetExport;
use App\Exports\Reports\PerformanceReportExport;
use App\Jobs\GenerateReportExport;
use App\Models\ReportExport;
use App\Models\Role;
use App\Models\User;
use App\Services\Reports\FacultyProgressService;
use App\Services\Reports\GradeSheetService;
use App\Services\Reports\PerformanceReportService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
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

    public function test_queued_export_rejects_a_report_above_the_row_cap(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Инженерия');

        foreach (['Первый', 'Второй'] as $lastName) {
            $student = $this->reportStudent($faculty, $department, $group, $lastName);
            $this->reportWeek($this->reportDiary($student, $this->userWithRole('teacher')), 1, 'draft');
        }

        config(['reports.export_max_rows' => 1]);

        $this->actingAs($this->admin)
            ->postJson('/api/v1/reports/performance/exports')
            ->assertStatus(422)
            ->assertJsonPath('code', 'export_too_large');
    }

    public function test_queued_export_creation_is_limited_to_five_per_hour(): void
    {
        Queue::fake();

        for ($request = 0; $request < 5; $request++) {
            $this->actingAs($this->admin)
                ->postJson('/api/v1/reports/performance/exports')
                ->assertStatus(202);
        }

        $this->actingAs($this->admin)
            ->postJson('/api/v1/reports/performance/exports')
            ->assertStatus(429);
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

    public function test_sync_export_follows_query_locale_over_accept_language(): void
    {
        $response = $this->actingAs($this->admin)
            ->withHeader('Accept-Language', 'en-US')
            ->get('/api/v1/reports/performance/export?locale=ru&min_overdue=0')
            ->assertOk();

        $sheet = IOFactory::load($response->getFile()->getPathname())->getActiveSheet();

        $this->assertSame('Студент', $sheet->getCell('A1')->getValue());
        $this->assertSame('Просрочено', $sheet->getCell('M1')->getValue());
    }

    public function test_queued_export_keeps_the_request_locale(): void
    {
        Queue::fake();

        $this->actingAs($this->admin)
            ->withHeader('Accept-Language', 'en-US')
            ->postJson('/api/v1/reports/performance/exports?locale=ru')
            ->assertStatus(202);

        $this->assertDatabaseHas('report_exports', [
            'user_id' => $this->admin->id,
            'locale' => 'ru',
        ]);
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

    public function test_full_export_is_queued_and_owner_scoped(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Инженерия');
        $diary = $this->reportDiary($this->reportStudent($faculty, $department, $group), $this->userWithRole('teacher'));
        $this->reportWeek($diary, 1, 'draft');

        Queue::fake();

        $id = $this->actingAs($this->admin)
            ->postJson('/api/v1/reports/performance/exports')
            ->assertStatus(202)
            ->assertJsonPath('data.status', 'pending')
            ->json('data.id');

        Queue::assertPushed(GenerateReportExport::class);
        $this->assertDatabaseHas('report_exports', [
            'id' => $id,
            'user_id' => $this->admin->id,
            'report' => 'performance',
        ]);

        $this->actingAs($this->userWithRole('teacher'))
            ->getJson("/api/v1/reports/exports/{$id}")
            ->assertNotFound();

        $this->actingAs($this->admin)
            ->getJson("/api/v1/reports/exports/{$id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'pending');

        ReportExport::query()->whereKey($id)->update([
            'status' => 'completed',
            'path' => 'missing.xlsx',
        ]);

        $this->actingAs($this->admin)
            ->get("/api/v1/reports/exports/{$id}/download")
            ->assertNotFound();
    }

    public function test_sync_export_rejects_reports_over_the_limit(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Инженерия');
        $tutor = $this->userWithRole('teacher');

        $this->reportWeek($this->reportDiary($this->reportStudent($faculty, $department, $group, 'Первый'), $tutor), 1, 'draft');
        $this->reportWeek($this->reportDiary($this->reportStudent($faculty, $department, $group, 'Второй'), $tutor), 1, 'draft');

        config(['reports.sync_export_limit' => 1]);

        $this->actingAs($this->admin)
            ->get('/api/v1/reports/performance/export?min_overdue=0')
            ->assertStatus(422)
            ->assertJsonPath('code', 'export_too_large')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.limit', 1);

        $this->actingAs($this->admin)
            ->get('/api/v1/reports/grade-sheet/export')
            ->assertStatus(422)
            ->assertJsonPath('code', 'export_too_large');
    }

    public function test_failed_export_returns_a_stable_code_without_internal_details(): void
    {
        $export = ReportExport::query()->create([
            'user_id' => $this->admin->id,
            'role' => 'admin',
            'report' => 'unknown-report',
            'filters' => [],
            'status' => 'pending',
        ]);

        try {
            GenerateReportExport::dispatchSync($export->id);
            $this->fail('The export job must rethrow the failure for the queue.');
        } catch (\Throwable) {
            // Expected: the job rethrows after storing the stable code.
        }

        $this->assertSame(ReportExportStatus::Failed, $export->refresh()->status);
        $this->assertSame('export_failed', $export->error);

        $this->actingAs($this->admin)
            ->getJson("/api/v1/reports/exports/{$export->id}")
            ->assertOk()
            ->assertJsonPath('data.error', 'export_failed');
    }

    public function test_failed_hook_marks_the_export_failed(): void
    {
        $export = ReportExport::query()->create([
            'user_id' => $this->admin->id,
            'role' => 'admin',
            'report' => 'performance',
            'filters' => [],
            'status' => 'processing',
        ]);

        (new GenerateReportExport($export->id))->failed(new \RuntimeException('worker died'));

        $this->assertSame(ReportExportStatus::Failed, $export->refresh()->status);
        $this->assertSame('export_failed', $export->error);
    }

    public function test_export_is_not_generated_after_the_role_is_revoked(): void
    {
        $export = ReportExport::query()->create([
            'user_id' => $this->admin->id,
            'role' => 'admin',
            'report' => 'performance',
            'filters' => [],
            'status' => 'pending',
        ]);

        $this->admin->syncRoles(['teacher']);

        GenerateReportExport::dispatchSync($export->id);

        $this->assertSame(ReportExportStatus::Failed, $export->refresh()->status);
        $this->assertSame('access_revoked', $export->error);
        $this->assertNull($export->path);
    }

    public function test_download_requires_the_current_export_permission(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('report-exports/test.xlsx', 'xlsx');

        $export = ReportExport::query()->create([
            'user_id' => $this->admin->id,
            'role' => 'admin',
            'report' => 'performance',
            'filters' => [],
            'status' => 'completed',
            'path' => 'report-exports/test.xlsx',
        ]);

        $this->admin->syncRoles(['teacher']);

        $this->actingAs($this->admin)
            ->getJson("/api/v1/reports/exports/{$export->id}")
            ->assertOk()
            ->assertJsonPath('data.download_url', null);

        $this->actingAs($this->admin)
            ->get("/api/v1/reports/exports/{$export->id}/download")
            ->assertForbidden();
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
