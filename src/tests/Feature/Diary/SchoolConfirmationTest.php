<?php

declare(strict_types=1);

namespace Tests\Feature\Diary;

use App\Enums\DiaryWeekStatus;
use App\Http\Middleware\ResolveActiveRole;
use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\Diary;
use App\Models\DiaryWeek;
use App\Models\DiaryWeekSchoolConfirmation;
use App\Models\Institution;
use App\Models\User;
use App\Services\Diaries\DiarySchoolConfirmationService;
use App\Services\Diaries\DiaryService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class SchoolConfirmationTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    private User $admin;

    private User $tutor;

    private User $student;

    private User $external;

    private Institution $institution;

    private Diary $diary;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        Storage::fake('local');

        $this->admin = $this->userWithRole('admin');
        $this->tutor = $this->userWithRole('teacher');
        $this->student = $this->userWithRole('student');
        $this->external = $this->userWithRole('external_reviewer');
        $this->institution = Institution::factory()->create();

        $this->diary = $this->diaryFor($this->student);
    }

    private function diaryFor(User $student): Diary
    {
        $assignment = Assignment::factory()->create([
            'student_id' => $student->id,
            'institution_id' => $this->institution->id,
            'tutor_id' => $this->tutor->id,
        ]);

        $diary = app(DiaryService::class)->createForAssignment(
            $assignment,
            '2026-01-05',
            '2026-01-18',
            $this->admin,
        );

        $diary->reviewers()->create(['user_id' => $this->external->id]);

        return $diary;
    }

    private function week(Diary $diary, DiaryWeekStatus $status): DiaryWeek
    {
        $week = $diary->weeks()->firstOrFail();

        $week->update(['status' => $status->value]);

        return $week->refresh();
    }

    public function test_school_representative_confirms_a_submitted_week(): void
    {
        $week = $this->week($this->diary, DiaryWeekStatus::Submitted);

        $this->actingAs($this->external)
            ->putJson("/api/v1/diary-weeks/{$week->id}/school-confirmation", [
                'comment' => 'Замечаний нет',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'submitted')
            ->assertJsonPath('data.school_confirmed', true)
            ->assertJsonPath('data.can_confirm_school', true)
            ->assertJsonPath('data.school_confirmations.0.comment', 'Замечаний нет')
            ->assertJsonPath('data.school_confirmations.0.user.id', $this->external->id)
            ->assertJsonPath('data.school_confirmations.0.user.full_name', $this->external->full_name);

        $this->assertDatabaseHas('diary_week_school_confirmations', [
            'diary_week_id' => $week->id,
            'user_id' => $this->external->id,
            'comment' => 'Замечаний нет',
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'week.school_confirmed']);
        $this->assertSame(DiaryWeekStatus::Submitted, $week->refresh()->status);
    }

    public function test_school_confirmation_comment_is_limited_to_500_characters(): void
    {
        $week = $this->week($this->diary, DiaryWeekStatus::Submitted);

        $this->actingAs($this->external)
            ->putJson("/api/v1/diary-weeks/{$week->id}/school-confirmation", [
                'comment' => str_repeat('a', 500),
            ])
            ->assertOk();

        $this->actingAs($this->external)
            ->putJson("/api/v1/diary-weeks/{$week->id}/school-confirmation", [
                'comment' => str_repeat('a', 501),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('comment');
    }

    public function test_service_rejects_a_school_comment_over_500_characters(): void
    {
        $week = $this->week($this->diary, DiaryWeekStatus::Submitted);

        $this->actingAs($this->external);
        $this->expectException(ValidationException::class);

        app(DiarySchoolConfirmationService::class)->update(
            $week,
            str_repeat('a', 501),
            $this->external,
        );
    }

    public function test_school_representative_confirms_a_checked_week(): void
    {
        $week = $this->week($this->diary, DiaryWeekStatus::Checked);

        $this->actingAs($this->external)
            ->putJson("/api/v1/diary-weeks/{$week->id}/school-confirmation")
            ->assertOk()
            ->assertJsonPath('data.status', 'checked')
            ->assertJsonPath('data.school_confirmed', true);
    }

    public function test_repeat_put_updates_the_comment_and_keeps_one_row(): void
    {
        $week = $this->week($this->diary, DiaryWeekStatus::Submitted);

        $this->actingAs($this->external)
            ->putJson("/api/v1/diary-weeks/{$week->id}/school-confirmation", ['comment' => 'Первое'])
            ->assertOk();

        $this->actingAs($this->external)
            ->putJson("/api/v1/diary-weeks/{$week->id}/school-confirmation", ['comment' => 'Второе'])
            ->assertOk()
            ->assertJsonPath('data.school_confirmations.0.comment', 'Второе');

        $this->assertDatabaseCount('diary_week_school_confirmations', 1);
        $this->assertDatabaseHas('diary_week_school_confirmations', [
            'diary_week_id' => $week->id,
            'user_id' => $this->external->id,
            'comment' => 'Второе',
        ]);

        $log = AuditLog::query()
            ->where('action', 'week.school_confirmed')
            ->latest('id')
            ->firstOrFail();

        $this->assertSame(['comment' => 'Первое'], $log->before);
        $this->assertSame('Второе', $log->after['comment']);
    }

    public function test_draft_week_cannot_be_confirmed(): void
    {
        $week = $this->week($this->diary, DiaryWeekStatus::Draft);

        $this->actingAs($this->external)
            ->putJson("/api/v1/diary-weeks/{$week->id}/school-confirmation")
            ->assertStatus(422)
            ->assertJsonValidationErrors('week');

        $this->assertDatabaseCount('diary_week_school_confirmations', 0);
    }

    public function test_unrelated_external_staff_and_student_cannot_confirm(): void
    {
        $week = $this->week($this->diary, DiaryWeekStatus::Submitted);
        $otherExternal = $this->userWithRole('external_reviewer');
        $staff = $this->userWithRole('department_staff');

        $this->actingAs($otherExternal)
            ->putJson("/api/v1/diary-weeks/{$week->id}/school-confirmation")
            ->assertForbidden();

        $this->actingAs($staff)
            ->putJson("/api/v1/diary-weeks/{$week->id}/school-confirmation")
            ->assertForbidden();

        $this->actingAs($this->student)
            ->putJson("/api/v1/diary-weeks/{$week->id}/school-confirmation")
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->putJson("/api/v1/diary-weeks/{$week->id}/school-confirmation")
            ->assertForbidden();
    }

    public function test_school_representative_without_diaries_view_cannot_confirm(): void
    {
        $week = $this->week($this->diary, DiaryWeekStatus::Submitted);

        $this->revokeRolePermission($this->external, 'diaries.view');

        $this->actingAs($this->external)
            ->putJson("/api/v1/diary-weeks/{$week->id}/school-confirmation", [
                'comment' => 'Подтверждение',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('diary_week_school_confirmations', 0);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'week.school_confirmed']);
    }

    public function test_institution_mismatch_blocks_confirmation_and_empty_institution_allows_it(): void
    {
        $week = $this->week($this->diary, DiaryWeekStatus::Submitted);
        $otherInstitution = Institution::factory()->create();

        $this->external->forceFill(['institution_id' => $otherInstitution->id])->save();

        $this->actingAs($this->external)
            ->putJson("/api/v1/diary-weeks/{$week->id}/school-confirmation")
            ->assertForbidden();

        $this->external->forceFill(['institution_id' => null])->save();

        $this->actingAs($this->external)
            ->putJson("/api/v1/diary-weeks/{$week->id}/school-confirmation")
            ->assertOk();
    }

    public function test_published_diary_blocks_confirmation(): void
    {
        $week = $this->week($this->diary, DiaryWeekStatus::Submitted);

        $this->diary->update(['final_grade' => 85]);

        $this->actingAs($this->external)
            ->putJson("/api/v1/diary-weeks/{$week->id}/school-confirmation")
            ->assertForbidden();

        $this->actingAs($this->external)
            ->getJson("/api/v1/diaries/{$this->diary->id}")
            ->assertOk()
            ->assertJsonPath('data.weeks.0.can_confirm_school', false)
            ->assertJsonPath('data.weeks.0.can_remove_school_confirmation', false);
    }

    public function test_confirmation_does_not_block_checking_a_week(): void
    {
        $week = $this->week($this->diary, DiaryWeekStatus::Submitted);

        $this->actingAs($this->external)
            ->putJson("/api/v1/diary-weeks/{$week->id}/school-confirmation")
            ->assertOk();

        $this->actingAs($this->tutor)
            ->postJson("/api/v1/diary-weeks/{$week->id}/check", ['reviewer_comment' => 'Ок'])
            ->assertOk()
            ->assertJsonPath('data.status', 'checked');

        $this->assertDatabaseHas('diary_week_school_confirmations', [
            'diary_week_id' => $week->id,
            'user_id' => $this->external->id,
        ]);
    }

    public function test_confirmation_does_not_block_returning_a_week(): void
    {
        $week = $this->week($this->diary, DiaryWeekStatus::Submitted);

        $this->actingAs($this->external)
            ->putJson("/api/v1/diary-weeks/{$week->id}/school-confirmation")
            ->assertOk();

        $this->actingAs($this->tutor)
            ->postJson("/api/v1/diary-weeks/{$week->id}/return", [
                'reviewer_comment' => 'Нужно исправить',
                'until' => CarbonImmutable::today()->addDays(3)->toDateString(),
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'draft');

        $this->assertDatabaseHas('diary_week_school_confirmations', [
            'diary_week_id' => $week->id,
            'user_id' => $this->external->id,
        ]);
    }

    public function test_delete_removes_only_the_current_representative_confirmation(): void
    {
        $week = $this->week($this->diary, DiaryWeekStatus::Submitted);
        $secondExternal = $this->userWithRole('external_reviewer', [
            'institution_id' => $this->institution->id,
        ]);

        $this->diary->reviewers()->create(['user_id' => $secondExternal->id]);

        $this->actingAs($this->external)
            ->putJson("/api/v1/diary-weeks/{$week->id}/school-confirmation", ['comment' => 'Первый'])
            ->assertOk();

        $this->actingAs($secondExternal)
            ->putJson("/api/v1/diary-weeks/{$week->id}/school-confirmation", ['comment' => 'Второй'])
            ->assertOk();

        $this->actingAs($this->external)
            ->deleteJson("/api/v1/diary-weeks/{$week->id}/school-confirmation")
            ->assertOk()
            ->assertJsonPath('data.school_confirmations.0.comment', 'Второй')
            ->assertJsonPath('data.school_confirmed', true);

        $this->assertDatabaseMissing('diary_week_school_confirmations', [
            'diary_week_id' => $week->id,
            'user_id' => $this->external->id,
        ]);
        $this->assertDatabaseHas('diary_week_school_confirmations', [
            'diary_week_id' => $week->id,
            'user_id' => $secondExternal->id,
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'week.school_confirmation_removed']);
    }

    public function test_removed_confirmation_badge_disappears(): void
    {
        $week = $this->week($this->diary, DiaryWeekStatus::Submitted);

        $this->actingAs($this->external)
            ->putJson("/api/v1/diary-weeks/{$week->id}/school-confirmation")
            ->assertOk()
            ->assertJsonPath('data.school_confirmed', true);

        $this->actingAs($this->external)
            ->deleteJson("/api/v1/diary-weeks/{$week->id}/school-confirmation")
            ->assertOk()
            ->assertJsonPath('data.school_confirmed', false)
            ->assertJsonPath('data.school_confirmations', []);
    }

    public function test_delete_without_own_confirmation_returns_404(): void
    {
        $week = $this->week($this->diary, DiaryWeekStatus::Submitted);

        $this->actingAs($this->external)
            ->deleteJson("/api/v1/diary-weeks/{$week->id}/school-confirmation")
            ->assertNotFound();
    }

    public function test_own_confirmation_can_be_removed_from_a_draft_week(): void
    {
        $week = $this->week($this->diary, DiaryWeekStatus::Submitted);

        $this->actingAs($this->external)
            ->putJson("/api/v1/diary-weeks/{$week->id}/school-confirmation", ['comment' => 'Было'])
            ->assertOk();

        $week->update(['status' => DiaryWeekStatus::Draft->value]);

        $this->actingAs($this->external)
            ->getJson("/api/v1/diaries/{$this->diary->id}")
            ->assertOk()
            ->assertJsonPath('data.weeks.0.can_confirm_school', false)
            ->assertJsonPath('data.weeks.0.can_remove_school_confirmation', true);

        $this->actingAs($this->external)
            ->deleteJson("/api/v1/diary-weeks/{$week->id}/school-confirmation")
            ->assertOk()
            ->assertJsonPath('data.can_remove_school_confirmation', true)
            ->assertJsonPath('data.school_confirmed', false);

        $this->assertDatabaseMissing('diary_week_school_confirmations', [
            'diary_week_id' => $week->id,
            'user_id' => $this->external->id,
        ]);
    }

    public function test_confirmation_rejects_a_week_that_became_draft_after_loading(): void
    {
        $week = $this->week($this->diary, DiaryWeekStatus::Submitted);
        $stale = DiaryWeek::query()->findOrFail($week->id);

        // Another request returns the week after it was loaded.
        $week->update(['status' => DiaryWeekStatus::Draft->value]);

        try {
            app(DiarySchoolConfirmationService::class)->update(
                $stale,
                'Подтверждение',
                $this->external,
            );
            $this->fail('Ожидалось отклонение подтверждения черновой недели.');
        } catch (ValidationException $exception) {
            $this->assertSame(422, $exception->status);
            $this->assertArrayHasKey('week', $exception->errors());
        }

        $this->assertDatabaseCount('diary_week_school_confirmations', 0);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'week.school_confirmed']);
    }

    public function test_confirmation_rechecks_that_the_actor_is_still_a_representative(): void
    {
        $week = $this->week($this->diary, DiaryWeekStatus::Submitted);
        $stale = DiaryWeek::query()->findOrFail($week->id);

        // Another request removes the external reviewer after the week loaded.
        $this->diary->reviewers()->where('user_id', $this->external->id)->delete();

        try {
            app(DiarySchoolConfirmationService::class)->update(
                $stale,
                'Подтверждение',
                $this->external,
            );
            $this->fail('Ожидалось, что снятый представитель не подтвердит неделю.');
        } catch (AuthorizationException) {
            // Expected: representative eligibility is re-checked under lock.
        }

        $this->assertDatabaseCount('diary_week_school_confirmations', 0);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'week.school_confirmed']);
    }

    public function test_removal_is_blocked_after_a_concurrent_publication(): void
    {
        $week = $this->week($this->diary, DiaryWeekStatus::Submitted);

        $this->actingAs($this->external)
            ->putJson("/api/v1/diary-weeks/{$week->id}/school-confirmation")
            ->assertOk();

        $stale = DiaryWeek::query()->findOrFail($week->id);

        // Another request publishes the diary after the week was loaded.
        $this->diary->update(['final_grade' => 85]);

        try {
            app(DiarySchoolConfirmationService::class)->remove($stale, $this->external);
            $this->fail('Ожидалось, что публикация заблокирует удаление.');
        } catch (AuthorizationException) {
            // Expected: the publication rule is re-checked under the lock.
        }

        $this->assertDatabaseHas('diary_week_school_confirmations', [
            'diary_week_id' => $week->id,
            'user_id' => $this->external->id,
        ]);
        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'week.school_confirmation_removed',
        ]);
    }

    public function test_delete_is_blocked_after_publication(): void
    {
        $week = $this->week($this->diary, DiaryWeekStatus::Submitted);

        $this->actingAs($this->external)
            ->putJson("/api/v1/diary-weeks/{$week->id}/school-confirmation")
            ->assertOk();

        $this->diary->update(['final_grade' => 85]);

        $this->actingAs($this->external)
            ->deleteJson("/api/v1/diary-weeks/{$week->id}/school-confirmation")
            ->assertForbidden();

        $this->assertDatabaseHas('diary_week_school_confirmations', [
            'diary_week_id' => $week->id,
            'user_id' => $this->external->id,
        ]);
    }

    public function test_staff_and_unrelated_external_cannot_delete_a_confirmation(): void
    {
        $week = $this->week($this->diary, DiaryWeekStatus::Submitted);

        $this->actingAs($this->external)
            ->putJson("/api/v1/diary-weeks/{$week->id}/school-confirmation")
            ->assertOk();

        $this->actingAs($this->userWithRole('department_staff'))
            ->deleteJson("/api/v1/diary-weeks/{$week->id}/school-confirmation")
            ->assertForbidden();

        $this->actingAs($this->userWithRole('external_reviewer'))
            ->deleteJson("/api/v1/diary-weeks/{$week->id}/school-confirmation")
            ->assertForbidden();

        $this->assertDatabaseHas('diary_week_school_confirmations', [
            'diary_week_id' => $week->id,
            'user_id' => $this->external->id,
        ]);
    }

    public function test_combined_tutor_external_cannot_confirm_as_school(): void
    {
        $combined = $this->userWithRole('teacher');
        $combined->syncRoles(['teacher', 'external_reviewer']);

        $assignment = Assignment::factory()->create([
            'student_id' => $this->student->id,
            'institution_id' => $this->institution->id,
            'tutor_id' => $combined->id,
        ]);

        $diary = app(DiaryService::class)->createForAssignment(
            $assignment,
            '2026-01-05',
            '2026-01-18',
            $this->admin,
        );

        $week = $diary->weeks()->firstOrFail();
        $week->update(['status' => DiaryWeekStatus::Submitted->value]);

        $this->withSession([ResolveActiveRole::SESSION_KEY => 'external_reviewer'])
            ->actingAs($combined)
            ->putJson("/api/v1/diary-weeks/{$week->id}/school-confirmation")
            ->assertForbidden();
    }

    public function test_removing_a_reviewer_removes_their_confirmations(): void
    {
        $week = $this->week($this->diary, DiaryWeekStatus::Submitted);

        $this->actingAs($this->external)
            ->putJson("/api/v1/diary-weeks/{$week->id}/school-confirmation", ['comment' => 'Было'])
            ->assertOk();

        $reviewer = $this->diary->reviewers()
            ->where('user_id', $this->external->id)
            ->firstOrFail();

        $this->actingAs($this->admin)
            ->deleteJson("/api/v1/diary-reviewers/{$reviewer->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('diary_week_school_confirmations', [
            'diary_week_id' => $week->id,
            'user_id' => $this->external->id,
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'week.school_confirmation_removed']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'reviewer.removed']);
    }

    public function test_unique_confirmation_per_week_and_user(): void
    {
        $week = $this->week($this->diary, DiaryWeekStatus::Submitted);

        DiaryWeekSchoolConfirmation::query()->create([
            'diary_week_id' => $week->id,
            'user_id' => $this->external->id,
            'comment' => null,
        ]);

        $this->expectException(QueryException::class);

        DiaryWeekSchoolConfirmation::query()->create([
            'diary_week_id' => $week->id,
            'user_id' => $this->external->id,
            'comment' => null,
        ]);
    }
}
