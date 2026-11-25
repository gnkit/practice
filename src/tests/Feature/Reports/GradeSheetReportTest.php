<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesReportData;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class GradeSheetReportTest extends TestCase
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

    public function test_grade_sheet_lists_every_reviewer_and_average(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Инженерия');
        $student = $this->reportStudent($faculty, $department, $group, 'Петров');
        $tutor = $this->userWithRole('teacher');
        $subject = $this->userWithRole('subject_teacher');
        $diary = $this->reportDiary($student, $tutor);

        $this->reportWeek($diary, 1, 'checked');
        $this->reportWeek($diary, 2, 'checked');
        $this->reportReviewer($diary, $tutor, 80);
        $this->reportReviewer($diary, $subject, 90);

        $this->actingAs($this->admin)
            ->getJson('/api/v1/reports/grade-sheet')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.student.full_name', 'Петров Иван')
            ->assertJsonPath('data.0.reviewers.0.role_label', 'Руководитель')
            ->assertJsonPath('data.0.reviewers.0.grade', 80)
            ->assertJsonPath('data.0.reviewers.1.role_label', 'Предметник')
            ->assertJsonPath('data.0.reviewers.1.grade', 90)
            ->assertJsonPath('data.0.average', 85)
            ->assertJsonPath('data.0.status', 'checked')
            ->assertJsonPath('data.0.published', false);
    }

    public function test_grade_sheet_filters_by_status_and_marks_published(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Инженерия');
        $tutor = $this->userWithRole('teacher');

        $checked = $this->reportDiary($this->reportStudent($faculty, $department, $group, 'Проверенный'), $tutor);
        $this->reportWeek($checked, 1, 'checked');
        $this->reportWeek($checked, 2, 'checked');
        $this->reportReviewer($checked, $tutor, 75);
        $checked->update(['final_grade' => 75]);

        $draft = $this->reportDiary($this->reportStudent($faculty, $department, $group, 'Черновой'), $tutor);
        $this->reportWeek($draft, 1, 'draft');

        $this->actingAs($this->admin)
            ->getJson('/api/v1/reports/grade-sheet?status=graded')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.final_grade', 75)
            ->assertJsonPath('data.0.published', true);

        $this->actingAs($this->admin)
            ->getJson('/api/v1/reports/grade-sheet?status=draft')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.student.full_name', 'Черновой Иван');
    }

    public function test_grade_sheet_honours_dean_scope(): void
    {
        [$facultyA, $departmentA, , $groupA] = $this->academicUnit('Факультет А');
        [$facultyB, $departmentB, , $groupB] = $this->academicUnit('Факультет Б');
        $tutor = $this->userWithRole('teacher');

        $diaryA = $this->reportDiary($this->reportStudent($facultyA, $departmentA, $groupA, 'Студент А'), $tutor);
        $this->reportWeek($diaryA, 1, 'checked');
        $this->reportReviewer($diaryA, $tutor, 80);

        $diaryB = $this->reportDiary($this->reportStudent($facultyB, $departmentB, $groupB, 'Студент Б'), $tutor);
        $this->reportWeek($diaryB, 1, 'checked');
        $this->reportReviewer($diaryB, $tutor, 90);

        $dean = $this->userWithRole('dean');
        $dean->scopes()->create([
            'scope_type' => 'faculty',
            'scope_id' => $facultyA->id,
        ]);

        $this->actingAs($dean)
            ->getJson('/api/v1/reports/grade-sheet')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.student.full_name', 'Студент А Иван');
    }

    public function test_grade_sheet_export_is_a_spreadsheet(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Инженерия');
        $tutor = $this->userWithRole('teacher');
        $diary = $this->reportDiary($this->reportStudent($faculty, $department, $group), $tutor);
        $this->reportWeek($diary, 1, 'checked');
        $this->reportReviewer($diary, $tutor, 88);

        $response = $this->actingAs($this->admin)
            ->get('/api/v1/reports/grade-sheet/export')
            ->assertOk();

        $this->assertStringContainsString(
            'spreadsheetml',
            (string) $response->headers->get('content-type'),
        );
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $this->admin->id,
            'action' => 'report.exported',
        ]);
    }
}
