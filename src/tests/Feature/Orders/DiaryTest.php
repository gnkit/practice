<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use App\Enums\DiaryWeekStatus;
use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Diary;
use App\Models\Institution;
use App\Models\Order;
use App\Models\User;
use App\Services\Diaries\DiaryPeriodCorrectionService;
use App\Services\Diaries\DiaryService;
use App\Support\DiaryStatus;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        ?Institution $institution = null,
    ): Diary {
        $assignment = Assignment::factory()->create([
            'student_id' => $student->id,
            'institution_id' => ($institution ?? $this->institution)->id,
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

    public function test_index_sorts_by_period_when_requested(): void
    {
        $later = $this->diaryFor($this->student, '2026-03-02', '2026-03-15');
        $earlier = $this->diaryFor($this->userWithRole('student'), '2026-01-05', '2026-01-18');

        $this->actingAs($this->admin)
            ->getJson('/api/v1/diaries?sort=ends_on')
            ->assertOk()
            ->assertJsonPath('data.0.id', $earlier->id)
            ->assertJsonPath('data.1.id', $later->id);

        $this->actingAs($this->admin)
            ->getJson('/api/v1/diaries?sort=-ends_on')
            ->assertOk()
            ->assertJsonPath('data.0.id', $later->id)
            ->assertJsonPath('data.1.id', $earlier->id);

        // Unknown columns fall back to the default newest-first order.
        $this->actingAs($this->admin)
            ->getJson('/api/v1/diaries?sort=undefined_column')
            ->assertOk()
            ->assertJsonPath('data.0.id', $earlier->id);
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

        $this->actingAs($this->admin)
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

        $this->actingAs($this->admin)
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

        $manager = $this->userWithPermissions(['diaries.view', 'diaries.manage']);

        $this->actingAs($manager)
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

        foreach ([$this->admin] as $actor) {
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

        $this->actingAs($this->admin)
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
            ->assertJsonPath('code', 'period_week_has_data');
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

    public function test_shortening_cannot_drop_a_week_with_file(): void
    {
        Storage::fake('local');

        $diary = $this->diaryFor($this->student);
        $first = $diary->weeks->firstWhere('number', 1);
        $second = $diary->weeks->firstWhere('number', 2);
        $firstPath = "diaries/{$diary->id}/weeks/{$first->id}/report/first.pdf";
        $secondPath = "diaries/{$diary->id}/weeks/{$second->id}/report/second.pdf";

        Storage::disk('local')->put($firstPath, 'first report');
        Storage::disk('local')->put($secondPath, 'second report');
        $first->update(['report_path' => $firstPath]);
        $second->update(['report_path' => $secondPath]);

        $this->actingAs($this->admin)
            ->patchJson("/api/v1/diaries/{$diary->id}", [
                'starts_on' => '2026-01-19',
                'ends_on' => '2026-01-25',
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'period_week_has_data');

        $this->assertDatabaseCount('diary_weeks', 2);
        Storage::disk('local')->assertExists($firstPath);
        Storage::disk('local')->assertExists($secondPath);
    }

    public function test_trailing_draft_week_with_comment_blocks_shortening(): void
    {
        $diary = $this->diaryFor($this->student);
        $diary->weeks()->where('number', 2)->update(['student_comment' => 'Не удалять']);

        $this->actingAs($this->admin)
            ->patchJson("/api/v1/diaries/{$diary->id}", [
                'starts_on' => '2026-01-19',
                'ends_on' => '2026-01-25',
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'period_week_has_data');

        $this->assertSame(2, $diary->weeks()->count());
        $this->assertDatabaseHas('diary_weeks', [
            'diary_id' => $diary->id,
            'number' => 2,
            'student_comment' => 'Не удалять',
        ]);
    }

    public function test_admin_can_shorten_only_empty_trailing_drafts_after_activity(): void
    {
        $diary = $this->diaryFor($this->student, '2026-01-19', '2026-02-02');
        $diary->weeks()->where('number', 1)->update(['status' => DiaryWeekStatus::Submitted->value]);

        $this->actingAs($this->admin)
            ->patchJson("/api/v1/diaries/{$diary->id}", [
                'starts_on' => '2026-01-19',
                'ends_on' => '2026-01-25',
            ])
            ->assertOk()
            ->assertJsonCount(1, 'data.weeks')
            ->assertJsonPath('data.weeks.0.ends_on', '2026-01-25');

        $this->assertDatabaseCount('diary_weeks', 1);
    }

    public function test_boundary_trim_writes_week_deleted_with_a_snapshot(): void
    {
        $diary = $this->diaryFor($this->student);
        $diary->weeks()->where('number', 1)->update([
            'status' => DiaryWeekStatus::Submitted->value,
        ]);

        $removed = $diary->weeks()->where('number', 2)->firstOrFail();

        $this->actingAs($this->admin)
            ->patchJson("/api/v1/diaries/{$diary->id}", [
                'starts_on' => '2026-01-19',
                'ends_on' => '2026-01-25',
            ])
            ->assertOk();

        $log = AuditLog::query()
            ->where('action', 'week.deleted')
            ->where('entity_id', $removed->id)
            ->firstOrFail();

        $this->assertSame('boundary_edit', $log->after['source']);
        $this->assertSame(2, $log->before['number']);
        $this->assertSame('2026-01-26', $log->before['starts_on']);
        $this->assertSame('2026-02-01', $log->before['ends_on']);
        $this->assertSame('draft', $log->before['status']);
        $this->assertNull($log->before['report_path']);
        $this->assertNull($log->before['student_comment']);
        $this->assertNull($log->before['reviewer_comment']);
        $this->assertNull($log->before['submission_open_until']);
        $this->assertNull($log->before['submitted_at']);
        $this->assertNull($log->before['checked_at']);
        $this->assertSame([], $log->before['confirmations']);
    }

    public function test_draft_rebuild_audits_every_removed_trailing_week(): void
    {
        $diary = $this->diaryFor($this->student, '2026-01-19', '2026-02-02');
        $removedIds = $diary->weeks()
            ->where('number', '>', 1)
            ->orderBy('number')
            ->pluck('id')
            ->all();

        $this->actingAs($this->admin)
            ->patchJson("/api/v1/diaries/{$diary->id}", [
                'starts_on' => '2026-01-19',
                'ends_on' => '2026-01-25',
            ])
            ->assertOk()
            ->assertJsonCount(1, 'data.weeks');

        $logs = AuditLog::query()
            ->where('action', 'week.deleted')
            ->whereIn('entity_id', $removedIds)
            ->orderBy('entity_id')
            ->get();

        $this->assertCount(2, $logs);
        $this->assertSame(
            ['boundary_edit'],
            $logs->map(static fn (AuditLog $log): string => $log->after['source'])
                ->unique()
                ->values()
                ->all(),
        );
        $this->assertSame(
            [2, 3],
            $logs->map(static fn (AuditLog $log): int => (int) $log->before['number'])->all(),
        );
    }

    public function test_admin_extension_appends_weeks_without_moving_existing_dates(): void
    {
        $diary = $this->diaryFor($this->student);
        $diary->weeks()->where('number', 1)->update(['status' => DiaryWeekStatus::Submitted->value]);

        $this->actingAs($this->admin)
            ->patchJson("/api/v1/diaries/{$diary->id}", [
                'starts_on' => '2026-01-19',
                'ends_on' => '2026-02-15',
            ])
            ->assertOk()
            ->assertJsonCount(4, 'data.weeks')
            ->assertJsonPath('data.weeks.0.ends_on', '2026-01-25')
            ->assertJsonPath('data.weeks.1.ends_on', '2026-02-01')
            ->assertJsonPath('data.weeks.2.starts_on', '2026-02-02')
            ->assertJsonPath('data.weeks.2.ends_on', '2026-02-08')
            ->assertJsonPath('data.weeks.3.starts_on', '2026-02-09')
            ->assertJsonPath('data.weeks.3.ends_on', '2026-02-15');

        $this->assertDatabaseHas('diary_weeks', [
            'diary_id' => $diary->id,
            'number' => 1,
            'status' => DiaryWeekStatus::Submitted->value,
            'starts_on' => '2026-01-19',
            'ends_on' => '2026-01-25',
        ]);
    }

    public function test_admin_cannot_shift_the_start_after_activity(): void
    {
        $diary = $this->diaryFor($this->student);
        $diary->weeks()->where('number', 1)->update(['status' => DiaryWeekStatus::Submitted->value]);

        $this->actingAs($this->admin)
            ->patchJson("/api/v1/diaries/{$diary->id}", [
                'starts_on' => '2026-01-20',
                'ends_on' => '2026-02-02',
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'period_start_locked');

        $this->assertSame('2026-01-19', $diary->fresh()->starts_on->toDateString());
    }

    public function test_activity_locks_the_period_for_a_scoped_non_admin(): void
    {
        $department = Department::factory()->create();
        $student = $this->userWithRole('student', ['department_id' => $department->id]);
        $manager = $this->userWithPermissions(
            ['diaries.view', 'diaries.manage'],
            ['department_id' => $department->id],
        );

        $diary = $this->diaryFor($student);
        $diary->weeks()->where('number', 1)->update(['status' => DiaryWeekStatus::Submitted->value]);

        $this->actingAs($manager)
            ->patchJson("/api/v1/diaries/{$diary->id}", [
                'starts_on' => '2026-01-19',
                'ends_on' => '2026-02-08',
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'period_locked');

        $this->actingAs($manager)
            ->getJson("/api/v1/diaries/{$diary->id}")
            ->assertOk()
            ->assertJsonPath('data.is_period_locked', true)
            ->assertJsonPath('data.can_correct_period', false)
            ->assertJsonPath('data.can_update_dates', false);

        $this->actingAs($this->admin)
            ->getJson("/api/v1/diaries/{$diary->id}")
            ->assertOk()
            ->assertJsonPath('data.is_period_locked', true)
            ->assertJsonPath('data.can_correct_period', true)
            ->assertJsonPath('data.can_update_dates', true);

        $this->assertSame('2026-02-01', $diary->fresh()->ends_on->toDateString());
        $this->assertSame(2, $diary->weeks()->count());
    }

    public function test_student_comment_counts_as_activity_and_locks_the_period(): void
    {
        $department = Department::factory()->create();
        $student = $this->userWithRole('student', ['department_id' => $department->id]);
        $manager = $this->userWithPermissions(
            ['diaries.view', 'diaries.manage'],
            ['department_id' => $department->id],
        );

        $diary = $this->diaryFor($student);
        $diary->weeks()->where('number', 1)->update(['student_comment' => 'Первый комментарий']);

        $this->actingAs($manager)
            ->patchJson("/api/v1/diaries/{$diary->id}", [
                'starts_on' => '2026-01-19',
                'ends_on' => '2026-02-08',
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'period_locked');

        $this->actingAs($manager)
            ->getJson("/api/v1/diaries/{$diary->id}")
            ->assertOk()
            ->assertJsonPath('data.is_period_locked', true)
            ->assertJsonPath('data.can_update_dates', false);

        $this->assertSame('2026-01-19', $diary->fresh()->starts_on->toDateString());
        $this->assertSame('2026-02-01', $diary->fresh()->ends_on->toDateString());
        $this->assertDatabaseHas('diary_weeks', [
            'diary_id' => $diary->id,
            'number' => 1,
            'starts_on' => '2026-01-19',
            'ends_on' => '2026-01-25',
        ]);
    }

    public function test_opened_submission_window_counts_as_activity(): void
    {
        $department = Department::factory()->create();
        $student = $this->userWithRole('student', ['department_id' => $department->id]);
        $manager = $this->userWithPermissions(
            ['diaries.view', 'diaries.manage'],
            ['department_id' => $department->id],
        );

        $diary = $this->diaryFor($student);
        $diary->weeks()->where('number', 1)->update(['submission_open_until' => '2026-01-27']);

        $this->actingAs($manager)
            ->patchJson("/api/v1/diaries/{$diary->id}", [
                'starts_on' => '2026-01-19',
                'ends_on' => '2026-02-08',
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'period_locked');

        $this->assertSame('2026-02-01', $diary->fresh()->ends_on->toDateString());
    }

    public function test_scoped_manage_past_staff_can_extend_and_trim_after_activity(): void
    {
        $department = Department::factory()->create();
        $student = $this->userWithRole('student', ['department_id' => $department->id]);
        $manager = $this->userWithPermissions(
            ['diaries.view', 'diaries.manage', 'diaries.manage_past_submission'],
            ['department_id' => $department->id],
        );

        $diary = $this->diaryFor($student);
        $diary->weeks()->where('number', 1)->update(['status' => DiaryWeekStatus::Submitted->value]);

        $this->actingAs($manager)
            ->getJson("/api/v1/diaries/{$diary->id}")
            ->assertOk()
            ->assertJsonPath('data.can_update_dates', true);

        $this->actingAs($manager)
            ->patchJson("/api/v1/diaries/{$diary->id}", [
                'starts_on' => '2026-01-19',
                'ends_on' => '2026-02-08',
            ])
            ->assertOk()
            ->assertJsonPath('data.ends_on', '2026-02-08')
            ->assertJsonCount(3, 'data.weeks');

        $this->actingAs($manager)
            ->patchJson("/api/v1/diaries/{$diary->id}", [
                'starts_on' => '2026-01-19',
                'ends_on' => '2026-01-25',
            ])
            ->assertOk()
            ->assertJsonPath('data.ends_on', '2026-01-25')
            ->assertJsonCount(1, 'data.weeks');
    }

    public function test_boundary_cut_through_a_week_returns_a_specific_error(): void
    {
        $diary = $this->diaryFor($this->student);
        $diary->weeks()->where('number', 1)->update(['status' => DiaryWeekStatus::Submitted->value]);

        $this->actingAs($this->admin)
            ->patchJson("/api/v1/diaries/{$diary->id}", [
                'starts_on' => '2026-01-19',
                'ends_on' => '2026-01-24',
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'period_boundary_required');
    }

    public function test_admin_can_trim_empty_tail_after_period_correction(): void
    {
        $diary = $this->diaryFor($this->student);
        $diary->weeks()->where('number', 1)->update(['status' => DiaryWeekStatus::Submitted->value]);

        $weeks = $diary->weeks()->orderBy('number')->get();

        app(DiaryPeriodCorrectionService::class)->correct($diary, [
            'weeks' => [
                [
                    'id' => $weeks[0]->id,
                    'starts_on' => '2026-01-20',
                    'ends_on' => '2026-01-26',
                ],
                [
                    'id' => $weeks[1]->id,
                    'starts_on' => '2026-01-27',
                    'ends_on' => '2026-02-02',
                ],
            ],
        ], $this->admin);

        $this->actingAs($this->admin)
            ->patchJson("/api/v1/diaries/{$diary->id}", [
                'starts_on' => '2026-01-20',
                'ends_on' => '2026-01-26',
            ])
            ->assertOk()
            ->assertJsonCount(1, 'data.weeks')
            ->assertJsonPath('data.ends_on', '2026-01-26');
    }

    public function test_period_update_without_activity_shifts_drafts(): void
    {
        $diary = $this->diaryFor($this->student);

        $this->actingAs($this->admin)
            ->patchJson("/api/v1/diaries/{$diary->id}", [
                'starts_on' => '2026-01-26',
                'ends_on' => '2026-02-08',
            ])
            ->assertOk()
            ->assertJsonCount(2, 'data.weeks')
            ->assertJsonPath('data.weeks.0.starts_on', '2026-01-26')
            ->assertJsonPath('data.weeks.0.ends_on', '2026-02-01')
            ->assertJsonPath('data.weeks.1.starts_on', '2026-02-02')
            ->assertJsonPath('data.weeks.1.ends_on', '2026-02-08');

        $this->assertDatabaseHas('diary_weeks', [
            'diary_id' => $diary->id,
            'number' => 1,
            'starts_on' => '2026-01-26',
            'ends_on' => '2026-02-01',
        ]);
    }

    public function test_student_comment_blocks_shifting_the_period(): void
    {
        $diary = $this->diaryFor($this->student);
        $diary->weeks()->where('number', 1)->update(['student_comment' => 'Комментарий']);

        $this->actingAs($this->admin)
            ->patchJson("/api/v1/diaries/{$diary->id}", [
                'starts_on' => '2026-01-26',
                'ends_on' => '2026-02-08',
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'period_start_locked');

        $this->assertSame('2026-01-19', $diary->fresh()->starts_on->toDateString());
        $this->assertDatabaseHas('diary_weeks', [
            'diary_id' => $diary->id,
            'number' => 1,
            'student_comment' => 'Комментарий',
            'starts_on' => '2026-01-19',
        ]);
    }

    public function test_week_resource_returns_persisted_dates_not_derived_ones(): void
    {
        $diary = $this->diaryFor($this->student);
        $week = $diary->weeks()->firstOrFail();

        $week->update([
            'starts_on' => '2026-01-20',
            'ends_on' => '2026-01-22',
        ]);

        $this->actingAs($this->admin)
            ->getJson("/api/v1/diaries/{$diary->id}")
            ->assertOk()
            ->assertJsonPath('data.weeks.0.starts_on', '2026-01-20')
            ->assertJsonPath('data.weeks.0.ends_on', '2026-01-22');
    }

    public function test_creating_a_diary_persists_week_dates(): void
    {
        $diary = $this->diaryFor($this->student);

        $this->assertDatabaseHas('diary_weeks', [
            'diary_id' => $diary->id,
            'number' => 1,
            'starts_on' => '2026-01-19',
            'ends_on' => '2026-01-25',
        ]);
        $this->assertDatabaseHas('diary_weeks', [
            'diary_id' => $diary->id,
            'number' => 2,
            'starts_on' => '2026-01-26',
            'ends_on' => '2026-02-01',
        ]);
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

    public function test_diaries_can_be_filtered_by_institution_and_tutor(): void
    {
        $otherInstitution = Institution::factory()->create();
        $otherTutor = $this->userWithRole('teacher');

        $first = $this->diaryFor($this->student);
        $second = $this->diaryFor(
            $this->userWithRole('student'),
            tutor: $otherTutor,
            institution: $otherInstitution,
        );

        $this->actingAs($this->admin)
            ->getJson("/api/v1/diaries?filter[institution_id]={$this->institution->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $first->id);

        $this->actingAs($this->admin)
            ->getJson("/api/v1/diaries?filter[tutor_id]={$this->tutor->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $first->id);

        $this->actingAs($this->admin)
            ->getJson("/api/v1/diaries?filter[institution_id]={$otherInstitution->id}&filter[tutor_id]={$otherTutor->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $second->id);

        $this->actingAs($this->admin)
            ->getJson('/api/v1/diaries?filter[institution_id]=999999')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->actingAs($this->admin)
            ->getJson('/api/v1/diaries?filter[tutor_id]=999999')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_status_filter_matches_the_derived_status_for_each_status(): void
    {
        $empty = $this->emptyDiaryFor($this->userWithRole('student'));

        $inProgress = $this->diaryFor($this->userWithRole('student'));
        $inProgress->weeks()->where('number', 1)->update([
            'status' => DiaryWeekStatus::Submitted->value,
        ]);

        $submitted = $this->diaryFor($this->userWithRole('student'));
        $submitted->weeks()->update(['status' => DiaryWeekStatus::Submitted->value]);

        $checked = $this->diaryFor($this->userWithRole('student'));
        $checked->weeks()->update(['status' => DiaryWeekStatus::Checked->value]);

        $graded = $this->diaryFor($this->userWithRole('student'));
        $graded->update(['final_grade' => 85]);

        /** @var list<Diary> $diaries */
        $diaries = [$empty, $inProgress, $submitted, $checked, $graded];
        $statuses = [
            DiaryStatus::DRAFT,
            DiaryStatus::IN_PROGRESS,
            DiaryStatus::SUBMITTED,
            DiaryStatus::CHECKED,
            DiaryStatus::GRADED,
        ];

        foreach ($statuses as $status) {
            $expected = collect($diaries)
                ->filter(fn (Diary $diary): bool => DiaryStatus::for($diary->load('weeks')) === $status)
                ->pluck('id')
                ->sort()
                ->values()
                ->all();

            $this->assertNotSame([], $expected, "Test data must cover {$status}.");

            $actual = collect(
                $this->actingAs($this->admin)
                    ->getJson("/api/v1/diaries?filter[status]={$status}")
                    ->assertOk()
                    ->json('data'),
            )
                ->pluck('id')
                ->sort()
                ->values()
                ->all();

            $this->assertSame($expected, $actual, "SQL filter differs from DiaryStatus::for for {$status}.");
        }

        $this->actingAs($this->admin)
            ->getJson('/api/v1/diaries?filter[status]=unknown')
            ->assertStatus(422)
            ->assertJsonValidationErrors('filter.status');
    }

    private function emptyDiaryFor(User $student): Diary
    {
        $assignment = Assignment::factory()->create([
            'student_id' => $student->id,
            'institution_id' => $this->institution->id,
            'tutor_id' => $this->tutor->id,
        ]);

        return Diary::factory()->create([
            'assignment_id' => $assignment->id,
            'starts_on' => '2026-03-02',
            'ends_on' => '2026-03-15',
        ]);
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

    public function test_pending_reviewer_names_are_staff_only_and_count_is_always_returned(): void
    {
        $diary = $this->diaryFor($this->student);
        $external = $this->userWithRole('external_reviewer');
        $diary->reviewers()->create(['user_id' => $external->id]);

        $this->actingAs($this->student)
            ->getJson("/api/v1/diaries/{$diary->id}")
            ->assertOk()
            ->assertJsonPath('data.pending_reviewers', [])
            ->assertJsonPath('data.pending_reviewers_count', 2)
            ->assertJsonPath('data.final_grade_pending', false);

        $this->actingAs($this->tutor)
            ->getJson("/api/v1/diaries/{$diary->id}")
            ->assertOk()
            ->assertJsonPath('data.pending_reviewers', [])
            ->assertJsonPath('data.pending_reviewers_count', 2);

        $this->actingAs($external)
            ->getJson("/api/v1/diaries/{$diary->id}")
            ->assertOk()
            ->assertJsonPath('data.pending_reviewers', [])
            ->assertJsonPath('data.pending_reviewers_count', 2);

        $this->actingAs($this->admin)
            ->getJson("/api/v1/diaries/{$diary->id}")
            ->assertOk()
            ->assertJsonCount(2, 'data.pending_reviewers')
            ->assertJsonPath('data.pending_reviewers_count', 2);

        $regrader = $this->userWithPermissions([
            'diaries.view',
            'diaries.view_all',
            'diaries.regrade',
        ]);

        $this->actingAs($regrader)
            ->getJson("/api/v1/diaries/{$diary->id}")
            ->assertOk()
            ->assertJsonCount(2, 'data.pending_reviewers')
            ->assertJsonPath('data.pending_reviewers_count', 2);
    }
}
