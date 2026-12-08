<?php

declare(strict_types=1);

namespace Tests\Feature\Diary;

use App\Enums\DiaryWeekStatus;
use App\Http\Middleware\ResolveActiveRole;
use App\Models\Assignment;
use App\Models\Diary;
use App\Models\DiaryWeek;
use App\Models\Institution;
use App\Models\User;
use App\Services\Diaries\DiaryService;
use App\Services\Diaries\DiaryWeekService;
use App\Services\Diaries\SubmissionWindow;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class WeekReviewTest extends TestCase
{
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

        Storage::fake('local');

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
            $startsOn ?? CarbonImmutable::today()->subDays(3)->toDateString(),
            $endsOn ?? CarbonImmutable::today()->addDays(3)->toDateString(),
            $this->admin,
        );
    }

    private function submittedWeek(?Diary $diary = null): DiaryWeek
    {
        $diary ??= $this->diaryFor();
        $week = $diary->weeks()->firstOrFail();

        $week->update([
            'report_path' => 'diaries/'.$diary->id.'/weeks/'.$week->id.'/report/report.pdf',
            'status' => DiaryWeekStatus::Submitted->value,
        ]);

        return $week->refresh();
    }

    private function publishedDiary(): Diary
    {
        $diary = $this->diaryFor(
            CarbonImmutable::today()->subDays(14)->toDateString(),
            CarbonImmutable::today()->subDays(8)->toDateString(),
        );

        $diary->update(['final_grade' => 85]);

        return $diary->refresh();
    }

    public function test_tutor_checks_a_submitted_week(): void
    {
        $week = $this->submittedWeek();

        $this->actingAs($this->tutor)
            ->postJson("/api/v1/diary-weeks/{$week->id}/check", [
                'reviewer_comment' => 'Всё в порядке',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'checked')
            ->assertJsonPath('data.can_review', true);

        $week->refresh();

        $this->assertSame(DiaryWeekStatus::Checked, $week->status);
        $this->assertSame('Всё в порядке', $week->reviewer_comment);
        $this->assertDatabaseHas('audit_logs', ['action' => 'week.checked']);
    }

    public function test_combined_tutor_external_checks_only_in_the_staff_role(): void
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
            CarbonImmutable::today()->subDays(3)->toDateString(),
            CarbonImmutable::today()->addDays(3)->toDateString(),
            $this->admin,
        );

        $week = $this->submittedWeek($diary);

        $this->withSession([ResolveActiveRole::SESSION_KEY => 'external_reviewer'])
            ->actingAs($combined)
            ->postJson("/api/v1/diary-weeks/{$week->id}/check", [
                'reviewer_comment' => 'Не должно пройти',
            ])
            ->assertForbidden();

        $this->withSession([ResolveActiveRole::SESSION_KEY => 'teacher'])
            ->actingAs($combined)
            ->postJson("/api/v1/diary-weeks/{$week->id}/check", [
                'reviewer_comment' => 'Всё в порядке',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'checked');
    }

    public function test_staff_with_permission_checks_without_being_a_reviewer(): void
    {
        $week = $this->submittedWeek();

        $this->actingAs($this->admin)
            ->postJson("/api/v1/diary-weeks/{$week->id}/check")
            ->assertOk()
            ->assertJsonPath('data.status', 'checked');
    }

    public function test_external_reviewer_cannot_check_or_return(): void
    {
        $week = $this->submittedWeek();
        $external = $this->userWithRole('external_reviewer');

        $week->diary->reviewers()->create([
            'user_id' => $external->id,
        ]);

        $this->actingAs($external)
            ->postJson("/api/v1/diary-weeks/{$week->id}/check")
            ->assertForbidden();

        $this->actingAs($external)
            ->postJson("/api/v1/diary-weeks/{$week->id}/return", [
                'reviewer_comment' => 'Нужно исправить',
                'until' => CarbonImmutable::today()->addDays(3)->toDateString(),
            ])
            ->assertForbidden();

        $week->update(['status' => DiaryWeekStatus::Checked->value]);

        $this->actingAs($external)
            ->postJson("/api/v1/diary-weeks/{$week->id}/return", [
                'reviewer_comment' => 'Передумал',
                'until' => CarbonImmutable::today()->addDays(3)->toDateString(),
            ])
            ->assertForbidden();
    }

    public function test_dean_cannot_check(): void
    {
        $week = $this->submittedWeek();

        $this->actingAs($this->userWithRole('dean'))
            ->postJson("/api/v1/diary-weeks/{$week->id}/check")
            ->assertForbidden();
    }

    public function test_only_submitted_weeks_can_be_checked(): void
    {
        $week = $this->diaryFor()->weeks()->firstOrFail();

        $this->actingAs($this->tutor)
            ->postJson("/api/v1/diary-weeks/{$week->id}/check")
            ->assertForbidden();

        $week->update(['status' => DiaryWeekStatus::Checked->value]);

        $this->actingAs($this->tutor)
            ->postJson("/api/v1/diary-weeks/{$week->id}/check")
            ->assertForbidden();
    }

    public function test_return_requires_a_comment_and_deadline(): void
    {
        $week = $this->submittedWeek();

        $this->actingAs($this->tutor)
            ->postJson("/api/v1/diary-weeks/{$week->id}/return", [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['reviewer_comment', 'until']);
    }

    public function test_return_comment_is_limited_to_500_characters(): void
    {
        $until = CarbonImmutable::today()->addDays(7)->toDateString();

        $this->actingAs($this->tutor)
            ->postJson("/api/v1/diary-weeks/{$this->submittedWeek()->id}/return", [
                'reviewer_comment' => str_repeat('a', 500),
                'until' => $until,
            ])
            ->assertOk();

        $this->actingAs($this->tutor)
            ->postJson("/api/v1/diary-weeks/{$this->submittedWeek()->id}/return", [
                'reviewer_comment' => str_repeat('a', 501),
                'until' => $until,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('reviewer_comment');
    }

    public function test_check_comment_is_limited_to_500_characters(): void
    {
        $this->actingAs($this->tutor)
            ->postJson("/api/v1/diary-weeks/{$this->submittedWeek()->id}/check", [
                'reviewer_comment' => str_repeat('a', 500),
            ])
            ->assertOk();

        $this->actingAs($this->tutor)
            ->postJson("/api/v1/diary-weeks/{$this->submittedWeek()->id}/check", [
                'reviewer_comment' => str_repeat('a', 501),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('reviewer_comment');
    }

    public function test_service_rejects_a_return_comment_over_500_characters(): void
    {
        $this->expectException(ValidationException::class);

        app(DiaryWeekService::class)->returnWeek(
            $this->submittedWeek(),
            str_repeat('a', 501),
            CarbonImmutable::today()->addDays(7),
            $this->tutor,
        );
    }

    public function test_service_rejects_a_check_comment_over_500_characters(): void
    {
        $this->expectException(ValidationException::class);

        app(DiaryWeekService::class)->check(
            $this->submittedWeek(),
            str_repeat('a', 501),
            $this->tutor,
        );
    }

    public function test_return_deadline_is_practice_end_or_week_grace(): void
    {
        $week = $this->submittedWeek();
        $max = CarbonImmutable::today()->addDays(7)->toDateString();

        $this->actingAs($this->tutor)
            ->postJson("/api/v1/diary-weeks/{$week->id}/return", [
                'reviewer_comment' => 'Нужно исправить',
                'until' => CarbonImmutable::today()->addDays(8)->toDateString(),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('until');

        $this->actingAs($this->tutor)
            ->postJson("/api/v1/diary-weeks/{$week->id}/return", [
                'reviewer_comment' => 'Нужно исправить',
                'until' => $max,
            ])
            ->assertOk()
            ->assertJsonPath('data.submission_open_until', $max);
    }

    public function test_return_deadline_extends_to_the_practice_end_when_it_is_later(): void
    {
        $diary = $this->diaryFor(
            CarbonImmutable::today()->toDateString(),
            CarbonImmutable::today()->addDays(20)->toDateString(),
        );
        $week = $this->submittedWeek($diary);
        $max = CarbonImmutable::today()->addDays(21)->toDateString();

        $this->actingAs($this->tutor)
            ->postJson("/api/v1/diary-weeks/{$week->id}/return", [
                'reviewer_comment' => 'Нужно исправить',
                'until' => $max,
            ])
            ->assertOk()
            ->assertJsonPath('data.submission_open_until', $max);
    }

    public function test_return_reopens_the_week_for_the_student(): void
    {
        $diary = $this->diaryFor(
            CarbonImmutable::today()->subDays(14)->toDateString(),
            CarbonImmutable::today()->subDays(8)->toDateString(),
        );
        $week = $this->submittedWeek($diary);

        $until = CarbonImmutable::today()->addDays(7)->toDateString();

        $this->actingAs($this->tutor)
            ->postJson("/api/v1/diary-weeks/{$week->id}/return", [
                'reviewer_comment' => 'Не хватает приложения',
                'until' => $until,
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.submission_open_until', $until)
            ->assertJsonPath('data.is_open_for_submission', true);

        $week->refresh();

        $this->assertSame(DiaryWeekStatus::Draft, $week->status);
        $this->assertSame('Не хватает приложения', $week->reviewer_comment);
        $this->assertSame($until, $week->submission_open_until?->toDateString());
        $this->assertDatabaseHas('audit_logs', ['action' => 'week.returned']);

        $this->actingAs($this->student)
            ->postJson("/api/v1/diary-weeks/{$week->id}/submit")
            ->assertOk()
            ->assertJsonPath('data.status', 'submitted');
    }

    public function test_staff_reopens_a_checked_week(): void
    {
        $week = $this->submittedWeek();

        $this->actingAs($this->tutor)
            ->postJson("/api/v1/diary-weeks/{$week->id}/check")
            ->assertOk();

        $week->refresh();
        $this->assertSame(DiaryWeekStatus::Checked, $week->status);

        $until = CarbonImmutable::today()->addDays(5)->toDateString();

        $this->actingAs($this->admin)
            ->postJson("/api/v1/diary-weeks/{$week->id}/return", [
                'reviewer_comment' => 'Нашли ошибку после проверки',
                'until' => $until,
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.submission_open_until', $until);

        $week->refresh();

        $this->assertSame(DiaryWeekStatus::Draft, $week->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'week.reopened']);

        $this->actingAs($this->student)
            ->postJson("/api/v1/diary-weeks/{$week->id}/submit")
            ->assertOk()
            ->assertJsonPath('data.status', 'submitted');
    }

    public function test_tutor_reopens_a_checked_week(): void
    {
        $week = $this->submittedWeek();

        $this->actingAs($this->tutor)
            ->postJson("/api/v1/diary-weeks/{$week->id}/check")
            ->assertOk();

        $until = CarbonImmutable::today()->addDays(3)->toDateString();

        $this->actingAs($this->tutor)
            ->postJson("/api/v1/diary-weeks/{$week->id}/return", [
                'reviewer_comment' => 'Передумал, нужно исправить',
                'until' => $until,
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.submission_open_until', $until);

        $this->assertDatabaseHas('audit_logs', ['action' => 'week.reopened']);

        $this->actingAs($this->student)
            ->postJson("/api/v1/diary-weeks/{$week->id}/submit")
            ->assertOk()
            ->assertJsonPath('data.status', 'submitted');
    }

    public function test_published_diary_cannot_return_a_checked_week(): void
    {
        $diary = $this->publishedDiary();
        $week = $diary->weeks()->firstOrFail();
        $week->update(['status' => DiaryWeekStatus::Checked->value]);

        foreach ([$this->admin] as $actor) {
            $this->actingAs($actor)
                ->postJson("/api/v1/diary-weeks/{$week->id}/return", [
                    'reviewer_comment' => 'Нашли ошибку после публикации',
                    'until' => CarbonImmutable::today()->addDays(3)->toDateString(),
                ])
                ->assertForbidden();
        }

        $week->refresh();

        $this->assertSame(DiaryWeekStatus::Checked, $week->status);
        $this->assertSame(85.0, $diary->fresh()->final_grade);
    }

    public function test_published_diary_cannot_check_a_week(): void
    {
        $week = $this->submittedWeek($this->publishedDiary());

        $this->actingAs($this->tutor)
            ->postJson("/api/v1/diary-weeks/{$week->id}/check", [
                'reviewer_comment' => 'Всё в порядке',
            ])
            ->assertForbidden();

        $this->actingAs($this->tutor)
            ->getJson("/api/v1/diaries/{$week->diary_id}")
            ->assertOk()
            ->assertJsonPath('data.weeks.0.can_review', false)
            ->assertJsonPath('data.weeks.0.can_return', false);

        $this->assertSame(DiaryWeekStatus::Submitted, $week->fresh()->status);
    }

    public function test_published_diary_cannot_open_submission(): void
    {
        $week = $this->publishedDiary()->weeks()->firstOrFail();

        $this->assertTrue(SubmissionWindow::canBeOpened($week));

        $this->actingAs($this->admin)
            ->postJson("/api/v1/diary-weeks/{$week->id}/open-submission", [
                'until' => CarbonImmutable::today()->addDays(3)->toDateString(),
            ])
            ->assertForbidden();

        $this->assertNull($week->fresh()->submission_open_until);
    }

    public function test_unpublished_diary_still_allows_reopening_a_checked_week(): void
    {
        $diary = $this->diaryFor(
            CarbonImmutable::today()->subDays(14)->toDateString(),
            CarbonImmutable::today()->subDays(8)->toDateString(),
        );
        $week = $this->submittedWeek($diary);

        $this->actingAs($this->tutor)
            ->postJson("/api/v1/diary-weeks/{$week->id}/check")
            ->assertOk();

        $this->actingAs($this->admin)
            ->postJson("/api/v1/diary-weeks/{$week->id}/return", [
                'reviewer_comment' => 'Нашли ошибку после проверки',
                'until' => CarbonImmutable::today()->addDays(3)->toDateString(),
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'draft');

        $this->assertNull($diary->fresh()->final_grade);
    }

    public function test_explanation_routes_are_gone(): void
    {
        $week = $this->submittedWeek();

        $this->actingAs($this->admin)
            ->postJson("/api/v1/diary-weeks/{$week->id}/explanation")
            ->assertNotFound();

        $this->actingAs($this->admin)
            ->deleteJson("/api/v1/diary-weeks/{$week->id}/explanation")
            ->assertNotFound();

        $this->actingAs($this->admin)
            ->getJson("/api/v1/diary-weeks/{$week->id}/explanation/download")
            ->assertNotFound();
    }

    public function test_can_review_reflects_check_and_return_only(): void
    {
        $week = $this->submittedWeek();
        $external = $this->userWithRole('external_reviewer');

        $week->diary->reviewers()->create([
            'user_id' => $external->id,
        ]);

        $path = "/api/v1/diaries/{$week->diary_id}";
        $returnMax = CarbonImmutable::today()->addDays(7)->toDateString();

        foreach ([$this->tutor, $this->admin] as $actor) {
            $this->actingAs($actor)
                ->getJson($path)
                ->assertOk()
                ->assertJsonPath('data.weeks.0.can_review', true)
                ->assertJsonPath('data.weeks.0.can_return', true)
                ->assertJsonPath('data.weeks.0.return_until_max', $returnMax);
        }

        foreach ([$this->student, $external] as $actor) {
            $this->actingAs($actor)
                ->getJson($path)
                ->assertOk()
                ->assertJsonPath('data.weeks.0.can_review', false)
                ->assertJsonPath('data.weeks.0.can_return', false);
        }

        // A checked week is no longer checkable, so can_review must come from
        // the returnWeek branch: this is the reopened-week case from spec 087.
        $week->update(['status' => DiaryWeekStatus::Checked->value]);

        foreach ([$this->tutor, $this->admin] as $actor) {
            $this->actingAs($actor)
                ->getJson($path)
                ->assertOk()
                ->assertJsonPath('data.weeks.0.can_review', true)
                ->assertJsonPath('data.weeks.0.can_return', true);
        }

        foreach ([$this->student, $external] as $actor) {
            $this->actingAs($actor)
                ->getJson($path)
                ->assertOk()
                ->assertJsonPath('data.weeks.0.can_review', false)
                ->assertJsonPath('data.weeks.0.can_return', false);
        }
    }
}
