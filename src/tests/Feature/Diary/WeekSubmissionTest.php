<?php

declare(strict_types=1);

namespace Tests\Feature\Diary;

use App\Enums\DiaryWeekStatus;
use App\Exceptions\SubmissionWindowException;
use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Diary;
use App\Models\DiaryWeek;
use App\Models\Institution;
use App\Models\Role;
use App\Models\User;
use App\Services\Diaries\DiaryService;
use App\Services\Diaries\DiaryWeekService;
use App\Services\Reports\WeekMetrics;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Mockery;
use RuntimeException;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class WeekSubmissionTest extends TestCase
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

    private function diaryFor(
        User $student,
        ?string $startsOn = null,
        ?string $endsOn = null,
        ?User $tutor = null,
    ): Diary {
        $assignment = Assignment::factory()->create([
            'student_id' => $student->id,
            'institution_id' => $this->institution->id,
            'tutor_id' => ($tutor ?? $this->tutor)->id,
        ]);

        return app(DiaryService::class)->createForAssignment(
            $assignment,
            $startsOn ?? CarbonImmutable::today()->subDays(3)->toDateString(),
            $endsOn ?? CarbonImmutable::today()->addDays(3)->toDateString(),
            $this->admin,
        );
    }

    private function pastDiary(User $student): Diary
    {
        return $this->diaryFor(
            $student,
            CarbonImmutable::today()->subDays(14)->toDateString(),
            CarbonImmutable::today()->subDays(8)->toDateString(),
        );
    }

    private function upload(DiaryWeek $week, string $name = 'report.pdf'): TestResponse
    {
        return $this->actingAs($this->student)->post(
            "/api/v1/diary-weeks/{$week->id}/report",
            ['file' => UploadedFile::fake()->create($name, 100, 'application/pdf')],
            ['Accept' => 'application/json'],
        );
    }

    private function openSubmission(DiaryWeek $week, ?string $until = null): TestResponse
    {
        return $this->actingAs($this->admin)->postJson(
            "/api/v1/diary-weeks/{$week->id}/open-submission",
            [
                'until' => $until ?? CarbonImmutable::today()->addDays(7)->toDateString(),
            ],
        );
    }

    public function test_student_uploads_a_report_to_own_open_week(): void
    {
        $week = $this->diaryFor($this->student)->weeks->first();

        $this->upload($week)
            ->assertOk()
            ->assertJsonPath('data.report.file_name', 'report.pdf');

        $week->refresh();

        $this->assertNotNull($week->report_path);
        Storage::disk('local')->assertExists($week->report_path);
        $this->assertDatabaseHas('audit_logs', ['action' => 'week.report_uploaded']);
    }

    public function test_student_without_diaries_view_cannot_write_own_week(): void
    {
        $week = $this->diaryFor($this->student)->weeks->first();

        $this->revokeRolePermission($this->student, 'diaries.view');

        $this->upload($week)->assertForbidden();

        $this->actingAs($this->student)
            ->patchJson("/api/v1/diary-weeks/{$week->id}", ['student_comment' => 'Текст'])
            ->assertForbidden();

        $this->actingAs($this->student)
            ->postJson("/api/v1/diary-weeks/{$week->id}/submit")
            ->assertForbidden();

        $this->assertNull($week->fresh()->report_path);
        $this->assertNull($week->fresh()->student_comment);
        $this->assertSame(DiaryWeekStatus::Draft, $week->fresh()->status);
    }

    public function test_uploading_a_new_report_replaces_the_old_one(): void
    {
        $week = $this->diaryFor($this->student)->weeks->first();

        $this->upload($week)->assertOk();
        $oldPath = $week->refresh()->report_path;

        Storage::disk('local')->assertExists($oldPath);

        $this->upload($week, 'second.pdf')->assertOk();

        $week->refresh();

        $this->assertNotSame($oldPath, $week->report_path);
        Storage::disk('local')->assertMissing($oldPath);
        Storage::disk('local')->assertExists($week->report_path);
        $this->assertDatabaseHas('diary_weeks', ['id' => $week->id, 'report_path' => $week->report_path]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'week.report_replaced']);
    }

    public function test_failed_store_keeps_the_old_report(): void
    {
        $week = $this->diaryFor($this->student)->weeks->first();

        $this->upload($week, 'first.pdf')->assertOk();
        $oldPath = $week->refresh()->report_path;

        Storage::disk('local')->assertExists($oldPath);

        $brokenFile = Mockery::mock(UploadedFile::class);
        $brokenFile->shouldReceive('getClientOriginalExtension')->once()->andReturn('pdf');
        $brokenFile->shouldReceive('hashName')->once()->andReturn('never-stored.pdf');
        $brokenFile->shouldReceive('storeAs')->once()->andReturn(false);

        try {
            app(DiaryWeekService::class)->uploadReport($week, $brokenFile, $this->student);
            $this->fail('Ожидалось исключение при ошибке сохранения файла.');
        } catch (ValidationException) {
            // Ожидаемое поведение: старый файл должен остаться нетронутым.
        }

        Storage::disk('local')->assertExists($oldPath);
        $this->assertDatabaseHas('diary_weeks', ['id' => $week->id, 'report_path' => $oldPath]);
    }

    public function test_wrong_extension_is_rejected(): void
    {
        $week = $this->diaryFor($this->student)->weeks->first();

        $this->actingAs($this->student)
            ->post(
                "/api/v1/diary-weeks/{$week->id}/report",
                ['file' => UploadedFile::fake()->create('virus.exe', 5, 'application/x-msdownload')],
                ['Accept' => 'application/json'],
            )
            ->assertStatus(422)
            ->assertJsonValidationErrors('file');
    }

    public function test_other_student_cannot_upload(): void
    {
        $week = $this->diaryFor($this->student)->weeks->first();
        $stranger = $this->userWithRole('student');

        $this->actingAs($stranger)
            ->post(
                "/api/v1/diary-weeks/{$week->id}/report",
                ['file' => UploadedFile::fake()->create('report.pdf', 100, 'application/pdf')],
                ['Accept' => 'application/json'],
            )
            ->assertForbidden();
    }

    public function test_closed_week_rejects_upload_and_submit(): void
    {
        $diary = $this->pastDiary($this->student);
        $week = $diary->weeks->first();

        $this->upload($week)->assertForbidden();

        $this->actingAs($this->student)
            ->postJson("/api/v1/diary-weeks/{$week->id}/submit")
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->getJson("/api/v1/diaries/{$diary->id}")
            ->assertOk()
            ->assertJsonPath('data.weeks.0.is_open_for_submission', false)
            ->assertJsonPath('data.weeks.0.is_overdue', true);
    }

    public function test_service_rechecks_the_window_on_the_locked_week(): void
    {
        $week = $this->pastDiary($this->student)->weeks->first();
        $week->update(['report_path' => 'diaries/closed/week/report.pdf']);

        $service = app(DiaryWeekService::class);
        $file = UploadedFile::fake()->create('report.pdf', 100, 'application/pdf');

        $actions = [
            fn () => $service->uploadReport($week, $file, $this->student),
            fn () => $service->deleteReport($week, $this->student),
            fn () => $service->updateComment($week, 'comment', $this->student),
            fn () => $service->submit($week, $this->student),
        ];

        foreach ($actions as $action) {
            try {
                $action();
                $this->fail('Ожидалось, что закрытое окно отклонит запись.');
            } catch (ValidationException) {
                // Expected: the locked row is re-checked even if the policy
                // passed before a concurrent close.
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_admin_opens_submission_and_student_can_act(): void
    {
        $diary = $this->pastDiary($this->student);
        $week = $diary->weeks->first();

        $this->openSubmission($week)
            ->assertOk()
            ->assertJsonPath('data.is_open_for_submission', true)
            ->assertJsonPath('data.is_overdue', false)
            ->assertJsonPath(
                'data.submission_open_until',
                CarbonImmutable::today()->addDays(7)->toDateString(),
            );

        $this->assertDatabaseHas('audit_logs', ['action' => 'week.submission_opened']);

        $this->upload($week)->assertOk();

        $this->actingAs($this->student)
            ->postJson("/api/v1/diary-weeks/{$week->id}/submit")
            ->assertOk()
            ->assertJsonPath('data.status', 'submitted');
    }

    public function test_submission_state_reflects_the_window(): void
    {
        $current = $this->diaryFor($this->student);
        $past = $this->pastDiary($this->student);
        $future = $this->diaryFor(
            $this->student,
            CarbonImmutable::today()->addDays(5)->toDateString(),
            CarbonImmutable::today()->addDays(11)->toDateString(),
        );

        $this->actingAs($this->admin)
            ->getJson("/api/v1/diaries/{$current->id}")
            ->assertOk()
            ->assertJsonPath('data.weeks.0.submission_state', 'open');

        $this->actingAs($this->admin)
            ->getJson("/api/v1/diaries/{$past->id}")
            ->assertOk()
            ->assertJsonPath('data.weeks.0.submission_state', 'closed');

        $this->actingAs($this->admin)
            ->getJson("/api/v1/diaries/{$future->id}")
            ->assertOk()
            ->assertJsonPath('data.weeks.0.submission_state', 'not_started');
    }

    public function test_natural_window_includes_the_day_after_week_end(): void
    {
        $week = $this->diaryFor(
            $this->student,
            CarbonImmutable::today()->subDays(7)->toDateString(),
            CarbonImmutable::today()->subDay()->toDateString(),
        )->weeks->first();

        $this->actingAs($this->admin)
            ->getJson("/api/v1/diaries/{$week->diary_id}")
            ->assertOk()
            ->assertJsonPath('data.weeks.0.submission_state', 'open')
            ->assertJsonPath('data.weeks.0.is_overdue', false);

        $this->upload($week)->assertOk();
        $this->actingAs($this->student)
            ->postJson("/api/v1/diary-weeks/{$week->id}/submit")
            ->assertOk();

        $closed = $this->diaryFor(
            $this->student,
            CarbonImmutable::today()->subDays(8)->toDateString(),
            CarbonImmutable::today()->subDays(2)->toDateString(),
        )->weeks->first();

        $this->actingAs($this->admin)
            ->getJson("/api/v1/diaries/{$closed->diary_id}")
            ->assertOk()
            ->assertJsonPath('data.weeks.0.submission_state', 'closed')
            ->assertJsonPath('data.weeks.0.is_overdue', true);
    }

    public function test_submission_window_uses_the_stored_week_dates(): void
    {
        $diary = $this->pastDiary($this->student);
        $week = $diary->weeks->first();

        $week->update([
            'starts_on' => CarbonImmutable::today()->toDateString(),
            'ends_on' => CarbonImmutable::today()->addDays(2)->toDateString(),
        ]);

        $this->actingAs($this->admin)
            ->getJson("/api/v1/diaries/{$diary->id}")
            ->assertOk()
            ->assertJsonPath('data.weeks.0.starts_on', CarbonImmutable::today()->toDateString())
            ->assertJsonPath('data.weeks.0.ends_on', CarbonImmutable::today()->addDays(2)->toDateString())
            ->assertJsonPath('data.weeks.0.submission_state', 'open')
            ->assertJsonPath('data.weeks.0.is_overdue', false);

        $this->upload($week)->assertOk();
    }

    public function test_week_metrics_follow_the_stored_week_dates(): void
    {
        $diary = $this->pastDiary($this->student);
        $week = $diary->weeks->first();

        $this->assertSame(1, WeekMetrics::for($diary->fresh())['overdue_weeks']);

        $week->update([
            'starts_on' => CarbonImmutable::today()->toDateString(),
            'ends_on' => CarbonImmutable::today()->addDays(2)->toDateString(),
        ]);

        $metrics = WeekMetrics::for($diary->fresh());

        $this->assertSame(0, $metrics['past_weeks']);
        $this->assertSame(0, $metrics['overdue_weeks']);
    }

    public function test_current_week_cannot_be_opened(): void
    {
        $week = $this->diaryFor($this->student)->weeks->first();

        $this->openSubmission($week)->assertForbidden();
    }

    public function test_future_week_cannot_be_opened(): void
    {
        $week = $this->diaryFor(
            $this->student,
            CarbonImmutable::today()->addDays(5)->toDateString(),
            CarbonImmutable::today()->addDays(11)->toDateString(),
        )->weeks->first();

        $this->openSubmission($week)->assertForbidden();
    }

    public function test_one_extension_is_limited_to_seven_days(): void
    {
        $week = $this->pastDiary($this->student)->weeks->first();

        $this->openSubmission($week, CarbonImmutable::today()->addDays(8)->toDateString())
            ->assertStatus(422)
            ->assertJsonValidationErrors('until');
    }

    public function test_deleting_assignment_removes_week_files(): void
    {
        $diary = $this->diaryFor($this->student);
        $week = $diary->weeks->first();

        $this->upload($week)->assertOk();
        $path = $week->refresh()->report_path;

        Storage::disk('local')->assertExists($path);

        $this->actingAs($this->admin)
            ->deleteJson("/api/v1/assignments/{$diary->assignment_id}")
            ->assertNoContent();

        Storage::disk('local')->assertMissing($path);
    }

    public function test_an_expired_extension_can_be_extended_again(): void
    {
        $week = $this->pastDiary($this->student)->weeks->first();
        $previous = CarbonImmutable::today()->subDays(2)->toDateString();
        $week->update(['submission_open_until' => $previous]);

        $next = CarbonImmutable::today()->addDays(7)->toDateString();

        $this->openSubmission($week, $next)
            ->assertOk()
            ->assertJsonPath('data.submission_open_until', $next);

        $audit = AuditLog::query()
            ->where('action', 'week.submission_opened')
            ->latest('id')
            ->firstOrFail();

        $this->assertSame($previous, $audit->after['previous_until']);
        $this->assertSame('single', $audit->after['source']);
    }

    public function test_open_until_in_the_past_is_rejected(): void
    {
        $week = $this->pastDiary($this->student)->weeks->first();

        $this->openSubmission($week, CarbonImmutable::today()->subDay()->toDateString())
            ->assertStatus(422)
            ->assertJsonValidationErrors('until');
    }

    public function test_only_staff_with_the_permission_opens_submission(): void
    {
        $week = $this->pastDiary($this->student)->weeks->first();

        $payload = [
            'until' => CarbonImmutable::today()->addDays(7)->toDateString(),
        ];

        $this->actingAs($this->student)
            ->postJson("/api/v1/diary-weeks/{$week->id}/open-submission", $payload)
            ->assertForbidden();

        $this->actingAs($this->userWithRole('dean'))
            ->postJson("/api/v1/diary-weeks/{$week->id}/open-submission", $payload)
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->postJson("/api/v1/diary-weeks/{$week->id}/open-submission", $payload)
            ->assertOk();
    }

    public function test_open_until_is_audited_with_source(): void
    {
        $week = $this->pastDiary($this->student)->weeks->first();

        $this->openSubmission($week)->assertOk();

        $audit = AuditLog::query()
            ->where('action', 'week.submission_opened')
            ->where('entity_id', $week->id)
            ->firstOrFail();

        // MySQL normalises JSON object key order, so compare canonically.
        $this->assertEqualsCanonicalizing([
            'submission_open_until' => null,
        ], $audit->before);

        $this->assertEqualsCanonicalizing([
            'submission_open_until' => CarbonImmutable::today()->addDays(7)->toDateString(),
            'source' => 'single',
            'previous_until' => null,
        ], $audit->after);
    }

    public function test_tutor_opens_own_overdue_week_individually(): void
    {
        $week = $this->pastDiary($this->student)->weeks->first();

        $this->actingAs($this->tutor)
            ->postJson("/api/v1/diary-weeks/{$week->id}/open-submission", [
                'until' => CarbonImmutable::today()->addDays(5)->toDateString(),
            ])
            ->assertOk()
            ->assertJsonPath(
                'data.submission_open_until',
                CarbonImmutable::today()->addDays(5)->toDateString(),
            );

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'week.submission_opened',
            'user_id' => $this->tutor->id,
        ]);

        // The opened window lets the student act again.
        $this->upload($week)->assertOk();
    }

    public function test_tutor_cannot_open_a_foreign_week(): void
    {
        $otherTutor = $this->userWithRole('teacher');
        $otherStudent = $this->userWithRole('student');
        $week = $this->diaryFor($otherStudent, tutor: $otherTutor)
            ->weeks->first();
        $week->update([
            'starts_on' => CarbonImmutable::today()->subDays(14)->toDateString(),
            'ends_on' => CarbonImmutable::today()->subDays(8)->toDateString(),
        ]);

        $this->actingAs($this->tutor)
            ->postJson("/api/v1/diary-weeks/{$week->id}/open-submission", [
                'until' => CarbonImmutable::today()->addDays(5)->toDateString(),
            ])
            ->assertForbidden();
    }

    public function test_department_staff_opens_a_scoped_week_with_the_narrow_permission(): void
    {
        $department = Department::factory()->create();
        $student = $this->userWithRole('student', ['department_id' => $department->id]);
        $staff = $this->userWithRole('department_staff', [
            'department_id' => $department->id,
        ]);

        $role = Role::findByName('department_staff', 'web');
        $this->assertTrue($role->hasPermissionTo('diaries.extend_submission'));
        $this->assertTrue($role->hasPermissionTo('diaries.manage'));

        $week = $this->pastDiary($student)->weeks->first();

        $this->actingAs($staff)
            ->postJson("/api/v1/diary-weeks/{$week->id}/open-submission", [
                'until' => CarbonImmutable::today()->addDays(7)->toDateString(),
            ])
            ->assertOk()
            ->assertJsonPath(
                'data.submission_open_until',
                CarbonImmutable::today()->addDays(7)->toDateString(),
            );

        // The opened window lets the owner student act again.
        $this->actingAs($student)
            ->post(
                "/api/v1/diary-weeks/{$week->id}/report",
                ['file' => UploadedFile::fake()->create('report.pdf', 100, 'application/pdf')],
                ['Accept' => 'application/json'],
            )
            ->assertOk();
    }

    public function test_department_staff_cannot_open_a_foreign_department_week(): void
    {
        $own = Department::factory()->create();
        $foreign = Department::factory()->create();
        $student = $this->userWithRole('student', ['department_id' => $foreign->id]);
        $staff = $this->userWithRole('department_staff', [
            'department_id' => $own->id,
        ]);

        $week = $this->pastDiary($student)->weeks->first();

        $this->actingAs($staff)
            ->postJson("/api/v1/diary-weeks/{$week->id}/open-submission", [
                'until' => CarbonImmutable::today()->addDays(7)->toDateString(),
            ])
            ->assertForbidden();
    }

    public function test_department_staff_without_any_window_permission_is_forbidden(): void
    {
        $department = Department::factory()->create();
        $student = $this->userWithRole('student', ['department_id' => $department->id]);
        $staff = $this->userWithRole('department_staff', [
            'department_id' => $department->id,
        ]);

        Role::findByName('department_staff', 'web')
            ->revokePermissionTo(['diaries.extend_submission', 'diaries.manage']);

        $week = $this->pastDiary($student)->weeks->first();

        $this->actingAs($staff)
            ->postJson("/api/v1/diary-weeks/{$week->id}/open-submission", [
                'until' => CarbonImmutable::today()->addDays(7)->toDateString(),
            ])
            ->assertForbidden();
    }

    public function test_staff_position_with_the_narrow_permission_opens_a_scoped_week(): void
    {
        $department = Department::factory()->create();
        $student = $this->userWithRole('student', ['department_id' => $department->id]);
        $head = $this->userWithRole('department_head', [
            'department_id' => $department->id,
        ]);
        $this->grantRolePermission($head, 'diaries.extend_submission');

        $week = $this->pastDiary($student)->weeks->first();

        $until = CarbonImmutable::today()->addDays(7)->toDateString();

        $this->actingAs($head)
            ->postJson("/api/v1/diary-weeks/{$week->id}/open-submission", [
                'until' => $until,
            ])
            ->assertOk();

        $this->assertSame($until, $week->refresh()->submission_open_until?->toDateString());
    }

    public function test_a_submitted_or_checked_week_cannot_be_opened(): void
    {
        $diary = $this->diaryFor(
            $this->student,
            CarbonImmutable::today()->subDays(20)->toDateString(),
            CarbonImmutable::today()->subDays(8)->toDateString(),
        );

        $submitted = $diary->weeks->first();
        $submitted->update(['status' => DiaryWeekStatus::Submitted->value]);

        $checked = $diary->weeks->last();
        $checked->update(['status' => DiaryWeekStatus::Checked->value]);

        $this->openSubmission($submitted)->assertForbidden();
        $this->openSubmission($checked)->assertForbidden();

        $this->assertNull($submitted->fresh()->submission_open_until);
        $this->assertNull($checked->fresh()->submission_open_until);
    }

    public function test_week_resource_exposes_submission_flags(): void
    {
        $diary = $this->pastDiary($this->student);

        $this->actingAs($this->admin)
            ->getJson("/api/v1/diaries/{$diary->id}")
            ->assertOk()
            ->assertJsonPath('data.weeks.0.can_open_submission', true)
            ->assertJsonPath('data.weeks.0.can_close_submission', true)
            ->assertJsonPath('data.can_extend_submission', true);

        $this->actingAs($this->tutor)
            ->getJson("/api/v1/diaries/{$diary->id}")
            ->assertOk()
            ->assertJsonPath('data.weeks.0.can_open_submission', true)
            ->assertJsonPath('data.weeks.0.can_close_submission', true);

        $this->actingAs($this->student)
            ->getJson("/api/v1/diaries/{$diary->id}")
            ->assertOk()
            ->assertJsonPath('data.weeks.0.can_open_submission', false)
            ->assertJsonPath('data.weeks.0.can_close_submission', false)
            ->assertJsonPath('data.can_extend_submission', false);
    }

    public function test_week_flags_follow_the_state_and_the_scope(): void
    {
        $published = $this->pastDiary($this->student);
        $published->update(['final_grade' => 91.0]);

        $this->actingAs($this->admin)
            ->getJson("/api/v1/diaries/{$published->id}")
            ->assertOk()
            ->assertJsonPath('data.weeks.0.can_open_submission', false)
            ->assertJsonPath('data.can_extend_submission', false);

        $future = $this->diaryFor(
            $this->student,
            CarbonImmutable::today()->addDays(5)->toDateString(),
            CarbonImmutable::today()->addDays(11)->toDateString(),
        );

        $this->actingAs($this->admin)
            ->getJson("/api/v1/diaries/{$future->id}")
            ->assertOk()
            ->assertJsonPath('data.weeks.0.can_open_submission', false);

        $department = Department::factory()->create();
        $student = $this->userWithRole('student', ['department_id' => $department->id]);
        $scoped = $this->pastDiary($student);
        $staff = $this->userWithRole('department_staff', ['department_id' => $department->id]);
        $foreignStaff = $this->userWithRole('department_staff', [
            'department_id' => Department::factory()->create()->id,
        ]);

        $this->actingAs($staff)
            ->getJson("/api/v1/diaries/{$scoped->id}")
            ->assertOk()
            ->assertJsonPath('data.weeks.0.can_open_submission', true)
            ->assertJsonPath('data.weeks.0.can_close_submission', true)
            ->assertJsonPath('data.can_extend_submission', true);

        $this->actingAs($foreignStaff)
            ->getJson("/api/v1/diaries/{$scoped->id}")
            ->assertForbidden();
    }

    public function test_reopening_an_open_window_audits_the_previous_deadline(): void
    {
        $week = $this->pastDiary($this->student)->weeks->first();
        $first = CarbonImmutable::today()->addDays(3)->toDateString();
        $second = CarbonImmutable::today()->addDays(7)->toDateString();

        $this->openSubmission($week, $first)->assertOk();
        $this->openSubmission($week, $second)->assertOk();

        $audits = AuditLog::query()
            ->where('action', 'week.submission_opened')
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $audits);
        $this->assertSame($first, $audits[1]->before['submission_open_until']);
        $this->assertSame($first, $audits[1]->after['previous_until']);
        $this->assertSame($second, $audits[1]->after['submission_open_until']);
    }

    public function test_open_rejects_a_week_that_changed_after_loading(): void
    {
        $week = $this->pastDiary($this->student)->weeks->first();

        // Another request submits the week after the model was loaded.
        DiaryWeek::query()
            ->whereKey($week->id)
            ->update(['status' => DiaryWeekStatus::Submitted->value]);

        try {
            app(DiaryWeekService::class)->openSubmission(
                $week,
                CarbonImmutable::today()->addDays(7),
                $this->admin,
            );
            $this->fail('Ожидалось отклонение устаревшего состояния недели.');
        } catch (SubmissionWindowException $exception) {
            $this->assertSame('window_state_changed', $exception->errorCode);
        }

        $this->assertNull($week->fresh()->submission_open_until);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'week.submission_opened']);
    }

    public function test_extension_cannot_shorten_an_active_window(): void
    {
        $week = $this->pastDiary($this->student)->weeks->first();
        $longUntil = CarbonImmutable::today()->addDays(5)->toDateString();

        $this->openSubmission($week, $longUntil)->assertOk();

        $this->openSubmission($week, CarbonImmutable::today()->addDays(3)->toDateString())
            ->assertStatus(422)
            ->assertJsonPath('code', 'until_before_current');

        $this->assertSame(
            $longUntil,
            $week->fresh()->submission_open_until?->toDateString(),
        );
    }

    public function test_audit_failure_rolls_back_the_window_change(): void
    {
        $week = $this->pastDiary($this->student)->weeks->first();

        $failAudit = true;

        DB::listen(static function ($query) use (&$failAudit): void {
            if ($failAudit && str_contains($query->sql, 'audit_logs')) {
                throw new RuntimeException('audit failed');
            }
        });

        try {
            app(DiaryWeekService::class)->openSubmission(
                $week,
                CarbonImmutable::today()->addDays(7),
                $this->admin,
            );
            $this->fail('Ожидалась ошибка записи аудита.');
        } catch (RuntimeException) {
            $failAudit = false;
            // Expected: the audit insert fails inside the transaction.
        }

        $this->assertNull($week->fresh()->submission_open_until);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'week.submission_opened']);
    }

    public function test_close_submission_is_blocked_after_publication(): void
    {
        $diary = $this->pastDiary($this->student);
        $week = $diary->weeks->first();

        $this->openSubmission($week)->assertOk();

        $diary->update(['final_grade' => 80]);

        $this->actingAs($this->admin)
            ->deleteJson("/api/v1/diary-weeks/{$week->id}/open-submission")
            ->assertStatus(422)
            ->assertJsonValidationErrors('week');

        $this->assertNotNull($week->fresh()->submission_open_until);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'week.submission_closed']);
    }

    public function test_audit_failure_rolls_back_the_close(): void
    {
        $week = $this->pastDiary($this->student)->weeks->first();

        $this->openSubmission($week)->assertOk();

        $failAudit = true;

        DB::listen(static function ($query) use (&$failAudit): void {
            if ($failAudit && str_contains($query->sql, 'audit_logs')) {
                throw new RuntimeException('audit failed');
            }
        });

        try {
            app(DiaryWeekService::class)->closeSubmission($week, $this->admin);
            $this->fail('Ожидалась ошибка записи аудита.');
        } catch (RuntimeException) {
            $failAudit = false;
            // Expected: the audit insert fails inside the transaction.
        }

        $this->assertSame(
            CarbonImmutable::today()->addDays(7)->toDateString(),
            $week->fresh()->submission_open_until?->toDateString(),
        );
    }

    public function test_tutor_closes_own_window(): void
    {
        $week = $this->pastDiary($this->student)->weeks->first();

        $this->openSubmission($week)->assertOk();

        $this->actingAs($this->tutor)
            ->deleteJson("/api/v1/diary-weeks/{$week->id}/open-submission")
            ->assertOk();

        $this->assertNull($week->fresh()->submission_open_until);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'week.submission_closed',
            'user_id' => $this->tutor->id,
        ]);
    }

    public function test_external_reviewer_cannot_manage_the_window(): void
    {
        $week = $this->pastDiary($this->student)->weeks->first();
        $external = $this->userWithRole('external_reviewer');
        $week->diary->reviewers()->create(['user_id' => $external->id]);

        $payload = [
            'until' => CarbonImmutable::today()->addDays(7)->toDateString(),
        ];

        $this->actingAs($external)
            ->postJson("/api/v1/diary-weeks/{$week->id}/open-submission", $payload)
            ->assertForbidden();

        $this->actingAs($external)
            ->deleteJson("/api/v1/diary-weeks/{$week->id}/open-submission")
            ->assertForbidden();
    }

    public function test_department_staff_cannot_close_a_foreign_window(): void
    {
        $foreign = Department::factory()->create();
        $student = $this->userWithRole('student', ['department_id' => $foreign->id]);
        $week = $this->pastDiary($student)->weeks->first();
        $week->update(['submission_open_until' => CarbonImmutable::today()->addDays(3)->toDateString()]);

        $staff = $this->userWithRole('department_staff', [
            'department_id' => Department::factory()->create()->id,
        ]);

        $this->actingAs($staff)
            ->deleteJson("/api/v1/diary-weeks/{$week->id}/open-submission")
            ->assertForbidden();

        $this->assertNotNull($week->fresh()->submission_open_until);
    }

    public function test_open_until_boundaries_are_inclusive(): void
    {
        $week = $this->pastDiary($this->student)->weeks->first();

        $this->openSubmission($week, CarbonImmutable::today()->toDateString())
            ->assertOk();

        $this->openSubmission(
            $week,
            CarbonImmutable::today()->addDays(7)->toDateString(),
        )
            ->assertOk()
            ->assertJsonPath(
                'data.submission_open_until',
                CarbonImmutable::today()->addDays(7)->toDateString(),
            );
    }

    public function test_closing_submission_blocks_again(): void
    {
        $week = $this->pastDiary($this->student)->weeks->first();

        $this->openSubmission($week)->assertOk();

        $this->actingAs($this->admin)
            ->deleteJson("/api/v1/diary-weeks/{$week->id}/open-submission")
            ->assertOk()
            ->assertJsonPath('data.is_open_for_submission', false)
            ->assertJsonPath('data.submission_open_until', null);

        $this->upload($week)->assertForbidden();
        $this->assertDatabaseHas('audit_logs', ['action' => 'week.submission_closed']);
    }

    public function test_submit_requires_a_report(): void
    {
        $week = $this->diaryFor($this->student)->weeks->first();

        $this->actingAs($this->student)
            ->postJson("/api/v1/diary-weeks/{$week->id}/submit")
            ->assertStatus(422)
            ->assertJsonValidationErrors('report');
    }

    public function test_submit_locks_the_week_and_audits(): void
    {
        $week = $this->diaryFor($this->student)->weeks->first();

        $this->upload($week)->assertOk();

        $this->actingAs($this->student)
            ->postJson("/api/v1/diary-weeks/{$week->id}/submit")
            ->assertOk()
            ->assertJsonPath('data.status', 'submitted');

        $week->refresh();
        $this->assertSame(DiaryWeekStatus::Submitted, $week->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'week.submitted']);

        $this->upload($week)->assertForbidden();

        $this->actingAs($this->student)
            ->deleteJson("/api/v1/diary-weeks/{$week->id}/report")
            ->assertForbidden();

        $this->actingAs($this->student)
            ->postJson("/api/v1/diary-weeks/{$week->id}/submit")
            ->assertForbidden();
    }

    public function test_report_can_be_deleted_while_open(): void
    {
        $week = $this->diaryFor($this->student)->weeks->first();

        $this->upload($week)->assertOk();
        $path = $week->refresh()->report_path;

        $this->actingAs($this->student)
            ->deleteJson("/api/v1/diary-weeks/{$week->id}/report")
            ->assertOk()
            ->assertJsonPath('data.report', null);

        $week->refresh();

        $this->assertNull($week->report_path);
        Storage::disk('local')->assertMissing($path);
        $this->assertDatabaseHas('audit_logs', ['action' => 'week.report_deleted']);
    }

    public function test_comment_is_editable_only_while_open(): void
    {
        $week = $this->diaryFor($this->student)->weeks->first();

        $this->actingAs($this->student)
            ->patchJson("/api/v1/diary-weeks/{$week->id}", ['student_comment' => 'Болел'])
            ->assertOk()
            ->assertJsonPath('data.student_comment', 'Болел');

        $this->upload($week);
        $this->actingAs($this->student)->postJson("/api/v1/diary-weeks/{$week->id}/submit");

        $this->actingAs($this->student)
            ->patchJson("/api/v1/diary-weeks/{$week->id}", ['student_comment' => 'Поздно'])
            ->assertForbidden();
    }

    public function test_student_comment_is_limited_to_500_characters(): void
    {
        $week = $this->diaryFor($this->student)->weeks->first();

        $this->actingAs($this->student)
            ->patchJson("/api/v1/diary-weeks/{$week->id}", [
                'student_comment' => str_repeat('a', 500),
            ])
            ->assertOk();

        $this->actingAs($this->student)
            ->patchJson("/api/v1/diary-weeks/{$week->id}", [
                'student_comment' => str_repeat('a', 501),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('student_comment');
    }

    public function test_service_rejects_a_student_comment_over_500_characters(): void
    {
        $week = $this->diaryFor($this->student)->weeks->first();

        $this->expectException(ValidationException::class);

        app(DiaryWeekService::class)->updateComment($week, str_repeat('a', 501), $this->student);
    }

    public function test_download_is_allowed_to_owner_reviewer_and_staff(): void
    {
        $week = $this->diaryFor($this->student)->weeks->first();

        $this->upload($week)->assertOk();

        $this->actingAs($this->student)
            ->get("/api/v1/diary-weeks/{$week->id}/report/download")
            ->assertOk();

        $this->actingAs($this->tutor)
            ->get("/api/v1/diary-weeks/{$week->id}/report/download")
            ->assertOk();

        $this->actingAs($this->admin)
            ->get("/api/v1/diary-weeks/{$week->id}/report/download")
            ->assertOk();

        $this->actingAs($this->userWithRole('student'))
            ->get("/api/v1/diary-weeks/{$week->id}/report/download")
            ->assertForbidden();
    }
}
