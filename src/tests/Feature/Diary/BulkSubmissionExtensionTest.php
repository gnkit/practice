<?php

declare(strict_types=1);

namespace Tests\Feature\Diary;

use App\Enums\DiaryWeekStatus;
use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Diary;
use App\Models\Institution;
use App\Models\User;
use App\Services\Diaries\DiaryService;
use App\Support\Rbac\RoleCompatibility;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

/**
 * 093 — group submission-window extension for staff positions.
 */
class BulkSubmissionExtensionTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    private User $admin;

    private User $tutor;

    private Institution $institution;

    private Department $ownDepartment;

    private Department $otherDepartment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $this->admin = $this->userWithRole('admin');
        $this->tutor = $this->userWithRole('teacher');
        $this->institution = Institution::factory()->create();
        $this->ownDepartment = Department::factory()->create(['name_ru' => 'Кафедра продлений']);
        $this->otherDepartment = Department::factory()->create(['name_ru' => 'Чужая кафедра']);
    }

    /**
     * A fully overdue two-week diary: both weeks are closed drafts.
     */
    private function overdueDiary(User $student): Diary
    {
        $assignment = Assignment::factory()->create([
            'student_id' => $student->id,
            'institution_id' => $this->institution->id,
            'tutor_id' => $this->tutor->id,
        ]);

        return app(DiaryService::class)->createForAssignment(
            $assignment,
            CarbonImmutable::today()->subDays(20)->toDateString(),
            CarbonImmutable::today()->subDays(8)->toDateString(),
            $this->admin,
        );
    }

    private function studentAt(Department $department): User
    {
        return $this->userWithRole('student', ['department_id' => $department->id]);
    }

    /**
     * @param  list<int>  $diaryIds
     * @param  array<string, mixed>  $overrides
     */
    private function bulk(User $actor, array $diaryIds, array $overrides = []): TestResponse
    {
        $payload = array_merge([
            'diary_ids' => $diaryIds,
            'until' => CarbonImmutable::today()->addDays(7)->toDateString(),
            'reason' => 'Продление для группы по приказу',
        ], $overrides);

        return $this->actingAs($actor)->postJson('/api/v1/diaries/open-submission/bulk', $payload);
    }

    public function test_department_staff_bulk_opens_all_closed_draft_weeks(): void
    {
        $first = $this->overdueDiary($this->studentAt($this->ownDepartment));
        $second = $this->overdueDiary($this->studentAt($this->ownDepartment));
        $staff = $this->userWithRole('department_staff', [
            'department_id' => $this->ownDepartment->id,
        ]);
        $until = CarbonImmutable::today()->addDays(7)->toDateString();

        $this->bulk($staff, [$first->id, $second->id], ['until' => $until])
            ->assertOk()
            ->assertJsonPath('data.opened', 4)
            ->assertJsonPath('data.skipped', [])
            ->assertJsonCount(4, 'data.weeks');

        foreach ([$first, $second] as $diary) {
            foreach ($diary->fresh()->weeks as $week) {
                $this->assertSame($until, $week->submission_open_until?->toDateString());
            }
        }

        // One audit row per week, each with the shared reason and source.
        $audits = AuditLog::query()
            ->where('action', 'week.submission_opened')
            ->whereIn('entity_id', $first->weeks->pluck('id')->merge($second->weeks->pluck('id')))
            ->get();

        $this->assertCount(4, $audits);

        foreach ($audits as $audit) {
            $this->assertSame($staff->id, $audit->user_id);
            // MySQL normalises JSON object key order, so compare canonically.
            $this->assertEqualsCanonicalizing([
                'submission_open_until' => $until,
                'reason' => 'Продление для группы по приказу',
                'source' => 'bulk',
                'previous_until' => null,
            ], $audit->after);
        }
    }

    public function test_bulk_skips_diaries_without_eligible_weeks(): void
    {
        $eligible = $this->overdueDiary($this->studentAt($this->ownDepartment));

        $submitted = $this->overdueDiary($this->studentAt($this->ownDepartment));
        $submitted->weeks->each(
            fn ($week) => $week->update(['status' => DiaryWeekStatus::Submitted->value]),
        );

        $extended = $this->overdueDiary($this->studentAt($this->ownDepartment));
        $extended->weeks->each(
            fn ($week) => $week->update([
                'submission_open_until' => CarbonImmutable::today()->addDays(2)->toDateString(),
            ]),
        );

        $response = $this->bulk($this->admin, [$eligible->id, $submitted->id, $extended->id])
            ->assertOk()
            ->assertJsonPath('data.opened', 2);

        $this->assertEqualsCanonicalizing([
            ['diary_id' => $submitted->id, 'reason' => 'no_closed_draft_weeks'],
            ['diary_id' => $extended->id, 'reason' => 'no_closed_draft_weeks'],
        ], $response->json('data.skipped'));

        foreach ($submitted->fresh()->weeks as $week) {
            $this->assertNull($week->submission_open_until);
            $this->assertSame(DiaryWeekStatus::Submitted, $week->status);
        }

        foreach ($extended->fresh()->weeks as $week) {
            $this->assertSame(
                CarbonImmutable::today()->addDays(2)->toDateString(),
                $week->submission_open_until?->toDateString(),
            );
        }
    }

    public function test_bulk_with_only_ineligible_weeks_returns_422(): void
    {
        $submitted = $this->overdueDiary($this->studentAt($this->ownDepartment));
        $submitted->weeks->each(
            fn ($week) => $week->update(['status' => DiaryWeekStatus::Checked->value]),
        );

        $this->bulk($this->admin, [$submitted->id])
            ->assertStatus(422)
            ->assertJsonPath('code', 'no_eligible_weeks');

        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'week.submission_opened',
        ]);

        foreach ($submitted->fresh()->weeks as $week) {
            $this->assertNull($week->submission_open_until);
        }
    }

    public function test_bulk_never_touches_published_diaries(): void
    {
        $published = $this->overdueDiary($this->studentAt($this->ownDepartment));
        $published->update(['final_grade' => 90.0]);

        $this->bulk($this->admin, [$published->id])
            ->assertStatus(422)
            ->assertJsonPath('code', 'no_eligible_weeks');

        foreach ($published->fresh()->weeks as $week) {
            $this->assertNull($week->submission_open_until);
        }
    }

    public function test_bulk_rejects_one_out_of_scope_diary_without_writes(): void
    {
        $scoped = $this->overdueDiary($this->studentAt($this->ownDepartment));
        $foreign = $this->overdueDiary($this->studentAt($this->otherDepartment));
        $staff = $this->userWithRole('department_staff', [
            'department_id' => $this->ownDepartment->id,
        ]);

        $this->bulk($staff, [$scoped->id, $foreign->id])
            ->assertForbidden()
            ->assertJsonPath('message', __('messages.diaries.not_visible'))
            ->assertJsonPath('code', 'diary_not_available');

        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'week.submission_opened',
        ]);

        foreach ($scoped->fresh()->weeks as $week) {
            $this->assertNull($week->submission_open_until);
        }

        foreach ($foreign->fresh()->weeks as $week) {
            $this->assertNull($week->submission_open_until);
        }
    }

    public function test_bulk_rejects_a_missing_diary_id(): void
    {
        $scoped = $this->overdueDiary($this->studentAt($this->ownDepartment));
        $staff = $this->userWithRole('department_staff', [
            'department_id' => $this->ownDepartment->id,
        ]);

        $this->bulk($staff, [$scoped->id, $scoped->id + 1000])
            ->assertForbidden()
            ->assertJsonPath('code', 'diary_not_available');

        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'week.submission_opened',
        ]);
    }

    public function test_bulk_repeats_an_expired_extension_for_another_week(): void
    {
        $expired = $this->overdueDiary($this->studentAt($this->ownDepartment));
        $previous = CarbonImmutable::today()->subDays(2)->toDateString();
        $expired->weeks->each(
            fn ($week) => $week->update(['submission_open_until' => $previous]),
        );
        $until = CarbonImmutable::today()->addDays(7)->toDateString();

        $this->bulk($this->admin, [$expired->id], ['until' => $until])
            ->assertOk()
            ->assertJsonPath('data.opened', 2);

        foreach ($expired->fresh()->weeks as $week) {
            $this->assertSame($until, $week->submission_open_until?->toDateString());
        }

        $audit = AuditLog::query()
            ->where('action', 'week.submission_opened')
            ->orderBy('id')
            ->firstOrFail();

        $this->assertSame($previous, $audit->after['previous_until']);
        $this->assertSame('bulk', $audit->after['source']);
    }

    public function test_bulk_mixed_submitted_and_draft_weeks_opens_only_drafts(): void
    {
        $diary = $this->overdueDiary($this->studentAt($this->ownDepartment));
        $submitted = $diary->weeks->first();
        $submitted->update(['status' => DiaryWeekStatus::Submitted->value]);

        $until = CarbonImmutable::today()->addDays(7)->toDateString();

        $this->bulk($this->admin, [$diary->id], ['until' => $until])
            ->assertOk()
            ->assertJsonPath('data.opened', 1)
            ->assertJsonPath('data.weeks.0.id', $diary->weeks->last()->id);

        $this->assertNull($submitted->fresh()->submission_open_until);
        $this->assertSame(
            $until,
            $diary->fresh()->weeks->last()->submission_open_until?->toDateString(),
        );
    }

    public function test_bulk_is_not_available_to_tutors_students_or_plain_deans(): void
    {
        $diary = $this->overdueDiary($this->studentAt($this->ownDepartment));

        $this->bulk($this->tutor, [$diary->id])->assertForbidden();
        $this->bulk($this->studentAt($this->ownDepartment), [$diary->id])->assertForbidden();

        $dean = $this->userWithRole('dean', ['faculty_id' => $this->ownDepartment->faculty_id]);
        $this->bulk($dean, [$diary->id])->assertForbidden();
    }

    public function test_bulk_works_for_a_staff_role_with_diaries_manage(): void
    {
        $diary = $this->overdueDiary($this->studentAt($this->ownDepartment));
        $dean = $this->userWithRole('dean', ['faculty_id' => $this->ownDepartment->faculty_id]);
        $this->grantRolePermission($dean, 'diaries.manage');

        $this->bulk($dean, [$diary->id])
            ->assertOk()
            ->assertJsonPath('data.opened', 2);
    }

    public function test_bulk_works_for_a_custom_role_with_the_narrow_permission(): void
    {
        $diary = $this->overdueDiary($this->studentAt($this->ownDepartment));
        $clerk = $this->userWithPermissions(
            ['diaries.view', 'diaries.extend_submission'],
            ['department_id' => $this->ownDepartment->id],
        );

        $this->bulk($clerk, [$diary->id])
            ->assertOk()
            ->assertJsonPath('data.opened', 2);
    }

    public function test_scoped_extend_role_reads_and_extends_its_diaries(): void
    {
        $diary = $this->overdueDiary($this->studentAt($this->ownDepartment));
        $clerk = $this->userWithPermissions(
            ['diaries.view', 'diaries.extend_submission'],
            ['department_id' => $this->ownDepartment->id],
        );

        // No orders.view / diaries.manage: the narrow permission still opens
        // the scoped read path, so the SPA list and card work.
        $this->actingAs($clerk)
            ->getJson('/api/v1/diaries')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);

        $this->actingAs($clerk)
            ->getJson("/api/v1/diaries/{$diary->id}")
            ->assertOk()
            ->assertJsonPath('data.can_extend_submission', true)
            ->assertJsonPath('data.weeks.0.can_open_submission', true);

        $this->bulk($clerk, [$diary->id])->assertOk();
    }

    public function test_extend_without_diaries_view_is_rejected(): void
    {
        $diary = $this->overdueDiary($this->studentAt($this->ownDepartment));
        $clerk = $this->userWithPermissions(
            ['diaries.extend_submission'],
            ['department_id' => $this->ownDepartment->id],
        );

        $this->bulk($clerk, [$diary->id])->assertForbidden();

        $this->actingAs($clerk)
            ->postJson("/api/v1/diary-weeks/{$diary->weeks->first()->id}/open-submission", [
                'until' => CarbonImmutable::today()->addDays(7)->toDateString(),
                'reason' => 'Продление для группы по приказу',
            ])
            ->assertForbidden();
    }

    public function test_diary_resource_exposes_can_extend_submission(): void
    {
        $diary = $this->overdueDiary($this->studentAt($this->ownDepartment));
        $staff = $this->userWithRole('department_staff', [
            'department_id' => $this->ownDepartment->id,
        ]);
        $foreign = $this->userWithRole('department_staff', [
            'department_id' => $this->otherDepartment->id,
        ]);

        $this->actingAs($staff)
            ->getJson("/api/v1/diaries/{$diary->id}")
            ->assertOk()
            ->assertJsonPath('data.can_extend_submission', true);

        $this->actingAs($foreign)
            ->getJson("/api/v1/diaries/{$diary->id}")
            ->assertForbidden();

        $diary->update(['final_grade' => 80.0]);

        $this->actingAs($staff)
            ->getJson("/api/v1/diaries/{$diary->id}")
            ->assertOk()
            ->assertJsonPath('data.can_extend_submission', false);
    }

    public function test_bulk_requires_a_reason_and_limits_it(): void
    {
        $diary = $this->overdueDiary($this->studentAt($this->ownDepartment));

        $this->bulk($this->admin, [$diary->id], ['reason' => null])
            ->assertStatus(422)
            ->assertJsonValidationErrors('reason');

        $this->bulk($this->admin, [$diary->id], ['reason' => 'мало'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('reason');

        $this->bulk($this->admin, [$diary->id], ['reason' => str_repeat('причина ', 101)])
            ->assertStatus(422)
            ->assertJsonValidationErrors('reason');

        $this->bulk($this->admin, [$diary->id], ['until' => CarbonImmutable::today()->subDay()->toDateString()])
            ->assertStatus(422)
            ->assertJsonValidationErrors('until');

        $this->bulk($this->admin, [$diary->id], ['until' => CarbonImmutable::today()->addDays(8)->toDateString()])
            ->assertStatus(422)
            ->assertJsonValidationErrors('until');

        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'week.submission_opened',
        ]);
    }

    public function test_bulk_validates_the_selection_shape(): void
    {
        $this->bulk($this->admin, [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('diary_ids');

        $this->bulk($this->admin, array_fill(0, 101, 1))
            ->assertStatus(422)
            ->assertJsonValidationErrors('diary_ids');

        $this->bulk($this->admin, [1, 1])
            ->assertStatus(422)
            ->assertJsonValidationErrors('diary_ids.1');

        $this->bulk($this->admin, [0])
            ->assertStatus(422)
            ->assertJsonValidationErrors('diary_ids.0');

        $this->bulk($this->admin, [-5])
            ->assertStatus(422)
            ->assertJsonValidationErrors('diary_ids.0');
    }

    public function test_bulk_reuses_the_week_flags_in_the_response(): void
    {
        $diary = $this->overdueDiary($this->studentAt($this->ownDepartment));

        $response = $this->bulk($this->admin, [$diary->id])->assertOk();

        $weeks = $response->json('data.weeks');

        $this->assertCount(2, $weeks);
        $this->assertTrue($weeks[0]['is_open_for_submission']);
        $this->assertSame(
            CarbonImmutable::today()->addDays(7)->toDateString(),
            $weeks[0]['submission_open_until'],
        );
    }

    public function test_role_matrix_can_grant_the_narrow_permission_to_staff_positions_only(): void
    {
        $compatibility = new RoleCompatibility;

        $this->assertTrue($compatibility->canGrant('department_head', 'diaries.extend_submission'));
        $this->assertTrue($compatibility->canGrant('department_staff', 'diaries.extend_submission'));
        $this->assertFalse($compatibility->canGrant('teacher', 'diaries.extend_submission'));
        $this->assertFalse($compatibility->canGrant('student', 'diaries.extend_submission'));
        $this->assertFalse($compatibility->canGrant('external_reviewer', 'diaries.extend_submission'));
    }
}
