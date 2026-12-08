<?php

declare(strict_types=1);

namespace Tests\Feature\Diary;

use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\Diary;
use App\Models\Institution;
use App\Models\User;
use App\Services\Diaries\DiaryService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesReportData;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class DiaryPeriodPreviewTest extends TestCase
{
    use CreatesReportData;
    use CreatesUsers;
    use RefreshDatabase;

    private User $admin;

    private User $tutor;

    private User $student;

    private User $external;

    private Institution $institution;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $this->admin = $this->userWithRole('admin');
        $this->tutor = $this->userWithRole('teacher');
        $this->student = $this->userWithRole('student');
        $this->external = $this->userWithRole('external_reviewer');
        $this->institution = Institution::factory()->create();
    }

    private function diaryForStudent(
        User $student,
        string $startsOn = '2026-01-05',
        string $endsOn = '2026-02-01',
    ): Diary {
        $assignment = Assignment::factory()->create([
            'student_id' => $student->id,
            'institution_id' => $this->institution->id,
            'tutor_id' => $this->tutor->id,
        ]);

        $diary = app(DiaryService::class)->createForAssignment(
            $assignment,
            $startsOn,
            $endsOn,
            $this->admin,
        );

        $diary->reviewers()->firstOrCreate(['user_id' => $this->external->id]);

        return $diary->load('weeks');
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return TestResponse<JsonResponse>
     */
    private function preview(Diary $diary, array $payload, ?User $actor = null): TestResponse
    {
        return $this->actingAs($actor ?? $this->admin)
            ->postJson("/api/v1/diaries/{$diary->id}/period-correction/preview", $payload);
    }

    /**
     * @return list<array{id: int, starts_on: string, ends_on: string}>
     */
    private function storedWeeks(Diary $diary): array
    {
        /** @var list<array{id: int, starts_on: string, ends_on: string}> $rows */
        $rows = array_values($diary->weeks()
            ->orderBy('number')
            ->get()
            ->map(static fn ($week): array => [
                'id' => $week->id,
                'starts_on' => $week->starts_on->toDateString(),
                'ends_on' => $week->ends_on->toDateString(),
            ])
            ->all());

        return $rows;
    }

    public function test_preview_returns_contiguous_dates_and_writes_nothing(): void
    {
        $diary = $this->diaryForStudent($this->student);
        $firstWeek = $diary->weeks()->orderBy('number')->firstOrFail();
        $beforeWeeks = $this->storedWeeks($diary);
        $beforeAudit = AuditLog::query()->count();

        $this->preview($diary, [
            'starts_on' => '2026-02-02',
            'ends_on' => '2026-03-01',
        ])
            ->assertOk()
            ->assertJsonCount(4, 'data.weeks')
            ->assertJsonPath('data.weeks.0.id', $firstWeek->id)
            ->assertJsonPath('data.weeks.0.starts_on', '2026-02-02')
            ->assertJsonPath('data.weeks.0.ends_on', '2026-02-08')
            ->assertJsonPath('data.weeks.3.starts_on', '2026-02-23')
            ->assertJsonPath('data.weeks.3.ends_on', '2026-03-01')
            ->assertJsonPath('data.weeks.1.starts_on', '2026-02-09');

        $this->assertSame($beforeWeeks, $this->storedWeeks($diary));
        $this->assertSame($beforeAudit, AuditLog::query()->count());
    }

    public function test_preview_without_an_end_generates_full_weeks(): void
    {
        $diary = $this->diaryForStudent($this->student);

        $this->preview($diary, ['starts_on' => '2026-02-02'])
            ->assertOk()
            ->assertJsonCount(4, 'data.weeks')
            ->assertJsonPath('data.weeks.0.starts_on', '2026-02-02')
            ->assertJsonPath('data.weeks.0.ends_on', '2026-02-08')
            ->assertJsonPath('data.weeks.3.starts_on', '2026-02-23')
            ->assertJsonPath('data.weeks.3.ends_on', '2026-03-01');
    }

    public function test_preview_rejects_a_different_week_count(): void
    {
        $diary = $this->diaryForStudent($this->student);

        $this->preview($diary, [
            'starts_on' => '2026-02-02',
            'ends_on' => '2026-03-08',
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'week_count_mismatch')
            ->assertJsonPath(
                'message',
                __('messages.diaries.correction_week_count_mismatch'),
            );
    }

    public function test_published_diary_preview_is_locked(): void
    {
        $diary = $this->diaryForStudent($this->student);
        $diary->update(['final_grade' => 85]);

        $this->preview($diary, ['starts_on' => '2026-02-02'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'published_period_locked');
    }

    public function test_scoped_staff_can_preview_and_a_foreign_actor_gets_403(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Факультет А');
        $student = $this->reportStudent($faculty, $department, $group);
        $dean = $this->userWithRole('dean', ['faculty_id' => $faculty->id]);
        $head = $this->userWithRole('department_head', ['department_id' => $department->id]);
        $staff = $this->userWithRole('department_staff', ['department_id' => $department->id]);
        $diary = $this->diaryForStudent($student);

        foreach ([$dean, $head, $staff] as $actor) {
            $this->preview($diary, ['starts_on' => '2026-02-02'], $actor)
                ->assertOk()
                ->assertJsonPath('data.weeks.0.starts_on', '2026-02-02');
        }

        $this->revokeRolePermission($staff, 'diaries.manage_past_submission');
        $this->preview($diary, ['starts_on' => '2026-02-02'], $staff)
            ->assertForbidden();

        [$facultyB] = $this->academicUnit('Факультет Б');
        $foreignDean = $this->userWithRole('dean', ['faculty_id' => $facultyB->id]);

        $this->preview($diary, ['starts_on' => '2026-02-02'], $foreignDean)
            ->assertForbidden();
        $this->preview($diary, ['starts_on' => '2026-02-02'], $this->tutor)
            ->assertForbidden();
        $this->preview($diary, ['starts_on' => '2026-02-02'], $this->student)
            ->assertForbidden();
    }

    public function test_preview_can_drop_a_trailing_week_without_deleting_it(): void
    {
        $diary = $this->diaryForStudent($this->student);
        $lastWeek = $diary->weeks()->reorder('number', 'desc')->firstOrFail();
        $secondLastWeek = $diary->weeks()->reorder('number', 'desc')->skip(1)->firstOrFail();
        $before = $this->storedWeeks($diary);

        $this->preview($diary, [
            'starts_on' => '2026-01-05',
            'delete_week_ids' => [$lastWeek->id],
        ])
            ->assertOk()
            ->assertJsonCount(3, 'data.weeks')
            ->assertJsonPath('data.weeks.2.id', $secondLastWeek->id)
            ->assertJsonPath('data.weeks.2.ends_on', '2026-01-25');

        $this->assertSame($before, $this->storedWeeks($diary));
    }

    public function test_preview_can_append_weeks_and_returns_them_without_ids(): void
    {
        $diary = $this->diaryForStudent($this->student);
        $before = $this->storedWeeks($diary);

        $this->preview($diary, [
            'starts_on' => '2026-01-05',
            'add_weeks' => [
                ['starts_on' => '2026-02-02', 'ends_on' => '2026-02-08'],
            ],
        ])
            ->assertOk()
            ->assertJsonCount(5, 'data.weeks')
            ->assertJsonPath('data.weeks.4.id', null)
            ->assertJsonPath('data.weeks.4.number', 5)
            ->assertJsonPath('data.weeks.4.starts_on', '2026-02-02')
            ->assertJsonPath('data.weeks.4.ends_on', '2026-02-08');

        $this->assertSame($before, $this->storedWeeks($diary));
    }

    public function test_final_correction_accepts_preview_output(): void
    {
        $diary = $this->diaryForStudent($this->student);

        $preview = $this->preview($diary, [
            'starts_on' => '2026-02-02',
            'ends_on' => '2026-03-01',
        ])->assertOk()->json('data.weeks');

        $weeks = array_map(static fn (array $week): array => [
            'id' => $week['id'],
            'starts_on' => $week['starts_on'],
            'ends_on' => $week['ends_on'],
        ], $preview);

        $this->actingAs($this->admin)
            ->postJson("/api/v1/diaries/{$diary->id}/period-correction", [
                'weeks' => $weeks,
            ])
            ->assertOk()
            ->assertJsonPath('data.starts_on', '2026-02-02')
            ->assertJsonPath('data.ends_on', '2026-03-01');

        $this->assertDatabaseHas('diaries', [
            'id' => $diary->id,
            'starts_on' => '2026-02-02',
            'ends_on' => '2026-03-01',
        ]);
    }
}
