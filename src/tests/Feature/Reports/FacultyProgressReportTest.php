<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Models\User;
use App\Models\UserScope;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesReportData;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class FacultyProgressReportTest extends TestCase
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

    public function test_faculty_progress_aggregates_weeks_and_grades(): void
    {
        [$facultyA, $departmentA, , $groupA] = $this->academicUnit('Факультет А');
        [$facultyB, $departmentB, , $groupB] = $this->academicUnit('Факультет Б');
        $tutor = $this->userWithRole('teacher');

        $diaryA = $this->reportDiary($this->reportStudent($facultyA, $departmentA, $groupA, 'Студент А'), $tutor);
        $this->reportWeek($diaryA, 1, 'submitted', withReport: true);
        $this->reportWeek($diaryA, 2, 'checked', withReport: true);
        $this->reportReviewer($diaryA, $tutor, 80);
        $diaryA->update(['final_grade' => 80]);

        $diaryB = $this->reportDiary($this->reportStudent($facultyB, $departmentB, $groupB, 'Студент Б'), $tutor);
        $this->reportWeek($diaryB, 1, 'draft');
        $this->reportWeek($diaryB, 2, 'draft');

        $this->actingAs($this->admin)
            ->getJson('/api/v1/reports/faculty-progress')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.faculty.name', 'Факультет А')
            ->assertJsonPath('data.0.students', 1)
            ->assertJsonPath('data.0.diaries', 1)
            ->assertJsonPath('data.0.weeks', 2)
            ->assertJsonPath('data.0.submitted', 1)
            ->assertJsonPath('data.0.checked', 1)
            ->assertJsonPath('data.0.overdue', 0)
            ->assertJsonPath('data.0.progress', 100)
            ->assertJsonPath('data.0.published', 1)
            ->assertJsonPath('data.0.average', 80)
            ->assertJsonPath('data.0.success', 1)
            ->assertJsonPath('data.1.faculty.name', 'Факультет Б')
            ->assertJsonPath('data.1.overdue', 2)
            ->assertJsonPath('data.1.without_report', 2)
            ->assertJsonPath('data.1.progress', 0);
    }

    public function test_unpublished_grades_are_not_counted_as_success(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Инженерия');
        $tutor = $this->userWithRole('teacher');
        $diary = $this->reportDiary($this->reportStudent($faculty, $department, $group), $tutor);
        $this->reportWeek($diary, 1, 'checked');
        $this->reportReviewer($diary, $tutor, 90);

        $this->actingAs($this->admin)
            ->getJson('/api/v1/reports/faculty-progress')
            ->assertOk()
            ->assertJsonPath('data.0.published', 0)
            ->assertJsonPath('data.0.average', null)
            ->assertJsonPath('data.0.success', 0);
    }

    public function test_faculty_progress_honours_faculty_filter_and_scope(): void
    {
        [$facultyA, $departmentA, , $groupA] = $this->academicUnit('Факультет А');
        [$facultyB, $departmentB, , $groupB] = $this->academicUnit('Факультет Б');
        $tutor = $this->userWithRole('teacher');

        $diaryA = $this->reportDiary($this->reportStudent($facultyA, $departmentA, $groupA), $tutor);
        $this->reportWeek($diaryA, 1, 'draft');
        $diaryB = $this->reportDiary($this->reportStudent($facultyB, $departmentB, $groupB), $tutor);
        $this->reportWeek($diaryB, 1, 'draft');

        $this->actingAs($this->admin)
            ->getJson('/api/v1/reports/faculty-progress?faculty_id='.$facultyA->id)
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.faculty.name', 'Факультет А');

        $dean = $this->userWithRole('dean');
        UserScope::query()->create([
            'user_id' => $dean->id,
            'scope_type' => 'faculty',
            'scope_id' => $facultyB->id,
        ]);

        $this->actingAs($dean)
            ->getJson('/api/v1/reports/faculty-progress')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.faculty.name', 'Факультет Б');
    }

    public function test_faculty_progress_export_is_a_spreadsheet(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Инженерия');
        $diary = $this->reportDiary($this->reportStudent($faculty, $department, $group), $this->userWithRole('teacher'));
        $this->reportWeek($diary, 1, 'draft');

        $response = $this->actingAs($this->admin)
            ->get('/api/v1/reports/faculty-progress/export')
            ->assertOk();

        $this->assertStringContainsString(
            'spreadsheetml',
            (string) $response->headers->get('content-type'),
        );
    }
}
