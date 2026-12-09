<?php

declare(strict_types=1);

namespace Tests\Feature\Diary;

use App\Enums\DiaryWeekStatus;
use App\Models\Assignment;
use App\Models\Diary;
use App\Models\DiaryReviewer;
use App\Models\Institution;
use App\Models\User;
use App\Services\Diaries\DiaryService;
use App\Services\Grades\DiaryReviewerService;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class ReviewerGradeGateTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    private User $admin;

    private User $tutor;

    private User $student;

    private Diary $diary;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $this->admin = $this->userWithRole('admin');
        $this->tutor = $this->userWithRole('teacher');
        $this->student = $this->userWithRole('student');

        $assignment = Assignment::factory()->create([
            'student_id' => $this->student->id,
            'institution_id' => Institution::factory()->create()->id,
            'tutor_id' => $this->tutor->id,
        ]);

        $this->diary = app(DiaryService::class)->createForAssignment(
            $assignment,
            '2026-01-05',
            '2026-01-18',
            $this->admin,
        );
    }

    private function tutorReviewer(): DiaryReviewer
    {
        return $this->diary->reviewers()->where('user_id', $this->tutor->id)->firstOrFail();
    }

    private function checkAllWeeks(): void
    {
        $this->diary->weeks()->update(['status' => DiaryWeekStatus::Checked->value]);
        $this->diary->refresh();
    }

    public function test_grade_is_blocked_until_all_weeks_are_checked(): void
    {
        $reviewer = $this->tutorReviewer();

        $this->actingAs($this->tutor)
            ->getJson("/api/v1/diaries/{$this->diary->id}")
            ->assertOk()
            ->assertJsonPath('data.all_weeks_checked', false)
            ->assertJsonPath('data.reviewers.0.can_grade', false);

        $this->actingAs($this->tutor)
            ->patchJson("/api/v1/diary-reviewers/{$reviewer->id}", ['grade' => 80])
            ->assertForbidden();

        $this->checkAllWeeks();

        $this->actingAs($this->tutor)
            ->patchJson("/api/v1/diary-reviewers/{$reviewer->id}", ['grade' => 80])
            ->assertOk()
            ->assertJsonPath('data.grade', 80);

        $this->actingAs($this->tutor)
            ->getJson("/api/v1/diaries/{$this->diary->id}")
            ->assertOk()
            ->assertJsonPath('data.all_weeks_checked', true)
            ->assertJsonPath('data.reviewers.0.can_grade', true);
    }

    public function test_returned_week_closes_the_gate_and_keeps_the_existing_grade(): void
    {
        $this->checkAllWeeks();

        $reviewer = $this->tutorReviewer();

        $this->actingAs($this->tutor)
            ->patchJson("/api/v1/diary-reviewers/{$reviewer->id}", ['grade' => 80])
            ->assertOk();

        $this->diary->weeks()->firstOrFail()->update(['status' => DiaryWeekStatus::Draft->value]);

        $this->actingAs($this->tutor)
            ->patchJson("/api/v1/diary-reviewers/{$reviewer->id}", ['grade' => 90])
            ->assertForbidden();

        $this->assertDatabaseHas('diary_reviewers', [
            'id' => $reviewer->id,
            'grade' => 80,
        ]);

        $this->actingAs($this->tutor)
            ->getJson("/api/v1/diaries/{$this->diary->id}")
            ->assertOk()
            ->assertJsonPath('data.all_weeks_checked', false)
            ->assertJsonPath('data.reviewers.0.grade', 80)
            ->assertJsonPath('data.reviewers.0.can_grade', false);
    }

    public function test_direct_service_grade_is_blocked_before_all_weeks_are_checked(): void
    {
        $reviewer = $this->tutorReviewer();

        $this->expectException(AuthorizationException::class);

        app(DiaryReviewerService::class)->grade($reviewer, 80, $this->tutor);
    }

    public function test_grade_cannot_land_after_a_concurrent_return(): void
    {
        $this->checkAllWeeks();

        $reviewer = $this->tutorReviewer();

        // Another request returns the week after the reviewer was loaded.
        $this->diary->weeks()->orderBy('id')->firstOrFail()->update([
            'status' => DiaryWeekStatus::Draft->value,
        ]);

        try {
            app(DiaryReviewerService::class)->grade($reviewer, 90, $this->tutor);
            $this->fail('Ожидалось, что возвращённая неделя закроет оценку.');
        } catch (AuthorizationException) {
            // Expected: the gate is re-checked under the lock.
        }

        $this->assertNull($reviewer->fresh()->grade);
        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'grade.updated',
            'entity_id' => $reviewer->id,
        ]);
    }

    public function test_grade_is_blocked_after_publication(): void
    {
        $this->checkAllWeeks();

        $reviewer = $this->tutorReviewer();

        $this->actingAs($this->tutor)
            ->patchJson("/api/v1/diary-reviewers/{$reviewer->id}", ['grade' => 80])
            ->assertOk();

        $this->diary->update(['final_grade' => 80]);

        $this->actingAs($this->tutor)
            ->patchJson("/api/v1/diary-reviewers/{$reviewer->id}", ['grade' => 90])
            ->assertForbidden();

        $this->assertDatabaseHas('diary_reviewers', [
            'id' => $reviewer->id,
            'grade' => 80,
        ]);
    }
}
