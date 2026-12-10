<?php

declare(strict_types=1);

namespace Tests\Feature\Performance;

use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesReportData;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class ReportLoadBudgetTest extends TestCase
{
    use CreatesReportData;
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_report_pages_keep_query_count_bounded_on_a_large_cast(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Инженерия');
        $tutor = $this->userWithRole('teacher');
        $admin = $this->userWithRole('admin');

        for ($i = 1; $i <= 100; $i++) {
            $student = $this->reportStudent($faculty, $department, $group, 'Студент'.$i);
            $diary = $this->reportDiary($student, $tutor);
            $this->reportWeek($diary, 1, 'draft');
            $this->reportWeek($diary, 2, 'submitted', withReport: true);
            $this->reportReviewer($diary, $tutor, 80);
        }

        $this->actingAs($admin);

        foreach (['performance', 'grade-sheet', 'faculty-progress'] as $report) {
            DB::flushQueryLog();
            DB::enableQueryLog();

            $this->getJson("/api/v1/reports/{$report}?per_page=20")
                ->assertOk()
                ->assertJsonPath('meta.per_page', 20);

            $this->assertLessThan(
                60,
                count(DB::getQueryLog()),
                "Report {$report} is issuing too many queries for a page.",
            );
        }
    }
}
