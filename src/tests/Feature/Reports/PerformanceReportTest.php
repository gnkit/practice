<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Models\Order;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesReportData;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class PerformanceReportTest extends TestCase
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

    public function test_performance_rows_count_past_overdue_and_missing_reports(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Инженерия');
        $student = $this->reportStudent($faculty, $department, $group, 'Иванов');
        $tutor = $this->userWithRole('teacher');
        $order = Order::factory()->create(['number' => 'ORD-7']);
        $diary = $this->reportDiary($student, $tutor, order: $order);

        $this->reportWeek($diary, 1, 'draft');
        $this->reportWeek($diary, 2, 'submitted', withReport: true);
        $this->reportReviewer($diary, $tutor, 90);

        $response = $this->actingAs($this->admin)
            ->getJson('/api/v1/reports/performance?min_overdue=0')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.student.full_name', 'Иванов Иван')
            ->assertJsonPath('data.0.group.name', 'Группа Инженерия')
            ->assertJsonPath('data.0.faculty.name', 'Инженерия')
            ->assertJsonPath('data.0.department.name', 'Кафедра Инженерия')
            ->assertJsonPath('data.0.order.number', 'ORD-7')
            ->assertJsonPath('data.0.total_weeks', 2)
            ->assertJsonPath('data.0.past_weeks', 2)
            ->assertJsonPath('data.0.overdue_weeks', 1)
            ->assertJsonPath('data.0.without_report', 1)
            ->assertJsonPath('data.0.status', 'in_progress')
            ->assertJsonPath('data.0.reviewers.0.grade', 90)
            ->assertJsonPath('data.0.average', 90);

        $this->assertNotNull($response->json('data.0.id'));
    }

    public function test_min_overdue_defaults_to_one_and_can_show_everyone(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Инженерия');
        $tutor = $this->userWithRole('teacher');

        $ok = $this->reportDiary($this->reportStudent($faculty, $department, $group, 'Бездолгов'), $tutor);
        $this->reportWeek($ok, 1, 'submitted', withReport: true);
        $this->reportWeek($ok, 2, 'checked', withReport: true);

        $laggard = $this->reportDiary($this->reportStudent($faculty, $department, $group, 'Должников'), $tutor);
        $this->reportWeek($laggard, 1, 'draft');
        $this->reportWeek($laggard, 2, 'draft');

        $this->actingAs($this->admin)
            ->getJson('/api/v1/reports/performance')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.student.full_name', 'Должников Иван');

        $this->actingAs($this->admin)
            ->getJson('/api/v1/reports/performance?min_overdue=0')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);
    }

    public function test_an_open_submission_window_prevents_overdue(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Инженерия');
        $diary = $this->reportDiary(
            $this->reportStudent($faculty, $department, $group),
            $this->userWithRole('teacher'),
        );

        $this->reportWeek($diary, 1, 'draft', openUntil: now()->addDays(5)->toDateString());
        $this->reportWeek($diary, 2, 'draft', openUntil: now()->addDays(5)->toDateString());

        $this->actingAs($this->admin)
            ->getJson('/api/v1/reports/performance?min_overdue=0')
            ->assertOk()
            ->assertJsonPath('data.0.past_weeks', 0)
            ->assertJsonPath('data.0.overdue_weeks', 0)
            ->assertJsonPath('data.0.without_report', 0);
    }

    public function test_performance_filters_by_order_group_institution_and_tutor(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Инженерия');
        $tutor = $this->userWithRole('teacher');
        $order = Order::factory()->create();

        $wanted = $this->reportDiary(
            $this->reportStudent($faculty, $department, $group, 'Нужный'),
            $tutor,
            order: $order,
        );
        $this->reportWeek($wanted, 1, 'draft');

        $other = $this->reportDiary(
            $this->reportStudent($faculty, $department, $group, 'Другой'),
            $this->userWithRole('teacher'),
        );
        $this->reportWeek($other, 1, 'draft');

        $institutionId = $wanted->assignment->institution_id;

        $this->actingAs($this->admin)
            ->getJson('/api/v1/reports/performance?min_overdue=0&order_id='.$order->id)
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.student.full_name', 'Нужный Иван');

        $this->actingAs($this->admin)
            ->getJson('/api/v1/reports/performance?min_overdue=0&group_id='.$group->id.'&institution_id='.$institutionId.'&tutor_id='.$tutor->id)
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
    }

    public function test_dean_and_department_head_see_only_their_scope(): void
    {
        [$facultyA, $departmentA, , $groupA] = $this->academicUnit('Факультет А');
        [$facultyB, $departmentB, , $groupB] = $this->academicUnit('Факультет Б');
        $tutor = $this->userWithRole('teacher');

        $diaryA = $this->reportDiary($this->reportStudent($facultyA, $departmentA, $groupA, 'Студент А'), $tutor);
        $this->reportWeek($diaryA, 1, 'draft');

        $diaryB = $this->reportDiary($this->reportStudent($facultyB, $departmentB, $groupB, 'Студент Б'), $tutor);
        $this->reportWeek($diaryB, 1, 'draft');

        $dean = $this->userWithRole('dean', ['faculty_id' => $facultyA->id]);

        $this->actingAs($dean)
            ->getJson('/api/v1/reports/performance?min_overdue=0')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.student.full_name', 'Студент А Иван');

        $head = $this->userWithRole('department_head', ['department_id' => $departmentB->id]);

        $this->actingAs($head)
            ->getJson('/api/v1/reports/performance?min_overdue=0')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.student.full_name', 'Студент Б Иван');
    }

    public function test_admin_with_scope_still_sees_everything(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Инженерия');
        $diary = $this->reportDiary($this->reportStudent($faculty, $department, $group), $this->userWithRole('teacher'));
        $this->reportWeek($diary, 1, 'draft');

        $this->admin->forceFill(['faculty_id' => $faculty->id])->save();

        $this->actingAs($this->admin)
            ->getJson('/api/v1/reports/performance?min_overdue=0')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
    }

    public function test_group_chain_wins_over_explicit_faculty(): void
    {
        [$facultyA, $departmentA, , $groupA] = $this->academicUnit('Факультет А');
        [$facultyB, $departmentB, , $groupB] = $this->academicUnit('Факультет Б');
        $tutor = $this->userWithRole('teacher');

        $student = $this->reportStudent($facultyA, $departmentA, $groupA, 'Смешанный');
        $student->forceFill(['group_id' => $groupB->id])->save();

        $diary = $this->reportDiary($student, $tutor);
        $this->reportWeek($diary, 1, 'draft');

        $deanA = $this->userWithRole('dean', ['faculty_id' => $facultyA->id]);

        $this->actingAs($deanA)
            ->getJson('/api/v1/reports/performance?min_overdue=0')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);

        $deanB = $this->userWithRole('dean', ['faculty_id' => $facultyB->id]);

        $this->actingAs($deanB)
            ->getJson('/api/v1/reports/performance?min_overdue=0')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.faculty.name', 'Факультет Б')
            ->assertJsonPath('data.0.department.name', 'Кафедра Факультет Б');
    }

    public function test_group_chain_is_used_when_explicit_fields_are_missing(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Инженерия');
        $tutor = $this->userWithRole('teacher');

        $student = $this->userWithRole('student');
        $student->forceFill([
            'last_name' => 'Безфакультетный',
            'first_name' => 'Иван',
            'group_id' => $group->id,
        ])->save();

        $diary = $this->reportDiary($student, $tutor);
        $this->reportWeek($diary, 1, 'draft');

        $dean = $this->userWithRole('dean', ['faculty_id' => $faculty->id]);

        $this->actingAs($dean)
            ->getJson('/api/v1/reports/performance?min_overdue=0')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.faculty.name', 'Инженерия')
            ->assertJsonPath('data.0.department.name', 'Кафедра Инженерия');
    }

    public function test_program_filter_matches_students_without_a_group(): void
    {
        $program = $this->academicUnit('Инженерия')[2];
        $otherProgram = $this->academicUnit('Другая')[2];

        $student = $this->userWithRole('student');
        $student->forceFill([
            'last_name' => 'Безгрупповой',
            'first_name' => 'Иван',
            'program_id' => $program->id,
        ])->save();

        $diary = $this->reportDiary($student, $this->userWithRole('teacher'));
        $this->reportWeek($diary, 1, 'draft');

        $this->actingAs($this->admin)
            ->getJson("/api/v1/reports/performance?min_overdue=0&program_id={$program->id}")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.program.id', $program->id);

        $this->actingAs($this->admin)
            ->getJson("/api/v1/reports/performance?min_overdue=0&program_id={$otherProgram->id}")
            ->assertOk()
            ->assertJsonPath('meta.total', 0);
    }

    public function test_status_filter_does_not_hide_completed_diaries(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Инженерия');
        $diary = $this->reportDiary($this->reportStudent($faculty, $department, $group), $this->userWithRole('teacher'));
        $this->reportWeek($diary, 1, 'checked');
        $this->reportWeek($diary, 2, 'checked');

        $this->actingAs($this->admin)
            ->getJson('/api/v1/reports/performance?status=checked')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.status', 'checked');

        $this->actingAs($this->admin)
            ->getJson('/api/v1/reports/performance?status=checked&min_overdue=1')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);
    }

    public function test_performance_is_paginated(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Инженерия');
        $tutor = $this->userWithRole('teacher');

        foreach (['Один', 'Два', 'Три'] as $name) {
            $diary = $this->reportDiary($this->reportStudent($faculty, $department, $group, $name), $tutor);
            $this->reportWeek($diary, 1, 'draft');
        }

        $this->actingAs($this->admin)
            ->getJson('/api/v1/reports/performance?min_overdue=0&per_page=2')
            ->assertOk()
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonCount(2, 'data');

        $this->actingAs($this->admin)
            ->getJson('/api/v1/reports/performance?min_overdue=0&per_page=2&page=2')
            ->assertOk()
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonCount(1, 'data');
    }

    public function test_custom_role_with_scope_is_also_restricted(): void
    {
        [$facultyA, $departmentA, , $groupA] = $this->academicUnit('Факультет А');
        [$facultyB, $departmentB, , $groupB] = $this->academicUnit('Факультет Б');
        $tutor = $this->userWithRole('teacher');

        $diaryA = $this->reportDiary($this->reportStudent($facultyA, $departmentA, $groupA, 'Студент А'), $tutor);
        $this->reportWeek($diaryA, 1, 'draft');
        $diaryB = $this->reportDiary($this->reportStudent($facultyB, $departmentB, $groupB, 'Студент Б'), $tutor);
        $this->reportWeek($diaryB, 1, 'draft');

        $role = Role::findOrCreate('faculty_supervisor', 'web');
        $role->syncPermissions(['reports.view', 'users.view']);
        $supervisor = $this->userWithRole('faculty_supervisor', ['faculty_id' => $facultyA->id]);

        $this->actingAs($supervisor)
            ->getJson('/api/v1/reports/performance?min_overdue=0')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.student.full_name', 'Студент А Иван');
    }

    public function test_scoped_user_without_scopes_sees_nothing(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Инженерия');
        $diary = $this->reportDiary($this->reportStudent($faculty, $department, $group), $this->userWithRole('teacher'));
        $this->reportWeek($diary, 1, 'draft');

        $dean = $this->userWithRole('dean');

        $this->actingAs($dean)
            ->getJson('/api/v1/reports/performance?min_overdue=0')
            ->assertOk()
            ->assertJsonPath('meta.total', 0)
            ->assertJsonPath('data', []);
    }

    public function test_admin_sees_every_faculty(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Инженерия');
        $diary = $this->reportDiary($this->reportStudent($faculty, $department, $group), $this->userWithRole('teacher'));
        $this->reportWeek($diary, 1, 'draft');

        $this->actingAs($this->userWithRole('admin'))
            ->getJson('/api/v1/reports/performance?min_overdue=0')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
    }

    public function test_teacher_cannot_view_reports(): void
    {
        $this->actingAs($this->userWithRole('teacher'))
            ->getJson('/api/v1/reports/performance')
            ->assertForbidden();
    }

    public function test_report_export_requires_separate_permission_and_is_audited(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Инженерия');
        $diary = $this->reportDiary($this->reportStudent($faculty, $department, $group), $this->userWithRole('teacher'));
        $this->reportWeek($diary, 1, 'draft');

        $response = $this->actingAs($this->admin)
            ->get('/api/v1/reports/performance/export?min_overdue=0')
            ->assertOk();

        $this->assertStringContainsString(
            'spreadsheetml',
            (string) $response->headers->get('content-type'),
        );

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $this->admin->id,
            'action' => 'report.exported',
        ]);

        $role = Role::findOrCreate('report_viewer', 'web');
        $role->syncPermissions(['reports.view']);
        $viewer = $this->userWithRole('report_viewer');

        $this->actingAs($viewer)
            ->getJson('/api/v1/reports/performance')
            ->assertOk();

        $this->actingAs($viewer)
            ->get('/api/v1/reports/performance/export')
            ->assertForbidden();
    }

    public function test_invalid_filters_are_rejected(): void
    {
        $this->actingAs($this->admin)
            ->getJson('/api/v1/reports/performance?min_overdue=-1')
            ->assertUnprocessable();

        $this->actingAs($this->admin)
            ->getJson('/api/v1/reports/performance?order_id=999999')
            ->assertUnprocessable();
    }
}
