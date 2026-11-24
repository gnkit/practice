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
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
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

    private function diaryFor(User $student, string $startsOn = '2026-01-19', string $endsOn = '2026-02-01'): Diary
    {
        $assignment = Assignment::factory()->create([
            'student_id' => $student->id,
            'institution_id' => $this->institution->id,
            'tutor_id' => $this->tutor->id,
        ]);

        return app(DiaryService::class)->createForAssignment(
            $assignment,
            $startsOn,
            $endsOn,
            $this->admin,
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

    public function test_student_uploads_a_report_to_own_draft_week(): void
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
        $this->assertDatabaseHas('audit_logs', ['action' => 'week.report_replaced']);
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
        $week = $this->diaryFor($this->student, '2026-12-01', '2026-12-14')->weeks->first();

        $this->upload($week)->assertOk();

        $this->actingAs($this->student)
            ->postJson("/api/v1/diary-weeks/{$week->id}/submit")
            ->assertOk()
            ->assertJsonPath('data.status', 'submitted')
            ->assertJsonPath('data.is_late', false);

        $week->refresh();
        $this->assertSame(DiaryWeekStatus::Submitted, $week->status);
        $this->assertNotNull($week->submitted_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'week.submitted']);

        $this->upload($week)->assertForbidden();

        $this->actingAs($this->student)
            ->deleteJson("/api/v1/diary-weeks/{$week->id}/report")
            ->assertForbidden();

        $this->actingAs($this->student)
            ->postJson("/api/v1/diary-weeks/{$week->id}/submit")
            ->assertForbidden();
    }

    public function test_report_can_be_deleted_while_draft(): void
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

    public function test_comment_is_editable_only_while_draft(): void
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

    public function test_overdue_and_late_flags_are_derived(): void
    {
        $diary = $this->diaryFor($this->student, '2020-01-06', '2020-01-19');
        $week = $diary->weeks->first();

        $this->actingAs($this->admin)
            ->getJson("/api/v1/diaries/{$diary->id}")
            ->assertOk()
            ->assertJsonPath('data.weeks.0.is_overdue', true);

        $week->update([
            'status' => DiaryWeekStatus::Submitted->value,
            'submitted_at' => '2020-01-15 10:00:00',
            'student_comment' => 'Сдал позже',
        ]);

        $this->actingAs($this->admin)
            ->getJson("/api/v1/diaries/{$diary->id}")
            ->assertOk()
            ->assertJsonPath('data.weeks.0.is_late', true)
            ->assertJsonPath('data.weeks.0.is_overdue', false);
    }
}
