<?php

declare(strict_types=1);

namespace Tests\Feature\Diary;

use App\Enums\DiaryReviewerKind;
use App\Enums\DiaryWeekStatus;
use App\Models\Assignment;
use App\Models\Diary;
use App\Models\DiaryReviewer;
use App\Models\Institution;
use App\Models\User;
use App\Services\Diaries\DiaryService;
use App\Services\Grades\DiaryReviewerService;
use App\Services\Grades\FinalGradeService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesReportData;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class ReviewerGradeTest extends TestCase
{
    use CreatesReportData;
    use CreatesUsers;
    use RefreshDatabase;

    private User $admin;

    private User $tutor;

    private User $student;

    private Institution $institution;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $this->admin = $this->userWithRole('admin');
        $this->tutor = $this->userWithRole('teacher');
        $this->student = $this->userWithRole('student');
        $this->institution = Institution::factory()->create();
    }

    private function diaryFor(?string $startsOn = null, ?string $endsOn = null): Diary
    {
        $assignment = Assignment::factory()->create([
            'student_id' => $this->student->id,
            'institution_id' => $this->institution->id,
            'tutor_id' => $this->tutor->id,
        ]);

        return app(DiaryService::class)->createForAssignment(
            $assignment,
            $startsOn ?? CarbonImmutable::today()->subDays(14)->toDateString(),
            $endsOn ?? CarbonImmutable::today()->subDays(8)->toDateString(),
            $this->admin,
        );
    }

    private function finishedAndCheckedDiary(): Diary
    {
        $diary = $this->diaryFor();
        $diary->weeks()->update(['status' => DiaryWeekStatus::Checked->value]);

        return $diary->refresh();
    }

    private function tutorReviewer(Diary $diary): DiaryReviewer
    {
        return $diary->reviewers()->where('user_id', $this->tutor->id)->firstOrFail();
    }

    private function addReviewer(Diary $diary, User $user): DiaryReviewer
    {
        $id = $this->actingAs($this->admin)
            ->postJson("/api/v1/diaries/{$diary->id}/reviewers", [
                'user_id' => $user->id,
            ])
            ->assertCreated()
            ->json('data.id');

        return DiaryReviewer::query()->findOrFail($id);
    }

    public function test_staff_adds_and_removes_a_reviewer(): void
    {
        $diary = $this->diaryFor();
        $external = $this->userWithRole('external_reviewer');

        $reviewer = $this->addReviewer($diary, $external);

        $this->assertDatabaseHas('diary_reviewers', [
            'id' => $reviewer->id,
            'user_id' => $external->id,
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'reviewer.added']);

        $this->actingAs($this->admin)
            ->postJson("/api/v1/diaries/{$diary->id}/reviewers", [
                'user_id' => $external->id,
            ])
            ->assertStatus(422);

        $this->actingAs($this->admin)
            ->deleteJson("/api/v1/diary-reviewers/{$reviewer->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('diary_reviewers', ['id' => $reviewer->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'reviewer.removed']);
    }

    public function test_reviewer_kind_comes_from_the_assignment_tutor(): void
    {
        $diary = $this->diaryFor();
        $external = $this->userWithRole('external_reviewer');
        $externalReviewer = $this->addReviewer($diary, $external);

        $this->assertSame(DiaryReviewerKind::Tutor, DiaryReviewerKind::for($this->tutorReviewer($diary)));
        $this->assertSame(DiaryReviewerKind::External, DiaryReviewerKind::for($externalReviewer));
    }

    public function test_tutor_reviewer_cannot_be_removed(): void
    {
        $diary = $this->diaryFor();

        $this->actingAs($this->admin)
            ->deleteJson("/api/v1/diary-reviewers/{$this->tutorReviewer($diary)->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('diary_reviewers', [
            'diary_id' => $diary->id,
            'user_id' => $this->tutor->id,
        ]);
    }

    public function test_user_without_reviewer_role_cannot_be_added(): void
    {
        $diary = $this->diaryFor();

        $this->actingAs($this->admin)
            ->postJson("/api/v1/diaries/{$diary->id}/reviewers", [
                'user_id' => $this->student->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('user_id');
    }

    public function test_pending_and_blocked_external_reviewers_cannot_be_added(): void
    {
        $diary = $this->diaryFor();
        $pending = User::factory()->pending()->create();
        $pending->assignRole('external_reviewer');
        $blocked = User::factory()->blocked()->create();
        $blocked->assignRole('external_reviewer');

        foreach ([$pending, $blocked] as $user) {
            $this->actingAs($this->admin)
                ->postJson("/api/v1/diaries/{$diary->id}/reviewers", [
                    'user_id' => $user->id,
                ])
                ->assertStatus(422)
                ->assertJsonValidationErrors('user_id');

            $this->assertDatabaseMissing('diary_reviewers', [
                'diary_id' => $diary->id,
                'user_id' => $user->id,
            ]);
        }

        try {
            app(DiaryReviewerService::class)->add($diary, $pending, $this->admin);
            $this->fail('Expected the service to reject a pending external reviewer.');
        } catch (ValidationException) {
            // Expected: the service re-checks status and the external role.
        }
    }

    public function test_active_combined_role_with_external_reviewer_can_be_added(): void
    {
        $diary = $this->diaryFor();
        $mixed = $this->userWithRole('teacher');
        $mixed->assignRole('external_reviewer');

        $this->actingAs($this->admin)
            ->postJson("/api/v1/diaries/{$diary->id}/reviewers", [
                'user_id' => $mixed->id,
            ])
            ->assertCreated()
            ->assertJsonPath('data.user.id', $mixed->id);

        $this->assertDatabaseHas('diary_reviewers', [
            'diary_id' => $diary->id,
            'user_id' => $mixed->id,
        ]);
    }

    public function test_student_cannot_manage_reviewers(): void
    {
        $diary = $this->diaryFor();
        $external = $this->userWithRole('external_reviewer');

        $this->actingAs($this->student)
            ->postJson("/api/v1/diaries/{$diary->id}/reviewers", [
                'user_id' => $external->id,
                'role' => 'external_reviewer',
            ])
            ->assertForbidden();
    }

    public function test_reviewer_grades_own_row_only(): void
    {
        $diary = $this->finishedAndCheckedDiary();
        $external = $this->userWithRole('external_reviewer');
        $externalReviewer = $this->addReviewer($diary, $external);
        $tutorReviewer = $this->tutorReviewer($diary);

        $this->actingAs($this->tutor)
            ->patchJson("/api/v1/diary-reviewers/{$tutorReviewer->id}", ['grade' => 87])
            ->assertOk()
            ->assertJsonPath('data.grade', 87);

        $this->assertDatabaseHas('audit_logs', ['action' => 'grade.updated']);

        $this->actingAs($this->tutor)
            ->patchJson("/api/v1/diary-reviewers/{$externalReviewer->id}", ['grade' => 50])
            ->assertForbidden();

        $this->actingAs($this->tutor)
            ->patchJson("/api/v1/diary-reviewers/{$tutorReviewer->id}", ['grade' => 101])
            ->assertStatus(422)
            ->assertJsonValidationErrors('grade');

        $this->actingAs($this->tutor)
            ->patchJson("/api/v1/diary-reviewers/{$tutorReviewer->id}", ['grade' => null])
            ->assertOk()
            ->assertJsonPath('data.grade', null);
    }

    public function test_student_sees_no_reviewer_grades_and_staff_sees_all(): void
    {
        $diary = $this->finishedAndCheckedDiary();
        $tutorReviewer = $this->tutorReviewer($diary);

        $this->actingAs($this->tutor)
            ->patchJson("/api/v1/diary-reviewers/{$tutorReviewer->id}", ['grade' => 75])
            ->assertOk();

        $this->actingAs($this->student)
            ->getJson("/api/v1/diaries/{$diary->id}")
            ->assertOk()
            ->assertJsonPath('data.reviewers.0.grade', null);

        $this->actingAs($this->admin)
            ->getJson("/api/v1/diaries/{$diary->id}")
            ->assertOk()
            ->assertJsonPath('data.reviewers.0.grade', 75);
    }

    public function test_publication_requires_finished_practice_checked_weeks_and_grades(): void
    {
        $diary = $this->diaryFor(
            CarbonImmutable::today()->subDays(3)->toDateString(),
            CarbonImmutable::today()->addDays(3)->toDateString(),
        );

        $this->actingAs($this->admin)
            ->getJson("/api/v1/diaries/{$diary->id}")
            ->assertOk()
            ->assertJsonPath('data.can_publish', false)
            ->assertJsonFragment(['Практика ещё не закончилась.']);

        $diary = $this->finishedAndCheckedDiary();

        $this->actingAs($this->admin)
            ->getJson("/api/v1/diaries/{$diary->id}")
            ->assertOk()
            ->assertJsonPath('data.can_publish', false)
            ->assertJsonFragment(['Не все оценивающие выставили оценки.']);

        $this->actingAs($this->tutor)
            ->patchJson("/api/v1/diary-reviewers/{$this->tutorReviewer($diary)->id}", ['grade' => 80])
            ->assertOk();

        $this->actingAs($this->admin)
            ->getJson("/api/v1/diaries/{$diary->id}")
            ->assertOk()
            ->assertJsonPath('data.can_publish', true);
    }

    public function test_publish_with_blockers_returns_422_with_reasons(): void
    {
        $diary = $this->diaryFor(
            CarbonImmutable::today()->subDays(3)->toDateString(),
            CarbonImmutable::today()->addDays(3)->toDateString(),
        );

        $response = $this->actingAs($this->admin)
            ->postJson("/api/v1/diaries/{$diary->id}/publish")
            ->assertStatus(422);

        $this->assertContains(
            'Практика ещё не закончилась.',
            $response->json('errors.publication'),
        );

        $finished = $this->finishedAndCheckedDiary();

        $response = $this->actingAs($this->admin)
            ->postJson("/api/v1/diaries/{$finished->id}/publish")
            ->assertStatus(422);

        $this->assertContains(
            'Не все оценивающие выставили оценки.',
            $response->json('errors.publication'),
        );
    }

    public function test_publish_rechecks_a_returned_week_on_the_locked_rows(): void
    {
        $diary = $this->finishedAndCheckedDiary();
        $this->tutorReviewer($diary)->update(['grade' => 80]);

        $stale = Diary::query()->findOrFail($diary->id);

        // Another request returns a week after the diary was loaded.
        $diary->weeks()->orderBy('id')->firstOrFail()->update([
            'status' => DiaryWeekStatus::Draft->value,
        ]);

        try {
            app(FinalGradeService::class)->publish($stale, $this->admin);
            $this->fail('Ожидалось отклонение публикации по устаревшей модели.');
        } catch (ValidationException $exception) {
            $this->assertSame(422, $exception->status);
            $this->assertContains(
                __('messages.grades.blocker.weeks_unchecked'),
                $exception->errors()['publication'],
            );
        }

        $this->assertNull($diary->fresh()->final_grade);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'grade.published']);
    }

    public function test_regrade_rejects_a_reviewer_without_a_grade_before_writing(): void
    {
        $diary = $this->finishedAndCheckedDiary();
        $tutorReviewer = $this->tutorReviewer($diary);
        $tutorReviewer->update(['grade' => 80]);

        $external = $this->userWithRole('external_reviewer');
        $this->addReviewer($diary, $external);
        $diary->update(['final_grade' => 80]);

        $this->actingAs($this->admin)
            ->postJson("/api/v1/diary-reviewers/{$tutorReviewer->id}/regrade", [
                'grade' => 95,
                'reason' => 'Пересмотр после публикации',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('grade');

        $this->assertSame(80, $tutorReviewer->fresh()->grade);
        $this->assertSame(80.0, $diary->fresh()->final_grade);
        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'grade.regraded',
            'entity_id' => $tutorReviewer->id,
        ]);
        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'grade.recalculated',
            'entity_id' => $diary->id,
        ]);
    }

    public function test_external_reviewer_sees_only_own_grade_after_publication(): void
    {
        $diary = $this->finishedAndCheckedDiary();
        $external = $this->userWithRole('external_reviewer');
        $externalReviewer = $this->addReviewer($diary, $external);

        $this->actingAs($this->tutor)
            ->patchJson("/api/v1/diary-reviewers/{$this->tutorReviewer($diary)->id}", ['grade' => 80])
            ->assertOk();

        $this->actingAs($external)
            ->patchJson("/api/v1/diary-reviewers/{$externalReviewer->id}", ['grade' => 90])
            ->assertOk();

        $this->actingAs($this->admin)
            ->postJson("/api/v1/diaries/{$diary->id}/publish")
            ->assertOk();

        $response = $this->actingAs($external)
            ->getJson("/api/v1/diaries/{$diary->id}")
            ->assertOk();

        $reviewers = collect($response->json('data.reviewers'));

        $this->assertSame(90, $reviewers->firstWhere('id', $externalReviewer->id)['grade']);
        $this->assertNull($reviewers->firstWhere('id', $this->tutorReviewer($diary)->id)['grade']);
    }

    public function test_publish_sets_the_average_and_locks_the_composition(): void
    {
        $diary = $this->finishedAndCheckedDiary();
        $external = $this->userWithRole('external_reviewer');
        $externalReviewer = $this->addReviewer($diary, $external);

        $this->actingAs($this->tutor)
            ->patchJson("/api/v1/diary-reviewers/{$this->tutorReviewer($diary)->id}", ['grade' => 80])
            ->assertOk();

        $this->actingAs($external)
            ->patchJson("/api/v1/diary-reviewers/{$externalReviewer->id}", ['grade' => 90])
            ->assertOk();

        $this->actingAs($this->admin)
            ->postJson("/api/v1/diaries/{$diary->id}/publish")
            ->assertOk()
            ->assertJsonPath('data.final_grade', 85)
            ->assertJsonPath('data.status', 'graded');

        $this->assertDatabaseHas('audit_logs', ['action' => 'grade.published']);

        $this->actingAs($this->admin)
            ->postJson("/api/v1/diaries/{$diary->id}/reviewers", [
                'user_id' => $this->userWithRole('external_reviewer')->id,
                'role' => 'external_reviewer',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('reason');

        $this->actingAs($this->tutor)
            ->patchJson("/api/v1/diary-reviewers/{$this->tutorReviewer($diary)->id}", ['grade' => 100])
            ->assertForbidden();
    }

    public function test_reviewer_without_diaries_view_cannot_grade(): void
    {
        $diary = $this->finishedAndCheckedDiary();
        $reviewer = $this->tutorReviewer($diary);

        $this->revokeRolePermission($this->tutor, 'diaries.view');

        $this->actingAs($this->tutor)
            ->patchJson("/api/v1/diary-reviewers/{$reviewer->id}", ['grade' => 80])
            ->assertForbidden();

        $this->assertNull($reviewer->fresh()->grade);
    }

    public function test_regrade_without_diaries_view_is_forbidden(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Факультет А');
        $student = $this->reportStudent($faculty, $department, $group);
        $dean = $this->userWithRole('dean', ['faculty_id' => $faculty->id]);

        $diary = $this->reportDiary($student, $this->tutor, institution: $this->institution);
        $this->reportWeek($diary, 1, 'checked');
        $reviewer = $this->reportReviewer($diary, $this->tutor, 80);
        $diary->update(['final_grade' => 80]);

        $this->revokeRolePermission($dean, 'diaries.view');

        $this->actingAs($dean)
            ->postJson("/api/v1/diary-reviewers/{$reviewer->id}/regrade", [
                'grade' => 95,
                'reason' => 'Пересмотр после публикации',
            ])
            ->assertForbidden();

        $this->assertSame(80, $reviewer->fresh()->grade);
        $this->assertSame(80.0, $diary->fresh()->final_grade);
    }

    public function test_regrade_rechecks_permissions_on_the_locked_rows(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Факультет А');
        $student = $this->reportStudent($faculty, $department, $group);
        $dean = $this->userWithRole('dean', ['faculty_id' => $faculty->id]);

        $diary = $this->reportDiary($student, $this->tutor, institution: $this->institution);
        $this->reportWeek($diary, 1, 'checked');
        $reviewer = $this->reportReviewer($diary, $this->tutor, 80);
        $diary->update(['final_grade' => 80]);

        $this->revokeRolePermission($dean, 'diaries.view');

        try {
            app(DiaryReviewerService::class)->regrade(
                $reviewer,
                95,
                'Пересмотр после публикации',
                $dean,
            );
            $this->fail('Ожидалось, что regrade перепроверит diaries.view под lock.');
        } catch (AuthorizationException) {
            // Expected: regrade re-authorises on the locked reviewer.
        }

        $this->assertSame(80, $reviewer->fresh()->grade);
        $this->assertSame(80.0, $diary->fresh()->final_grade);
        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'grade.regraded',
            'entity_id' => $reviewer->id,
        ]);
    }

    public function test_admin_regrades_after_publication(): void
    {
        $diary = $this->finishedAndCheckedDiary();

        $this->actingAs($this->tutor)
            ->patchJson("/api/v1/diary-reviewers/{$this->tutorReviewer($diary)->id}", ['grade' => 80])
            ->assertOk();

        $this->actingAs($this->admin)
            ->postJson("/api/v1/diaries/{$diary->id}/publish")
            ->assertOk();

        $this->actingAs($this->userWithRole('dean'))
            ->postJson("/api/v1/diary-reviewers/{$this->tutorReviewer($diary)->id}/regrade", [
                'grade' => 100,
                'reason' => 'Пересмотр работы',
            ])
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->postJson("/api/v1/diary-reviewers/{$this->tutorReviewer($diary)->id}/regrade", [
                'grade' => 95,
                'reason' => 'Пересмотр работы',
            ])
            ->assertOk()
            ->assertJsonPath('data.grade', 95);

        $diary->refresh();

        $this->assertSame(95.0, $diary->final_grade);
        $this->assertDatabaseHas('audit_logs', ['action' => 'grade.regraded']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'grade.recalculated']);
    }

    public function test_scoped_dean_and_department_head_can_regrade_by_default(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Факультет А');
        $student = $this->reportStudent($faculty, $department, $group);
        $external = $this->userWithRole('external_reviewer');
        $dean = $this->userWithRole('dean', ['faculty_id' => $faculty->id]);
        $head = $this->userWithRole('department_head', ['department_id' => $department->id]);

        $diary = $this->reportDiary($student, $this->tutor, institution: $this->institution);
        $this->reportWeek($diary, 1, 'checked');
        $tutorReviewer = $this->reportReviewer($diary, $this->tutor, 80);
        $externalReviewer = $this->reportReviewer($diary, $external, 90);
        $diary->update(['final_grade' => 85]);

        $this->actingAs($dean)
            ->postJson("/api/v1/diary-reviewers/{$tutorReviewer->id}/regrade", [
                'grade' => 95,
                'reason' => 'Пересмотр работы деканом',
            ])
            ->assertOk()
            ->assertJsonPath('data.grade', 95);

        $this->assertSame(92.5, $diary->fresh()->final_grade);

        $this->actingAs($head)
            ->postJson("/api/v1/diary-reviewers/{$externalReviewer->id}/regrade", [
                'grade' => 70,
                'reason' => 'Пересмотр работы кафедрой',
            ])
            ->assertOk()
            ->assertJsonPath('data.grade', 70);

        $this->assertSame(82.5, $diary->fresh()->final_grade);
        $this->assertDatabaseHas('audit_logs', ['action' => 'grade.regraded']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'grade.recalculated']);
    }

    public function test_department_staff_regrade_needs_a_matrix_grant_and_scope(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Факультет А');
        [$facultyB, $departmentB, , $groupB] = $this->academicUnit('Факультет Б');
        $student = $this->reportStudent($faculty, $department, $group);
        $foreignStudent = $this->reportStudent($facultyB, $departmentB, $groupB, 'Чужой');
        $staff = $this->userWithRole('department_staff', ['department_id' => $department->id]);
        $foreignDean = $this->userWithRole('dean', ['faculty_id' => $facultyB->id]);

        $diary = $this->reportDiary($student, $this->tutor, institution: $this->institution);
        $foreignDiary = $this->reportDiary($foreignStudent, $this->tutor);
        $reviewer = $this->reportReviewer($diary, $this->tutor, 80);
        $foreignReviewer = $this->reportReviewer($foreignDiary, $this->tutor, 80);
        $diary->update(['final_grade' => 80]);
        $foreignDiary->update(['final_grade' => 80]);

        $this->actingAs($staff)
            ->postJson("/api/v1/diary-reviewers/{$reviewer->id}/regrade", [
                'grade' => 95,
                'reason' => 'Пересмотр работы',
            ])
            ->assertForbidden();

        $this->actingAs($staff)
            ->postJson("/api/v1/diary-reviewers/{$foreignReviewer->id}/regrade", [
                'grade' => 95,
                'reason' => 'Пересмотр работы',
            ])
            ->assertForbidden();

        $this->grantRolePermission($staff, 'diaries.regrade');

        $this->actingAs($staff)
            ->postJson("/api/v1/diary-reviewers/{$reviewer->id}/regrade", [
                'grade' => 95,
                'reason' => 'Пересмотр работы',
            ])
            ->assertOk()
            ->assertJsonPath('data.grade', 95);

        $this->actingAs($foreignDean)
            ->postJson("/api/v1/diary-reviewers/{$reviewer->id}/regrade", [
                'grade' => 100,
                'reason' => 'Чужой деканат',
            ])
            ->assertForbidden();

        $this->assertSame(95.0, $diary->fresh()->final_grade);
    }

    public function test_teacher_cannot_publish(): void
    {
        $diary = $this->finishedAndCheckedDiary();

        $this->actingAs($this->tutor)
            ->postJson("/api/v1/diaries/{$diary->id}/publish")
            ->assertForbidden();
    }
}
