<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use App\Enums\DiaryWeekStatus;
use App\Models\Assignment;
use App\Models\Diary;
use App\Models\Institution;
use App\Models\Order;
use App\Models\User;
use App\Services\Diaries\DiaryService;
use App\Services\Diaries\DiaryWeekService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class DiaryTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    private User $admin;

    private Institution $institution;

    private User $tutor;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $this->admin = $this->userWithRole('admin');
        $this->institution = Institution::factory()->create();
        $this->tutor = $this->userWithRole('teacher');
        $this->student = $this->userWithRole('student');
    }

    private function diaryFor(
        User $student,
        string $startsOn = '2026-01-19',
        string $endsOn = '2026-02-01',
        ?User $tutor = null,
    ): Diary {
        $assignment = Assignment::factory()->create([
            'student_id' => $student->id,
            'institution_id' => $this->institution->id,
            'tutor_id' => ($tutor ?? $this->tutor)->id,
        ]);

        return app(DiaryService::class)->createForAssignment(
            $assignment,
            $startsOn,
            $endsOn,
            $this->admin,
        );
    }

    public function test_index_returns_weeks_with_derived_bounds(): void
    {
        $diary = $this->diaryFor($this->student);

        $this->actingAs($this->admin)
            ->getJson('/api/v1/diaries')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'draft')
            ->assertJsonPath('data.0.weeks.0.starts_on', '2026-01-19')
            ->assertJsonPath('data.0.weeks.0.ends_on', '2026-01-25')
            ->assertJsonPath('data.0.weeks.1.starts_on', '2026-01-26')
            ->assertJsonPath('data.0.weeks.1.ends_on', '2026-02-01')
            ->assertJsonPath('data.0.reviewers.0.user.id', $this->tutor->id)
            ->assertJsonPath('data.0.assignment.student.id', $this->student->id);

        $this->assertSame('2026-01-19', $diary->starts_on->toDateString());
    }

    public function test_student_sees_only_own_diary(): void
    {
        $own = $this->diaryFor($this->student);
        $this->diaryFor($this->userWithRole('student'));

        $this->actingAs($this->student)
            ->getJson('/api/v1/diaries')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $own->id);
    }

    public function test_teacher_sees_only_reviewed_diaries(): void
    {
        $otherTutor = $this->userWithRole('teacher');

        $own = $this->diaryFor($this->student);
        $this->diaryFor($this->userWithRole('student'), tutor: $otherTutor);

        $this->actingAs($this->tutor)
            ->getJson('/api/v1/diaries')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $own->id);
    }

    public function test_global_staff_sees_all_diaries(): void
    {
        $this->diaryFor($this->student);
        $this->diaryFor($this->userWithRole('student'));

        $this->actingAs($this->userWithRole('umo'))
            ->getJson('/api/v1/diaries')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_student_cannot_open_someone_elses_diary(): void
    {
        $diary = $this->diaryFor($this->student);
        $stranger = $this->userWithRole('student');

        $this->actingAs($stranger)
            ->getJson("/api/v1/diaries/{$diary->id}")
            ->assertForbidden();
    }

    public function test_update_dates_regenerates_weeks(): void
    {
        $diary = $this->diaryFor($this->student);

        $this->actingAs($this->userWithRole('umo'))
            ->patchJson("/api/v1/diaries/{$diary->id}", [
                'starts_on' => '2026-01-19',
                'ends_on' => '2026-02-02',
            ])
            ->assertOk()
            ->assertJsonPath('data.ends_on', '2026-02-02')
            ->assertJsonCount(3, 'data.weeks')
            ->assertJsonPath('data.weeks.2.ends_on', '2026-02-02');

        $this->assertDatabaseCount('diary_weeks', 3);
    }

    public function test_dates_after_submission_require_an_admin(): void
    {
        $diary = $this->diaryFor($this->student);
        $diary->weeks()->update(['status' => DiaryWeekStatus::Submitted->value]);

        $this->actingAs($this->userWithRole('umo'))
            ->patchJson("/api/v1/diaries/{$diary->id}", [
                'starts_on' => '2026-01-19',
                'ends_on' => '2026-02-02',
            ])
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->patchJson("/api/v1/diaries/{$diary->id}", [
                'starts_on' => '2026-01-19',
                'ends_on' => '2026-02-02',
            ])
            ->assertOk();
    }

    public function test_published_diary_dates_cannot_be_changed(): void
    {
        $diary = $this->diaryFor($this->student);
        $diary->update(['final_grade' => 85]);

        foreach ([$this->userWithRole('umo'), $this->admin] as $actor) {
            $this->actingAs($actor)
                ->patchJson("/api/v1/diaries/{$diary->id}", [
                    'starts_on' => '2026-01-19',
                    'ends_on' => '2026-02-02',
                ])
                ->assertForbidden();
        }

        $diary->refresh();

        $this->assertSame('2026-01-19', $diary->starts_on->toDateString());
        $this->assertSame('2026-02-01', $diary->ends_on->toDateString());
        $this->assertSame(85.0, $diary->final_grade);
    }

    public function test_diary_service_rejects_date_changes_after_publication(): void
    {
        $diary = $this->diaryFor($this->student);
        $diary->update(['final_grade' => 85]);

        try {
            app(DiaryService::class)->updateDates($diary, '2026-01-19', '2026-02-02', $this->admin);
            $this->fail('Ожидалось исключение ValidationException.');
        } catch (ValidationException $exception) {
            $this->assertContains(
                'Нельзя менять даты после публикации итога.',
                $exception->validator->errors()->get('diary'),
            );
        }

        $diary->refresh();

        $this->assertSame('2026-02-01', $diary->ends_on->toDateString());
        $this->assertSame(85.0, $diary->final_grade);
    }

    public function test_unpublished_diary_dates_can_still_be_changed(): void
    {
        $diary = $this->diaryFor($this->student);

        $this->actingAs($this->userWithRole('umo'))
            ->patchJson("/api/v1/diaries/{$diary->id}", [
                'starts_on' => '2026-01-19',
                'ends_on' => '2026-02-02',
            ])
            ->assertOk()
            ->assertJsonPath('data.ends_on', '2026-02-02');

        $this->assertSame('2026-02-02', $diary->fresh()->ends_on->toDateString());
    }

    public function test_shortening_cannot_drop_a_submitted_week(): void
    {
        $diary = $this->diaryFor($this->student);

        $diary->weeks()->where('number', 2)->update(['status' => DiaryWeekStatus::Submitted->value]);

        $this->actingAs($this->admin)
            ->patchJson("/api/v1/diaries/{$diary->id}", [
                'starts_on' => '2026-01-19',
                'ends_on' => '2026-01-25',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('ends_on');
    }

    public function test_blocked_shortening_keeps_the_original_dates(): void
    {
        $diary = $this->diaryFor($this->student);
        $diary->weeks()->where('number', 2)->update(['status' => DiaryWeekStatus::Submitted->value]);

        $this->actingAs($this->admin)
            ->patchJson("/api/v1/diaries/{$diary->id}", [
                'starts_on' => '2026-01-19',
                'ends_on' => '2026-01-25',
            ])
            ->assertStatus(422);

        $diary->refresh();

        $this->assertSame('2026-02-01', $diary->ends_on->toDateString());
        $this->assertSame(2, $diary->weeks()->count());
    }

    public function test_shortening_the_period_deletes_trailing_week_files(): void
    {
        Storage::fake('local');

        $diary = $this->diaryFor($this->student);
        $first = $diary->weeks->firstWhere('number', 1);
        $second = $diary->weeks->firstWhere('number', 2);

        $service = app(DiaryWeekService::class);
        $service->uploadReport($first, UploadedFile::fake()->create('first.pdf', 20, 'application/pdf'), $this->student);
        $service->uploadReport($second, UploadedFile::fake()->create('second.pdf', 20, 'application/pdf'), $this->student);

        $firstPath = $first->refresh()->report_path;
        $secondPath = $second->refresh()->report_path;

        Storage::disk('local')->assertExists($firstPath);
        Storage::disk('local')->assertExists($secondPath);

        $this->actingAs($this->admin)
            ->patchJson("/api/v1/diaries/{$diary->id}", [
                'starts_on' => '2026-01-19',
                'ends_on' => '2026-01-25',
            ])
            ->assertOk()
            ->assertJsonCount(1, 'data.weeks');

        $this->assertDatabaseCount('diary_weeks', 1);
        Storage::disk('local')->assertMissing($secondPath);
        Storage::disk('local')->assertExists($firstPath);
        $this->assertSame($firstPath, $first->fresh()->report_path);
    }

    public function test_deleting_an_assignment_removes_its_diary(): void
    {
        $diary = $this->diaryFor($this->student);

        $this->actingAs($this->admin)
            ->deleteJson("/api/v1/assignments/{$diary->assignment_id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('diaries', ['id' => $diary->id]);
        $this->assertDatabaseCount('diary_weeks', 0);
        $this->assertDatabaseCount('diary_reviewers', 0);
        $this->assertDatabaseHas('audit_logs', ['action' => 'diary.deleted']);

        $this->actingAs($this->admin)
            ->getJson('/api/v1/diaries')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_trashed_assignment_diary_is_not_shown(): void
    {
        $diary = $this->diaryFor($this->student);

        // Simulate legacy orphan data: the diary exists, the assignment is trashed.
        $diary->assignment->delete();

        $this->actingAs($this->admin)
            ->getJson('/api/v1/diaries')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->actingAs($this->admin)
            ->getJson("/api/v1/diaries/{$diary->id}")
            ->assertNotFound();
    }

    public function test_diary_cannot_be_created_twice(): void
    {
        $diary = $this->diaryFor($this->student);

        $this->expectException(ValidationException::class);

        app(DiaryService::class)->createForAssignment(
            $diary->assignment,
            '2026-01-19',
            '2026-02-01',
            $this->admin,
        );
    }

    public function test_diaries_can_be_filtered_by_order(): void
    {
        $this->diaryFor($this->student);

        $otherOrder = Order::factory()->create();
        $otherAssignment = Assignment::factory()->create([
            'order_id' => $otherOrder->id,
            'student_id' => $this->userWithRole('student')->id,
            'institution_id' => $this->institution->id,
            'tutor_id' => $this->tutor->id,
        ]);

        app(DiaryService::class)->createForAssignment(
            $otherAssignment,
            '2026-01-19',
            '2026-02-01',
            $this->admin,
        );

        $this->actingAs($this->admin)
            ->getJson("/api/v1/diaries?filter[order_id]={$otherOrder->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.assignment.order.id', $otherOrder->id);
    }

    public function test_status_is_checked_when_all_weeks_are_checked(): void
    {
        $diary = $this->diaryFor($this->student);
        $diary->weeks()->update(['status' => DiaryWeekStatus::Checked->value]);

        $this->actingAs($this->admin)
            ->getJson("/api/v1/diaries/{$diary->id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'checked');
    }

    public function test_final_grade_makes_the_diary_graded(): void
    {
        $diary = $this->diaryFor($this->student);
        $diary->update(['final_grade' => 4.5]);

        $this->actingAs($this->admin)
            ->getJson("/api/v1/diaries/{$diary->id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'graded')
            ->assertJsonPath('data.final_grade', 4.5);
    }
}
