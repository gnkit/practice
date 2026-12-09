<?php

declare(strict_types=1);

namespace Tests\Feature\Diary;

use App\Models\AuditLog;
use App\Models\Diary;
use App\Models\DiaryReviewer;
use App\Models\Institution;
use App\Models\User;
use App\Services\Grades\DiaryReviewerService;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesReportData;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class DiaryReviewerCompositionTest extends TestCase
{
    use CreatesReportData;
    use CreatesUsers;
    use RefreshDatabase;

    private User $admin;

    private User $tutor;

    private User $student;

    private User $staff;

    private Institution $institution;

    private int $departmentId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        [$faculty, $department, , $group] = $this->academicUnit('Факультет А');

        $this->departmentId = $department->id;
        $this->admin = $this->userWithRole('admin');
        $this->tutor = $this->userWithRole('teacher');
        $this->student = $this->reportStudent($faculty, $department, $group);
        $this->staff = $this->userWithRole('department_staff', [
            'department_id' => $this->departmentId,
        ]);
        $this->institution = Institution::factory()->create();
    }

    private function diaryFor(?User $student = null): Diary
    {
        $diary = $this->reportDiary(
            $student ?? $this->student,
            $this->tutor,
            institution: $this->institution,
        );

        $diary->reviewers()->create(['user_id' => $this->tutor->id]);

        return $diary;
    }

    private function publishedDiary(): Diary
    {
        $diary = $this->diaryFor();
        $external = $this->userWithRole('external_reviewer');

        $this->reportWeek($diary, 1, 'checked');
        $diary->reviewers()
            ->where('user_id', $this->tutor->id)
            ->update(['grade' => 80]);
        $this->reportReviewer($diary, $external, 90);
        $diary->update(['final_grade' => 85]);

        return $diary;
    }

    private function reviewer(User $user, Diary $diary): DiaryReviewer
    {
        return $diary->reviewers()->where('user_id', $user->id)->firstOrFail();
    }

    public function test_reviewers_are_added_and_removed_before_publication_without_a_reason(): void
    {
        $diary = $this->diaryFor();
        $external = $this->userWithRole('external_reviewer');

        $id = $this->actingAs($this->staff)
            ->postJson("/api/v1/diaries/{$diary->id}/reviewers", [
                'user_id' => $external->id,
            ])
            ->assertCreated()
            ->assertJsonPath('data.grade', null)
            ->json('data.id');

        $this->actingAs($this->staff)
            ->postJson("/api/v1/diaries/{$diary->id}/reviewers", [
                'user_id' => $external->id,
            ])
            ->assertStatus(422);

        $this->actingAs($this->staff)
            ->deleteJson("/api/v1/diary-reviewers/{$id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('diary_reviewers', ['id' => $id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'reviewer.added']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'reviewer.removed']);
    }

    public function test_post_publication_composition_requires_regrade_reason_and_confirmation(): void
    {
        $diary = $this->publishedDiary();
        $external = $this->userWithRole('external_reviewer');

        $this->actingAs($this->staff)
            ->postJson("/api/v1/diaries/{$diary->id}/reviewers", [
                'user_id' => $external->id,
                'reason' => 'Новый представитель школы',
                'confirm' => true,
            ])
            ->assertForbidden();

        $this->grantRolePermission($this->staff, 'diaries.regrade');

        $this->actingAs($this->staff)
            ->postJson("/api/v1/diaries/{$diary->id}/reviewers", [
                'user_id' => $external->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('reason');

        $this->actingAs($this->staff)
            ->postJson("/api/v1/diaries/{$diary->id}/reviewers", [
                'user_id' => $external->id,
                'reason' => 'Новый представитель школы',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('confirm');

        $this->actingAs($this->staff)
            ->postJson("/api/v1/diaries/{$diary->id}/reviewers", [
                'user_id' => $external->id,
                'reason' => 'Новый представитель школы',
                'confirm' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('data.grade', null);

        $this->actingAs($this->staff)
            ->getJson("/api/v1/diaries/{$diary->id}")
            ->assertOk()
            ->assertJsonPath('data.final_grade', 85)
            ->assertJsonPath('data.final_grade_pending', true)
            ->assertJsonCount(1, 'data.pending_reviewers');

        $reviewer = $this->reviewer($external, $diary);

        $this->actingAs($external)
            ->patchJson("/api/v1/diary-reviewers/{$reviewer->id}", ['grade' => 70])
            ->assertOk()
            ->assertJsonPath('data.grade', 70);

        $diary->refresh();

        $this->assertSame(80.0, $diary->final_grade);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'grade.recalculated',
            'entity_id' => $diary->id,
        ]);
        $this->assertSame(
            'reviewer_composition',
            AuditLog::query()
                ->where('action', 'grade.recalculated')
                ->where('entity_id', $diary->id)
                ->latest('id')
                ->firstOrFail()
                ->after['source'],
        );
    }

    public function test_removing_a_reviewer_after_publication_recalculates_and_removes_confirmations(): void
    {
        $diary = $this->publishedDiary();
        $external = $this->userWithRole('external_reviewer');
        $reviewer = $this->reportReviewer($diary, $external, 100);
        $week = $this->reportWeek($diary, 2, 'checked');

        $week->schoolConfirmations()->create([
            'user_id' => $external->id,
            'comment' => 'Подтверждено школой',
        ]);

        $this->grantRolePermission($this->staff, 'diaries.regrade');

        $this->actingAs($this->staff)
            ->deleteJson("/api/v1/diary-reviewers/{$reviewer->id}", [
                'reason' => 'Ошибочно добавленный оценивающий',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('confirm');

        $this->actingAs($this->staff)
            ->deleteJson("/api/v1/diary-reviewers/{$reviewer->id}", [
                'reason' => 'Ошибочно добавленный оценивающий',
                'confirm' => true,
            ])
            ->assertNoContent();

        $this->assertDatabaseMissing('diary_reviewers', ['id' => $reviewer->id]);
        $this->assertDatabaseMissing('diary_week_school_confirmations', [
            'diary_week_id' => $week->id,
            'user_id' => $external->id,
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'week.school_confirmation_removed']);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'grade.recalculated',
            'entity_id' => $diary->id,
        ]);

        $this->assertSame(85.0, $diary->fresh()->final_grade);

        $log = AuditLog::query()
            ->where('action', 'reviewer.removed')
            ->latest('id')
            ->firstOrFail();

        $this->assertSame('Ошибочно добавленный оценивающий', $log->after['reason']);
        $this->assertSame('composition_correction', $log->after['source']);
        $this->assertTrue($log->after['published']);
        $this->assertArrayNotHasKey('reason', $log->before ?? []);
    }

    public function test_last_reviewer_cannot_be_removed(): void
    {
        $diary = $this->diaryFor();
        $external = $this->userWithRole('external_reviewer');
        $reviewer = $this->reportReviewer($diary, $external, 80);

        $diary->reviewers()->where('user_id', $this->tutor->id)->delete();

        $this->actingAs($this->staff)
            ->deleteJson("/api/v1/diary-reviewers/{$reviewer->id}")
            ->assertStatus(422)
            ->assertJsonValidationErrors('reviewer');

        $this->assertDatabaseHas('diary_reviewers', ['id' => $reviewer->id]);
    }

    public function test_concurrent_removals_cannot_leave_a_diary_without_reviewers(): void
    {
        $diary = $this->diaryFor();
        $first = $this->reportReviewer($diary, $this->userWithRole('external_reviewer'), 80);
        $second = $this->reportReviewer($diary, $this->userWithRole('external_reviewer'), 90);

        // Both removals were authorised while two reviewers still existed.
        $diary->reviewers()->where('user_id', $this->tutor->id)->delete();

        $service = app(DiaryReviewerService::class);
        $service->remove($first, $this->admin);

        try {
            $service->remove($second, $this->admin);
            $this->fail('Ожидалось, что последний оценивающий останется в дневнике.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('reviewer', $exception->errors());
        }

        $this->assertDatabaseMissing('diary_reviewers', ['id' => $first->id]);
        $this->assertDatabaseHas('diary_reviewers', ['id' => $second->id]);
        $this->assertSame(1, $diary->reviewers()->count());
    }

    public function test_new_reviewer_without_a_grade_keeps_the_published_final_pending(): void
    {
        $diary = $this->publishedDiary();
        $external = $this->userWithRole('external_reviewer');

        $this->grantRolePermission($this->staff, 'diaries.regrade');

        $this->actingAs($this->staff)
            ->postJson("/api/v1/diaries/{$diary->id}/reviewers", [
                'user_id' => $external->id,
                'reason' => 'Позднее добавление оценивающего',
                'confirm' => true,
            ])
            ->assertCreated();

        $this->actingAs($this->staff)
            ->getJson("/api/v1/diaries/{$diary->id}")
            ->assertOk()
            ->assertJsonPath('data.final_grade_pending', true)
            ->assertJsonPath('data.final_grade', 85)
            ->assertJsonPath('data.pending_reviewers.0.user.id', $external->id);

        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'grade.recalculated',
            'entity_id' => $diary->id,
        ]);
    }

    public function test_published_diary_cannot_be_composed_without_scope(): void
    {
        $diary = $this->publishedDiary();
        [$facultyB, $departmentB, , $groupB] = $this->academicUnit('Факультет Б');
        $foreignStudent = $this->reportStudent($facultyB, $departmentB, $groupB, 'Чужой');
        $foreignDiary = $this->reportDiary($foreignStudent, $this->tutor);
        $foreignDiary->reviewers()->create(['user_id' => $this->tutor->id]);
        $foreignDiary->update(['final_grade' => 85]);
        $external = $this->userWithRole('external_reviewer');

        $this->grantRolePermission($this->staff, 'diaries.regrade');

        $this->actingAs($this->staff)
            ->postJson("/api/v1/diaries/{$foreignDiary->id}/reviewers", [
                'user_id' => $external->id,
                'reason' => 'Чужой дневник',
                'confirm' => true,
            ])
            ->assertForbidden();

        $this->actingAs($this->staff)
            ->deleteJson("/api/v1/diary-reviewers/{$this->reviewer($this->tutor, $foreignDiary)->id}", [
                'reason' => 'Чужой дневник',
                'confirm' => true,
            ])
            ->assertForbidden();

        $this->assertSame(85.0, $diary->fresh()->final_grade);
    }

    public function test_new_reviewer_cannot_change_an_existing_grade_after_publication(): void
    {
        $diary = $this->publishedDiary();
        $reviewer = $this->reviewer($this->tutor, $diary);

        $this->actingAs($this->tutor)
            ->patchJson("/api/v1/diary-reviewers/{$reviewer->id}", ['grade' => 100])
            ->assertForbidden();

        $this->assertSame(80, $reviewer->fresh()->grade);
    }

    public function test_tutor_change_keeps_the_old_tutor_school_confirmations(): void
    {
        $diary = $this->diaryFor();
        $week = $this->reportWeek($diary, 1, 'checked');
        $confirmation = $week->schoolConfirmations()->create([
            'user_id' => $this->tutor->id,
            'comment' => 'Подтверждено школой',
        ]);
        $newTutor = $this->userWithRole('teacher');

        $this->actingAs($this->staff)
            ->patchJson("/api/v1/assignments/{$diary->assignment_id}", [
                'tutor_id' => $newTutor->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.tutor.id', $newTutor->id);

        $this->assertDatabaseHas('diary_week_school_confirmations', [
            'id' => $confirmation->id,
            'user_id' => $this->tutor->id,
        ]);
        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'week.school_confirmation_removed',
        ]);
    }

    public function test_tutor_cannot_be_changed_to_an_existing_reviewer(): void
    {
        $diary = $this->diaryFor();
        $newTutor = $this->userWithRole('teacher');
        $this->reportReviewer($diary, $newTutor, 70);

        $this->actingAs($this->staff)
            ->patchJson("/api/v1/assignments/{$diary->assignment_id}", [
                'tutor_id' => $newTutor->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('tutor_id');

        $this->assertDatabaseHas('assignments', [
            'id' => $diary->assignment_id,
            'tutor_id' => $this->tutor->id,
        ]);
        $this->assertDatabaseHas('diary_reviewers', [
            'diary_id' => $diary->id,
            'user_id' => $this->tutor->id,
        ]);
        $this->assertDatabaseHas('diary_reviewers', [
            'diary_id' => $diary->id,
            'user_id' => $newTutor->id,
        ]);
    }

    public function test_composition_denial_uses_a_forbidden_message(): void
    {
        $diary = $this->diaryFor();
        $external = $this->userWithRole('external_reviewer');
        $teacher = $this->userWithRole('teacher');

        $this->actingAs($teacher);
        $this->expectException(AuthorizationException::class);
        $this->expectExceptionMessage(__('messages.grades.composition_forbidden'));

        app(DiaryReviewerService::class)->add($diary, $external, $teacher);
    }

    public function test_reviewer_options_only_returns_unassigned_external_reviewers(): void
    {
        $diary = $this->diaryFor();
        $available = $this->userWithRole('external_reviewer', [
            'last_name' => 'Доступный',
            'first_name' => 'Оценивающий',
            'iin' => '990101300177',
        ]);
        $already = $this->userWithRole('external_reviewer', [
            'last_name' => 'Уже',
            'first_name' => 'Добавленный',
            'iin' => '990101300178',
        ]);
        $this->reportReviewer($diary, $already);

        $response = $this->actingAs($this->staff)
            ->getJson("/api/v1/diaries/{$diary->id}/reviewer-options?q=Доступный")
            ->assertOk();

        $ids = collect($response->json('data'))->pluck('id')->all();

        $this->assertContains($available->id, $ids);
        $this->assertNotContains($already->id, $ids);
        $this->assertNotContains($this->tutor->id, $ids);
    }
}
