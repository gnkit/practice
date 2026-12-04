<?php

declare(strict_types=1);

namespace Tests\Feature\Diary;

use App\Enums\DiaryWeekStatus;
use App\Models\Assignment;
use App\Models\Diary;
use App\Models\DiaryWeek;
use App\Models\Institution;
use App\Models\User;
use App\Services\Diaries\DiaryService;
use App\Services\Diaries\DiaryWeekService;
use App\Services\Reports\WeekMetrics;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Mockery;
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

    private function diaryFor(User $student, ?string $startsOn = null, ?string $endsOn = null): Diary
    {
        $assignment = Assignment::factory()->create([
            'student_id' => $student->id,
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
            ['until' => $until ?? CarbonImmutable::today()->addDays(7)->toDateString()],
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

    public function test_extension_is_limited_to_thirty_days(): void
    {
        $week = $this->pastDiary($this->student)->weeks->first();

        $this->openSubmission($week, CarbonImmutable::today()->addDays(31)->toDateString())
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

        $this->actingAs($this->student)
            ->postJson("/api/v1/diary-weeks/{$week->id}/open-submission", [
                'until' => CarbonImmutable::today()->addDays(7)->toDateString(),
            ])
            ->assertForbidden();

        $this->actingAs($this->userWithRole('dean'))
            ->postJson("/api/v1/diary-weeks/{$week->id}/open-submission", [
                'until' => CarbonImmutable::today()->addDays(7)->toDateString(),
            ])
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->postJson("/api/v1/diary-weeks/{$week->id}/open-submission", [
                'until' => CarbonImmutable::today()->addDays(7)->toDateString(),
            ])
            ->assertOk();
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
