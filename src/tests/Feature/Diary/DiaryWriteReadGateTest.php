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
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesReportData;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class DiaryWriteReadGateTest extends TestCase
{
    use CreatesReportData;
    use CreatesUsers;
    use RefreshDatabase;

    private User $tutor;

    private User $student;

    private User $manager;

    private Institution $institution;

    private int $departmentId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        Storage::fake('local');

        [$faculty, $department, , $group] = $this->academicUnit('Факультет А');

        $this->tutor = $this->userWithRole('teacher');
        $this->student = $this->reportStudent($faculty, $department, $group);
        $this->institution = Institution::factory()->create();
        $this->departmentId = $department->id;
        $this->manager = $this->userWithPermissions(
            ['diaries.manage'],
            ['department_id' => $this->departmentId],
        );
    }

    private function diaryFor(): Diary
    {
        $assignment = Assignment::factory()->create([
            'student_id' => $this->student->id,
            'institution_id' => $this->institution->id,
            'tutor_id' => $this->tutor->id,
        ]);

        return app(DiaryService::class)->createForAssignment(
            $assignment,
            '2026-01-05',
            '2026-01-18',
            $this->userWithRole('admin'),
        );
    }

    public function test_staff_manage_without_diaries_view_cannot_write(): void
    {
        $diary = $this->diaryFor();
        $week = $diary->weeks()->firstOrFail();
        $week->update(['status' => DiaryWeekStatus::Submitted->value]);

        $external = $this->userWithRole('external_reviewer');
        $reviewerId = $diary->reviewers()->create(['user_id' => $external->id])->id;

        $this->actingAs($this->manager)
            ->patchJson("/api/v1/diaries/{$diary->id}", [
                'starts_on' => '2026-01-05',
                'ends_on' => '2026-01-25',
            ])
            ->assertForbidden();

        $this->actingAs($this->manager)
            ->postJson("/api/v1/diaries/{$diary->id}/publish")
            ->assertForbidden();

        $this->actingAs($this->manager)
            ->postJson("/api/v1/diary-weeks/{$week->id}/check")
            ->assertForbidden();

        $this->actingAs($this->manager)
            ->postJson("/api/v1/diary-weeks/{$week->id}/return", [
                'reviewer_comment' => 'Нужно исправить',
                'until' => CarbonImmutable::today()->addDays(2)->toDateString(),
            ])
            ->assertForbidden();

        $this->actingAs($this->manager)
            ->postJson("/api/v1/diaries/{$diary->id}/reviewers", [
                'user_id' => $this->userWithRole('external_reviewer')->id,
            ])
            ->assertForbidden();

        $this->actingAs($this->manager)
            ->deleteJson("/api/v1/diary-reviewers/{$reviewerId}")
            ->assertForbidden();

        $this->actingAs($this->manager)
            ->post(
                "/api/v1/diaries/{$diary->id}/school-characteristic/file",
                ['file' => UploadedFile::fake()->create('scan.pdf', 100, 'application/pdf')],
                ['Accept' => 'application/json'],
            )
            ->assertForbidden();

        $this->actingAs($this->manager)
            ->deleteJson("/api/v1/diaries/{$diary->id}/school-characteristic/file")
            ->assertForbidden();

        $this->assertSame(DiaryWeekStatus::Submitted, $week->fresh()->status);
        $this->assertNull($diary->fresh()->final_grade);
    }

    public function test_tutor_without_diaries_view_cannot_check_or_return(): void
    {
        $diary = $this->diaryFor();
        $week = $diary->weeks()->firstOrFail();
        $week->update(['status' => DiaryWeekStatus::Submitted->value]);

        $this->revokeRolePermission($this->tutor, 'diaries.view');

        $this->actingAs($this->tutor)
            ->postJson("/api/v1/diary-weeks/{$week->id}/check")
            ->assertForbidden();

        $this->actingAs($this->tutor)
            ->postJson("/api/v1/diary-weeks/{$week->id}/return", [
                'reviewer_comment' => 'Нужно исправить',
                'until' => CarbonImmutable::today()->addDays(2)->toDateString(),
            ])
            ->assertForbidden();

        $this->assertSame(DiaryWeekStatus::Submitted, $week->fresh()->status);
    }

    public function test_week_write_reauthorizes_after_view_is_revoked(): void
    {
        $diary = $this->diaryFor();
        $week = $diary->weeks()->firstOrFail();
        $week->update(['status' => DiaryWeekStatus::Submitted->value]);

        $this->revokeRolePermission($this->tutor, 'diaries.view');

        try {
            app(DiaryWeekService::class)->check($week, null, $this->tutor);
            $this->fail('Ожидалось, что check перепроверит diaries.view под lock.');
        } catch (AuthorizationException) {
            // Expected: week writes re-authorise on the locked row.
        }

        $this->assertSame(DiaryWeekStatus::Submitted, $week->fresh()->status);
    }

    public function test_diary_update_reauthorizes_after_view_is_revoked(): void
    {
        $diary = $this->diaryFor();

        $manager = $this->userWithPermissions(
            ['diaries.view', 'diaries.manage'],
            ['department_id' => $this->departmentId],
        );

        $this->revokeRolePermission($manager, 'diaries.view');

        try {
            app(DiaryService::class)->updateDates($diary, '2026-01-05', '2026-01-25', $manager);
            $this->fail('Ожидалось, что PATCH перепроверит diaries.view под lock.');
        } catch (AuthorizationException) {
            // Expected: diary updates re-authorise on the locked row.
        }

        $this->assertSame('2026-01-18', $diary->fresh()->ends_on->toDateString());
    }

    public function test_period_correction_without_diaries_view_is_forbidden(): void
    {
        $diary = $this->diaryFor();

        $manager = $this->userWithPermissions(
            ['diaries.manage', 'diaries.manage_past_submission'],
            ['department_id' => $this->departmentId],
        );

        $weeks = $diary->weeks()->orderBy('number')->get()
            ->map(static fn (DiaryWeek $week): array => [
                'id' => $week->id,
                'starts_on' => $week->starts_on->toDateString(),
                'ends_on' => $week->ends_on->toDateString(),
            ])
            ->all();

        $this->actingAs($manager)
            ->postJson("/api/v1/diaries/{$diary->id}/period-correction", [
                'weeks' => $weeks,
            ])
            ->assertForbidden();
    }

    public function test_adding_diaries_view_restores_every_staff_write(): void
    {
        $this->grantRolePermission($this->manager, 'diaries.view');

        $dates = $this->diaryFor();

        $this->actingAs($this->manager)
            ->patchJson("/api/v1/diaries/{$dates->id}", [
                'starts_on' => '2026-01-05',
                'ends_on' => '2026-01-25',
            ])
            ->assertOk()
            ->assertJsonPath('data.ends_on', '2026-01-25');

        $external = $this->userWithRole('external_reviewer');

        $reviewerId = $this->actingAs($this->manager)
            ->postJson("/api/v1/diaries/{$dates->id}/reviewers", [
                'user_id' => $external->id,
            ])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($this->manager)
            ->deleteJson("/api/v1/diary-reviewers/{$reviewerId}")
            ->assertNoContent();

        $this->actingAs($this->manager)
            ->post(
                "/api/v1/diaries/{$dates->id}/school-characteristic/file",
                ['file' => UploadedFile::fake()->create('scan.pdf', 100, 'application/pdf')],
                ['Accept' => 'application/json'],
            )
            ->assertOk()
            ->assertJsonPath('data.school_characteristic_file.file_name', 'characteristic.pdf');

        $this->actingAs($this->manager)
            ->deleteJson("/api/v1/diaries/{$dates->id}/school-characteristic/file")
            ->assertOk();

        $review = $this->diaryFor();
        $week = $review->weeks()->firstOrFail();
        $week->update(['status' => DiaryWeekStatus::Submitted->value]);

        $this->actingAs($this->manager)
            ->postJson("/api/v1/diary-weeks/{$week->id}/check")
            ->assertOk()
            ->assertJsonPath('data.status', 'checked');

        $this->actingAs($this->manager)
            ->postJson("/api/v1/diary-weeks/{$week->id}/return", [
                'reviewer_comment' => 'Нужно исправить',
                'until' => CarbonImmutable::today()->addDays(2)->toDateString(),
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'draft');

        $publishable = $this->diaryFor();
        $publishable->weeks()->update(['status' => DiaryWeekStatus::Checked->value]);
        $publishable->reviewers()
            ->where('user_id', $this->tutor->id)
            ->update(['grade' => 80]);

        $this->actingAs($this->manager)
            ->postJson("/api/v1/diaries/{$publishable->id}/publish")
            ->assertOk()
            ->assertJsonPath('data.final_grade', 80);
    }
}
