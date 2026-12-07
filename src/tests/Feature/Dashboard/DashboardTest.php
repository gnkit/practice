<?php

declare(strict_types=1);

namespace Tests\Feature\Dashboard;

use App\Enums\DiaryWeekStatus;
use App\Models\Diary;
use App\Models\DiaryWeek;
use App\Models\Institution;
use App\Models\Order;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\CreatesReportData;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use CreatesReportData;
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-10 12:00:00', 'Asia/Almaty'));
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function week(
        Diary $diary,
        int $number,
        DiaryWeekStatus $status,
        string $startsOn,
        string $endsOn,
        array $attributes = [],
    ): DiaryWeek {
        return DiaryWeek::factory()->create([
            'diary_id' => $diary->id,
            'number' => $number,
            'status' => $status->value,
            'starts_on' => $startsOn,
            'ends_on' => $endsOn,
            ...$attributes,
        ]);
    }

    public function test_student_card_has_own_counts_deadline_comments_and_latest_final_grade(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Факультет А');
        [$foreignFaculty, $foreignDepartment, , $foreignGroup] = $this->academicUnit('Факультет Б');
        $student = $this->reportStudent($faculty, $department, $group);
        $foreignStudent = $this->reportStudent($foreignFaculty, $foreignDepartment, $foreignGroup);
        $tutor = $this->userWithRole('teacher');

        $active = $this->reportDiary($student, $tutor, '2026-11-23', '2026-12-13');
        $this->week($active, 1, DiaryWeekStatus::Checked, '2026-11-23', '2026-11-29', [
            'submitted_at' => '2026-11-24 10:00:00',
            'checked_at' => '2026-11-25 10:00:00',
            'reviewer_comment' => 'Хорошо',
        ]);
        $this->week($active, 2, DiaryWeekStatus::Submitted, '2026-11-30', '2026-12-06', [
            'submitted_at' => '2026-12-05 10:00:00',
        ]);
        $this->week($active, 3, DiaryWeekStatus::Draft, '2026-12-07', '2026-12-13');

        $published = $this->reportDiary($student, $tutor, '2026-12-14', '2026-12-20');
        $published->update(['final_grade' => 88]);
        $this->week($published, 1, DiaryWeekStatus::Checked, '2026-12-14', '2026-12-20', [
            'submitted_at' => '2026-12-15 10:00:00',
            'checked_at' => '2026-12-16 10:00:00',
        ]);

        $older = $this->reportDiary($student, $tutor, '2026-10-01', '2026-10-07');
        $older->update(['final_grade' => 70]);
        $this->week($older, 1, DiaryWeekStatus::Checked, '2026-10-01', '2026-10-07', [
            'submitted_at' => '2026-10-02 10:00:00',
            'checked_at' => '2026-10-03 10:00:00',
        ]);

        $foreign = $this->reportDiary($foreignStudent, $tutor, '2026-11-23', '2026-11-29');
        $this->week($foreign, 1, DiaryWeekStatus::Checked, '2026-11-23', '2026-11-29');

        $response = $this->actingAs($student)
            ->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.role', 'student')
            ->assertJsonPath('data.family', 'student')
            ->assertJsonPath('data.card.weeks_total', 5)
            ->assertJsonPath('data.card.weeks_checked', 3)
            ->assertJsonPath('data.card.weeks_submitted', 1)
            ->assertJsonPath('data.card.weeks_draft', 1)
            ->assertJsonPath('data.card.progress_percent', 60)
            ->assertJsonPath('data.card.next_deadline', '2026-12-14')
            ->assertJsonPath('data.card.comments', 1)
            ->assertJsonPath('data.card.final_grade', 88)
            ->assertJsonPath('data.card.diaries', 3);

        $this->assertSame(
            ['role', 'family', 'card'],
            array_keys($response->json('data')),
        );
    }

    public function test_student_next_deadline_ignores_overdue_drafts(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Факультет А');
        $tutor = $this->userWithRole('teacher');

        $overdueOnly = $this->reportStudent($faculty, $department, $group, 'Просроченный');
        $overdueDiary = $this->reportDiary($overdueOnly, $tutor, '2026-11-23', '2026-11-29');
        $this->week($overdueDiary, 1, DiaryWeekStatus::Draft, '2026-11-23', '2026-11-29');

        $mixed = $this->reportStudent($faculty, $department, $group, 'Смешанный');
        $mixedDiary = $this->reportDiary($mixed, $tutor, '2026-11-23', '2026-12-13');
        $this->week($mixedDiary, 1, DiaryWeekStatus::Draft, '2026-11-23', '2026-11-29');
        $this->week($mixedDiary, 2, DiaryWeekStatus::Draft, '2026-12-07', '2026-12-13');

        $this->actingAs($overdueOnly)
            ->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.card.next_deadline', null);

        $this->actingAs($mixed)
            ->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.card.next_deadline', '2026-12-14');
    }

    public function test_teacher_card_counts_tutor_submitted_weeks_students_without_reports_and_own_grades(): void
    {
        $teacher = $this->userWithRole('teacher');
        $otherTutor = $this->userWithRole('teacher');

        [$facultyA, $departmentA, , $groupA] = $this->academicUnit('Факультет А');
        $first = $this->reportStudent($facultyA, $departmentA, $groupA, 'Первый');
        [$faculty, $department, , $group] = $this->academicUnit('Факультет Б');
        $second = $this->reportStudent($faculty, $department, $group, 'Второй');
        $third = $this->reportStudent($faculty, $department, $group, 'Третий');
        $foreign = $this->reportStudent($faculty, $department, $group, 'Чужой');

        $diaryOne = $this->reportDiary($first, $teacher, '2026-11-23', '2026-12-13');
        $this->week($diaryOne, 1, DiaryWeekStatus::Submitted, '2026-11-23', '2026-12-06', [
            'submitted_at' => '2026-12-05 10:00:00',
        ]);
        $this->week($diaryOne, 2, DiaryWeekStatus::Draft, '2026-11-23', '2026-12-01');
        $this->week($diaryOne, 3, DiaryWeekStatus::Draft, '2026-11-30', '2026-12-01', [
            'report_path' => 'diaries/'.$diaryOne->id.'/report.pdf',
        ]);

        $diaryTwo = $this->reportDiary($second, $teacher, '2026-11-23', '2026-12-13');
        $this->week($diaryTwo, 1, DiaryWeekStatus::Submitted, '2026-11-30', '2026-12-07', [
            'submitted_at' => '2026-12-06 10:00:00',
        ]);
        $this->week($diaryTwo, 2, DiaryWeekStatus::Draft, '2026-11-23', '2026-12-06');

        $diaryThree = $this->reportDiary($third, $teacher, '2026-11-23', '2026-12-13');
        $this->week($diaryThree, 1, DiaryWeekStatus::Draft, '2026-12-02', '2026-12-08');

        $foreignDiary = $this->reportDiary($foreign, $otherTutor, '2026-11-23', '2026-12-13');
        $this->week($foreignDiary, 1, DiaryWeekStatus::Submitted, '2026-11-23', '2026-12-06', [
            'submitted_at' => '2026-12-05 10:00:00',
        ]);

        $this->reportReviewer($diaryOne, $teacher, 80);
        $this->reportReviewer($diaryTwo, $teacher, 90);
        $this->reportReviewer($diaryThree, $teacher, null);
        $this->reportReviewer($foreignDiary, $teacher, 100);

        $this->actingAs($teacher)
            ->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.role', 'teacher')
            ->assertJsonPath('data.family', 'staff')
            ->assertJsonPath('data.card.weeks_to_check', 2)
            ->assertJsonPath('data.card.students_without_reports', 2)
            ->assertJsonPath('data.card.average_grade', 90)
            ->assertJsonPath('data.card.diaries', 3);
    }

    public function test_staff_head_and_dean_see_only_their_scope_and_student_sla_counts(): void
    {
        [$facultyA, $departmentA, , $groupA] = $this->academicUnit('Факультет А');
        [$facultyB, $departmentB, , $groupB] = $this->academicUnit('Факультет Б');
        $tutor = $this->userWithRole('teacher');

        $studentA1 = $this->reportStudent($facultyA, $departmentA, $groupA, 'Студент А1');
        $studentA2 = $this->reportStudent($facultyA, $departmentA, $groupA, 'Студент А2');
        $studentB = $this->reportStudent($facultyB, $departmentB, $groupB, 'Студент Б');

        $diaryA1 = $this->reportDiary($studentA1, $tutor, '2026-11-23', '2026-12-06');
        $this->week($diaryA1, 1, DiaryWeekStatus::Checked, '2026-11-23', '2026-11-29', [
            'submitted_at' => '2026-11-24 10:00:00',
            'checked_at' => '2026-11-25 10:00:00',
        ]);
        $this->week($diaryA1, 2, DiaryWeekStatus::Draft, '2026-11-30', '2026-12-06');

        $diaryA2 = $this->reportDiary($studentA2, $tutor, '2026-11-30', '2026-12-06');
        $this->week($diaryA2, 1, DiaryWeekStatus::Submitted, '2026-11-30', '2026-12-06', [
            'submitted_at' => '2026-12-06 10:00:00',
        ]);

        $diaryB = $this->reportDiary($studentB, $tutor, '2026-11-23', '2026-12-06');
        $this->week($diaryB, 1, DiaryWeekStatus::Draft, '2026-11-23', '2026-12-06');

        $dean = $this->userWithRole('dean', ['faculty_id' => $facultyA->id]);
        $head = $this->userWithRole('department_head', ['department_id' => $departmentA->id]);
        $staff = $this->userWithRole('department_staff', ['department_id' => $departmentA->id]);

        $this->actingAs($dean)
            ->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.role', 'dean')
            ->assertJsonPath('data.family', 'staff')
            ->assertJsonPath('data.card.students', 2)
            ->assertJsonPath('data.card.orders', 3)
            ->assertJsonPath('data.card.diaries', 2)
            ->assertJsonPath('data.card.overdue_weeks', 1)
            ->assertJsonPath('data.card.weeks_checked', 1)
            ->assertJsonPath('data.card.weeks_total', 3)
            ->assertJsonPath('data.card.progress_percent', 33);

        $this->actingAs($head)
            ->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.card.students', 2)
            ->assertJsonPath('data.card.orders', 3)
            ->assertJsonPath('data.card.diaries', 2)
            ->assertJsonPath('data.card.overdue_weeks', 1)
            ->assertJsonPath('data.card.weeks_checked', 1)
            ->assertJsonPath('data.card.weeks_total', 3)
            ->assertJsonPath('data.card.progress_percent', 33);

        // department_staff holds orders.manage, which reads all orders so a
        // manager can pick one (ADR-044); its diary scope stays the department.
        $this->actingAs($staff)
            ->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.card.students', 2)
            ->assertJsonPath('data.card.orders', 3)
            ->assertJsonPath('data.card.diaries', 2)
            ->assertJsonPath('data.card.overdue_weeks', 1)
            ->assertJsonPath('data.card.weeks_checked', 1)
            ->assertJsonPath('data.card.weeks_total', 3)
            ->assertJsonPath('data.card.progress_percent', 33);
    }

    public function test_empty_placement_returns_zeros_instead_of_global_counts(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Факультет А');
        $tutor = $this->userWithRole('teacher');
        $student = $this->reportStudent($faculty, $department, $group);
        $diary = $this->reportDiary($student, $tutor, '2026-11-23', '2026-12-06');
        $this->week($diary, 1, DiaryWeekStatus::Draft, '2026-11-23', '2026-12-06');

        $emptyCard = [
            'students' => 0,
            'orders' => 0,
            'diaries' => 0,
            'overdue_weeks' => 0,
            'weeks_checked' => 0,
            'weeks_total' => 0,
            'progress_percent' => 0,
        ];

        foreach ([
            $this->userWithRole('dean'),
            $this->userWithRole('department_head'),
            $this->userWithRole('department_staff'),
        ] as $user) {
            $this->actingAs($user)
                ->getJson('/api/v1/dashboard')
                ->assertOk()
                ->assertJsonPath('data.card', $emptyCard);
        }
    }

    public function test_relationship_cards_return_zeros_without_the_diaries_view_permission(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Факультет А');
        $tutor = $this->userWithRole('teacher');
        $student = $this->reportStudent($faculty, $department, $group);
        $external = $this->userWithRole('external_reviewer');

        $diary = $this->reportDiary($student, $tutor, '2026-11-23', '2026-12-06');
        $this->week($diary, 1, DiaryWeekStatus::Checked, '2026-11-23', '2026-11-29', [
            'submitted_at' => '2026-11-24 10:00:00',
            'checked_at' => '2026-11-25 10:00:00',
            'reviewer_comment' => 'Хорошо',
        ]);
        $this->reportReviewer($diary, $external, null);

        $this->revokeRolePermission($tutor, 'diaries.view');
        $this->revokeRolePermission($student, 'diaries.view');
        $this->revokeRolePermission($external, 'diaries.view');
        Cache::flush();

        $this->actingAs($student)
            ->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.role', 'student')
            ->assertJsonPath('data.card', [
                'weeks_total' => 0,
                'weeks_checked' => 0,
                'weeks_submitted' => 0,
                'weeks_draft' => 0,
                'progress_percent' => 0,
                'next_deadline' => null,
                'comments' => 0,
                'final_grade' => null,
                'diaries' => 0,
            ]);

        $this->actingAs($tutor)
            ->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.role', 'teacher')
            ->assertJsonPath('data.card', [
                'weeks_to_check' => 0,
                'students_without_reports' => 0,
                'average_grade' => null,
                'diaries' => 0,
            ]);

        $this->actingAs($external)
            ->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.role', 'external_reviewer')
            ->assertJsonPath('data.card', [
                'students' => 0,
                'diaries' => 0,
                'weeks_without_confirmation' => 0,
                'weeks_without_grade' => 0,
                'diaries_without_grade' => 0,
            ]);

        $this->actingAs($student)
            ->getJson('/api/v1/diaries')
            ->assertForbidden();
    }

    public function test_external_card_is_limited_to_assigned_diaries_and_counts_missing_confirmation_and_grade(): void
    {
        $external = $this->userWithRole('external_reviewer');
        $tutor = $this->userWithRole('teacher');

        $first = $this->userWithRole('student');
        $second = $this->userWithRole('student');
        $third = $this->userWithRole('student');
        $foreign = $this->userWithRole('student');

        $diaryOne = $this->reportDiary($first, $tutor, '2026-11-23', '2026-12-06');
        $this->week($diaryOne, 1, DiaryWeekStatus::Checked, '2026-11-23', '2026-11-29', [
            'submitted_at' => '2026-11-24 10:00:00',
            'checked_at' => '2026-11-25 10:00:00',
        ]);
        $weekTwo = $this->week($diaryOne, 2, DiaryWeekStatus::Checked, '2026-11-30', '2026-12-06', [
            'submitted_at' => '2026-12-01 10:00:00',
            'checked_at' => '2026-12-02 10:00:00',
        ]);
        $weekTwo->schoolConfirmations()->create([
            'user_id' => $external->id,
            'comment' => null,
        ]);
        $this->reportReviewer($diaryOne, $external, null);

        $diaryTwo = $this->reportDiary($first, $tutor, '2026-11-23', '2026-11-29');
        $this->week($diaryTwo, 1, DiaryWeekStatus::Checked, '2026-11-23', '2026-11-29', [
            'submitted_at' => '2026-11-24 10:00:00',
            'checked_at' => '2026-11-25 10:00:00',
        ]);
        $this->reportReviewer($diaryTwo, $external, 85);

        $diaryThree = $this->reportDiary($second, $tutor, '2026-11-30', '2026-12-06');
        $this->week($diaryThree, 1, DiaryWeekStatus::Submitted, '2026-11-30', '2026-12-06', [
            'submitted_at' => '2026-12-06 10:00:00',
        ]);
        $this->reportReviewer($diaryThree, $external, null);

        $published = $this->reportDiary($third, $tutor, '2026-11-23', '2026-11-29');
        $published->update(['final_grade' => 80]);
        $this->week($published, 1, DiaryWeekStatus::Checked, '2026-11-23', '2026-11-29', [
            'submitted_at' => '2026-11-24 10:00:00',
            'checked_at' => '2026-11-25 10:00:00',
        ]);
        $this->reportReviewer($published, $external, 80);

        $foreignDiary = $this->reportDiary($foreign, $tutor, '2026-11-30', '2026-12-06');
        $this->week($foreignDiary, 1, DiaryWeekStatus::Submitted, '2026-11-30', '2026-12-06', [
            'submitted_at' => '2026-12-06 10:00:00',
        ]);

        // The first week intentionally has no confirmation; the second has one.
        $this->assertNotNull($weekTwo->id);

        $this->actingAs($external)
            ->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.role', 'external_reviewer')
            ->assertJsonPath('data.family', 'external')
            ->assertJsonPath('data.card.students', 3)
            ->assertJsonPath('data.card.diaries', 4)
            ->assertJsonPath('data.card.weeks_without_confirmation', 3)
            ->assertJsonPath('data.card.weeks_without_grade', 2)
            ->assertJsonPath('data.card.diaries_without_grade', 1);
    }

    public function test_external_card_excludes_tutor_diaries_and_ineligible_school_confirmations(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Факультет А');
        $otherTutor = $this->userWithRole('teacher');
        $multi = $this->userWithRole('teacher');
        $multi->syncRoles(['teacher', 'external_reviewer']);
        $multi->refresh();

        $ownStudent = $this->reportStudent($faculty, $department, $group, 'Свой');
        $externalStudent = $this->reportStudent($faculty, $department, $group, 'Внешний');

        $tutorDiary = $this->reportDiary($ownStudent, $multi, '2026-11-23', '2026-12-06');
        $this->week($tutorDiary, 1, DiaryWeekStatus::Checked, '2026-11-23', '2026-11-29', [
            'submitted_at' => '2026-11-24 10:00:00',
            'checked_at' => '2026-11-25 10:00:00',
        ]);
        $this->reportReviewer($tutorDiary, $multi, null);

        $home = Institution::factory()->create();
        $externalDiary = $this->reportDiary(
            $externalStudent,
            $otherTutor,
            '2026-11-23',
            '2026-12-06',
            institution: $home,
        );
        $this->week($externalDiary, 1, DiaryWeekStatus::Checked, '2026-11-23', '2026-11-29', [
            'submitted_at' => '2026-11-24 10:00:00',
            'checked_at' => '2026-11-25 10:00:00',
        ]);
        $this->reportReviewer($externalDiary, $multi, null);

        $this->actingAs($multi)
            ->putJson('/api/v1/auth/active-role', ['role' => 'external_reviewer'])
            ->assertOk();

        $this->actingAs($multi)
            ->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.role', 'external_reviewer')
            ->assertJsonPath('data.card.students', 1)
            ->assertJsonPath('data.card.diaries', 1)
            // Only the external diary is counted, not the tutored one.
            ->assertJsonPath('data.card.weeks_without_confirmation', 1)
            ->assertJsonPath('data.card.weeks_without_grade', 1);

        // A reviewer from another institution can grade the diary but cannot
        // confirm the school week; the confirmation warning is not actionable.
        $foreign = Institution::factory()->create();
        $multi->forceFill(['institution_id' => $foreign->id])->save();
        Cache::flush();

        $this->actingAs($multi->refresh())
            ->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.card.students', 1)
            ->assertJsonPath('data.card.diaries', 1)
            ->assertJsonPath('data.card.weeks_without_confirmation', 0)
            ->assertJsonPath('data.card.weeks_without_grade', 1);
    }

    public function test_admin_card_has_global_counts_and_overdue_weeks(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Факультет А');
        $admin = $this->userWithRole('admin');
        $tutor = $this->userWithRole('teacher');
        $first = $this->reportStudent($faculty, $department, $group, 'Первый');
        $second = $this->reportStudent($faculty, $department, $group, 'Второй');

        $firstDiary = $this->reportDiary($first, $tutor, '2026-11-23', '2026-12-20');
        $this->week($firstDiary, 1, DiaryWeekStatus::Draft, '2026-11-23', '2026-12-06');
        $this->week($firstDiary, 2, DiaryWeekStatus::Draft, '2026-12-14', '2026-12-20');

        $secondDiary = $this->reportDiary($second, $tutor, '2026-11-23', '2026-12-06');
        $this->week($secondDiary, 1, DiaryWeekStatus::Draft, '2026-11-23', '2026-12-06');

        $published = $this->reportDiary($second, $tutor, '2026-11-23', '2026-11-29');
        $published->update(['final_grade' => 80]);
        $this->week($published, 1, DiaryWeekStatus::Draft, '2026-11-23', '2026-11-29');

        $this->actingAs($admin)
            ->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.role', 'admin')
            ->assertJsonPath('data.family', 'admin')
            ->assertJsonPath('data.card.users', User::query()->count())
            ->assertJsonPath('data.card.orders', Order::query()->count())
            ->assertJsonPath('data.card.diaries', Diary::query()->count())
            ->assertJsonPath('data.card.overdue_weeks', 2);

        // The dashboard and /sla/summary share the same bounded candidate
        // weeks and must not drift.
        $this->assertSame(
            2,
            $this->actingAs($admin)
                ->getJson('/api/v1/sla/summary')
                ->assertOk()
                ->json('data.student.overdue'),
        );
    }

    public function test_switching_the_active_role_changes_the_card_and_scope(): void
    {
        [$facultyA, $departmentA, , $groupA] = $this->academicUnit('Факультет А');
        [$facultyB, $departmentB, , $groupB] = $this->academicUnit('Факультет Б');
        $otherTutor = $this->userWithRole('teacher');

        $multi = $this->userWithRole('teacher', ['department_id' => $departmentA->id]);
        $multi->syncRoles(['teacher', 'department_head']);
        $multi->refresh();

        $studentA1 = $this->reportStudent($facultyA, $departmentA, $groupA, 'Студент А1');
        $studentA2 = $this->reportStudent($facultyA, $departmentA, $groupA, 'Студент А2');
        $studentB = $this->reportStudent($facultyB, $departmentB, $groupB, 'Студент Б');

        $ownDiary = $this->reportDiary($studentA1, $multi, '2026-11-23', '2026-12-06');
        $this->week($ownDiary, 1, DiaryWeekStatus::Submitted, '2026-11-23', '2026-12-06', [
            'submitted_at' => '2026-12-05 10:00:00',
        ]);

        $departmentDiary = $this->reportDiary($studentA2, $otherTutor, '2026-11-23', '2026-12-06');
        $this->week($departmentDiary, 1, DiaryWeekStatus::Draft, '2026-11-23', '2026-12-06');

        $foreignDiary = $this->reportDiary($studentB, $otherTutor, '2026-11-23', '2026-12-06');
        $this->week($foreignDiary, 1, DiaryWeekStatus::Draft, '2026-11-23', '2026-12-06');

        $this->actingAs($multi)
            ->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.role', 'department_head')
            ->assertJsonPath('data.card.students', 2)
            ->assertJsonPath('data.card.diaries', 2);

        $this->actingAs($multi)
            ->putJson('/api/v1/auth/active-role', ['role' => 'teacher'])
            ->assertOk();

        $this->actingAs($multi)
            ->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.role', 'teacher')
            ->assertJsonPath('data.card.diaries', 1)
            ->assertJsonPath('data.card.weeks_to_check', 1);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'user.active_role_changed',
            'entity_id' => $multi->id,
        ]);
    }

    public function test_published_and_returned_weeks_do_not_count_as_pending_review_or_overdue(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Факультет А');
        $tutor = $this->userWithRole('teacher');
        $head = $this->userWithRole('department_head', ['department_id' => $department->id]);
        $student = $this->reportStudent($faculty, $department, $group);
        $otherStudent = $this->reportStudent($faculty, $department, $group, 'Другой');

        $diary = $this->reportDiary($student, $tutor, '2026-11-23', '2026-12-07');
        $this->week($diary, 1, DiaryWeekStatus::Checked, '2026-11-23', '2026-11-29', [
            'submitted_at' => '2026-11-24 10:00:00',
            'checked_at' => '2026-11-25 10:00:00',
        ]);
        $this->week($diary, 2, DiaryWeekStatus::Draft, '2026-11-30', '2026-12-06', [
            'reviewer_comment' => 'Исправьте отчёт',
            'report_path' => 'diaries/'.$diary->id.'/report.pdf',
            'submitted_at' => '2026-12-01 10:00:00',
            'submission_open_until' => '2026-12-17',
        ]);
        $this->week($diary, 3, DiaryWeekStatus::Submitted, '2026-12-07', '2026-12-07', [
            'submitted_at' => '2026-12-08 10:00:00',
        ]);

        $published = $this->reportDiary($student, $tutor, '2026-11-23', '2026-11-29');
        $published->update(['final_grade' => 80]);
        $this->week($published, 1, DiaryWeekStatus::Checked, '2026-11-23', '2026-11-29', [
            'submitted_at' => '2026-11-24 10:00:00',
            'checked_at' => '2026-11-25 10:00:00',
        ]);

        $overdue = $this->reportDiary($otherStudent, $tutor, '2026-11-23', '2026-12-06');
        $this->week($overdue, 1, DiaryWeekStatus::Draft, '2026-11-23', '2026-12-06');

        $this->actingAs($student)
            ->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.card.weeks_total', 4)
            ->assertJsonPath('data.card.weeks_checked', 2)
            ->assertJsonPath('data.card.weeks_submitted', 1)
            ->assertJsonPath('data.card.weeks_draft', 1)
            ->assertJsonPath('data.card.next_deadline', '2026-12-17')
            ->assertJsonPath('data.card.comments', 1)
            ->assertJsonPath('data.card.final_grade', 80);

        $this->actingAs($tutor)
            ->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.card.weeks_to_check', 1)
            ->assertJsonPath('data.card.students_without_reports', 1);

        $this->actingAs($head)
            ->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.card.overdue_weeks', 1)
            ->assertJsonPath('data.card.progress_percent', 40);
    }

    public function test_view_all_widens_only_its_module_in_the_staff_card(): void
    {
        [$facultyA, $departmentA, , $groupA] = $this->academicUnit('Факультет А');
        [$facultyB, $departmentB, , $groupB] = $this->academicUnit('Факультет Б');
        $tutor = $this->userWithRole('teacher');
        $dean = $this->userWithRole('dean', ['faculty_id' => $facultyA->id]);

        $studentA = $this->reportStudent($facultyA, $departmentA, $groupA, 'Студент А');
        $studentB = $this->reportStudent($facultyB, $departmentB, $groupB, 'Студент Б');
        $diaryA = $this->reportDiary($studentA, $tutor, '2026-11-23', '2026-12-06');
        $this->week($diaryA, 1, DiaryWeekStatus::Draft, '2026-11-23', '2026-12-06');
        $diaryB = $this->reportDiary($studentB, $tutor, '2026-11-23', '2026-12-06');
        $this->week($diaryB, 1, DiaryWeekStatus::Draft, '2026-11-23', '2026-12-06');

        $this->actingAs($dean)
            ->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.card.students', 1)
            ->assertJsonPath('data.card.orders', 2)
            ->assertJsonPath('data.card.diaries', 1)
            ->assertJsonPath('data.card.overdue_weeks', 1);

        $this->grantRolePermission($dean, 'diaries.view_all');
        Cache::flush();

        $this->actingAs($dean)
            ->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.card.students', 2)
            ->assertJsonPath('data.card.orders', 2)
            ->assertJsonPath('data.card.diaries', 2)
            ->assertJsonPath('data.card.overdue_weeks', 2);

        $this->grantRolePermission($dean, 'orders.view_all');
        Cache::flush();

        $this->actingAs($dean)
            ->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.card.orders', 2);
    }

    public function test_staff_card_zeroes_metrics_when_the_module_permission_is_missing(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Факультет А');
        $tutor = $this->userWithRole('teacher');
        $student = $this->reportStudent($faculty, $department, $group);
        $head = $this->userWithRole('department_head', ['department_id' => $department->id]);

        $diary = $this->reportDiary($student, $tutor, '2026-11-23', '2026-12-06');
        $this->week($diary, 1, DiaryWeekStatus::Draft, '2026-11-23', '2026-12-06');

        $this->actingAs($head)
            ->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.card.students', 1)
            ->assertJsonPath('data.card.orders', 1)
            ->assertJsonPath('data.card.diaries', 1)
            ->assertJsonPath('data.card.overdue_weeks', 1)
            ->assertJsonPath('data.card.weeks_total', 1);

        $this->revokeRolePermission($head, 'users.view');
        Cache::flush();

        $this->actingAs($head)
            ->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.card.students', 0)
            ->assertJsonPath('data.card.orders', 1)
            ->assertJsonPath('data.card.diaries', 1);

        $this->revokeRolePermission($head, ['orders.view', 'orders.manage']);
        Cache::flush();

        $this->actingAs($head)
            ->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.card.orders', 0)
            ->assertJsonPath('data.card.diaries', 1);

        $this->revokeRolePermission($head, 'diaries.view');
        Cache::flush();

        $this->actingAs($head)
            ->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.card', [
                'students' => 0,
                'orders' => 0,
                'diaries' => 0,
                'overdue_weeks' => 0,
                'weeks_checked' => 0,
                'weeks_total' => 0,
                'progress_percent' => 0,
            ]);
    }

    public function test_a_custom_staff_role_uses_the_scoped_staff_card(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Факультет А');
        $tutor = $this->userWithRole('teacher');
        $student = $this->reportStudent($faculty, $department, $group);
        $custom = $this->userWithPermissions(
            ['users.view', 'diaries.view', 'orders.view'],
            ['department_id' => $department->id],
        );

        $diary = $this->reportDiary($student, $tutor, '2026-11-23', '2026-12-06');
        $this->week($diary, 1, DiaryWeekStatus::Draft, '2026-11-23', '2026-12-06');

        $this->actingAs($custom)
            ->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.role', $custom->activeRole())
            ->assertJsonPath('data.family', 'staff')
            ->assertJsonPath('data.card.students', 1)
            ->assertJsonPath('data.card.orders', 1)
            ->assertJsonPath('data.card.diaries', 1)
            ->assertJsonPath('data.card.overdue_weeks', 1);
    }

    public function test_every_system_role_has_a_stable_single_card_shape(): void
    {
        $cases = [
            'student' => [
                'family' => 'student',
                'keys' => [
                    'weeks_total',
                    'weeks_checked',
                    'weeks_submitted',
                    'weeks_draft',
                    'progress_percent',
                    'next_deadline',
                    'comments',
                    'final_grade',
                    'diaries',
                ],
            ],
            'teacher' => [
                'family' => 'staff',
                'keys' => ['weeks_to_check', 'students_without_reports', 'average_grade', 'diaries'],
            ],
            'department_staff' => [
                'family' => 'staff',
                'keys' => [
                    'students',
                    'orders',
                    'diaries',
                    'overdue_weeks',
                    'weeks_checked',
                    'weeks_total',
                    'progress_percent',
                ],
            ],
            'department_head' => [
                'family' => 'staff',
                'keys' => [
                    'students',
                    'orders',
                    'diaries',
                    'overdue_weeks',
                    'weeks_checked',
                    'weeks_total',
                    'progress_percent',
                ],
            ],
            'dean' => [
                'family' => 'staff',
                'keys' => [
                    'students',
                    'orders',
                    'diaries',
                    'overdue_weeks',
                    'weeks_checked',
                    'weeks_total',
                    'progress_percent',
                ],
            ],
            'external_reviewer' => [
                'family' => 'external',
                'keys' => [
                    'students',
                    'diaries',
                    'weeks_without_confirmation',
                    'weeks_without_grade',
                    'diaries_without_grade',
                ],
            ],
            'admin' => [
                'family' => 'admin',
                'keys' => ['users', 'orders', 'diaries', 'overdue_weeks'],
            ],
        ];

        foreach ($cases as $role => $expected) {
            $user = $this->userWithRole($role);

            $response = $this->actingAs($user)
                ->getJson('/api/v1/dashboard')
                ->assertOk()
                ->assertJsonPath('data.role', $role)
                ->assertJsonPath('data.family', $expected['family']);

            $this->assertSame(['role', 'family', 'card'], array_keys($response->json('data')));
            $this->assertSame($expected['keys'], array_keys($response->json('data.card')));
        }
    }

    public function test_guest_gets_unauthorized(): void
    {
        $this->getJson('/api/v1/dashboard')->assertUnauthorized();
    }
}
