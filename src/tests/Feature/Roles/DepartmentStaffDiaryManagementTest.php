<?php

declare(strict_types=1);

namespace Tests\Feature\Roles;

use App\Models\Diary;
use App\Models\Institution;
use App\Models\Role;
use App\Models\User;
use App\Support\Rbac\RoleCompatibility;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesReportData;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class DepartmentStaffDiaryManagementTest extends TestCase
{
    use CreatesReportData;
    use CreatesUsers;
    use RefreshDatabase;

    private User $staff;

    private User $student;

    private User $tutor;

    private User $external;

    private Diary $diary;

    private int $departmentId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        Storage::fake('local');

        [$faculty, $department, , $group] = $this->academicUnit('Факультет А');

        $this->departmentId = $department->id;
        $this->tutor = $this->userWithRole('teacher');
        $this->student = $this->reportStudent($faculty, $department, $group);
        $this->external = $this->userWithRole('external_reviewer');
        $this->staff = $this->userWithRole('department_staff', [
            'department_id' => $department->id,
        ]);

        $this->diary = $this->reportDiary(
            $this->student,
            $this->tutor,
            institution: Institution::factory()->create(),
        );

        $this->diary->reviewers()->create(['user_id' => $this->tutor->id]);
    }

    public function test_default_department_staff_role_has_full_diary_management(): void
    {
        $role = Role::findByName('department_staff', 'web');

        $this->assertTrue($role->hasPermissionTo('diaries.view'));
        $this->assertTrue($role->hasPermissionTo('diaries.manage'));
        $this->assertTrue($role->hasPermissionTo('diaries.extend_submission'));
        $this->assertFalse($role->hasPermissionTo('diaries.manage_past_submission'));
        $this->assertFalse($role->hasPermissionTo('diaries.regrade'));
        $this->assertTrue($role->hasPermissionTo('orders.manage'));
        $this->assertTrue($role->hasPermissionTo('assignments.manage'));

        $compatibility = new RoleCompatibility;

        $this->assertTrue($compatibility->canGrant('department_staff', 'diaries.manage'));
        $this->assertTrue($compatibility->canGrant('department_staff', 'diaries.manage_past_submission'));
        $this->assertTrue($compatibility->canGrant('department_staff', 'diaries.regrade'));
    }

    public function test_department_staff_checks_returns_and_manages_reviewers_in_scope(): void
    {
        $submitted = $this->reportWeek($this->diary, 1, 'submitted');
        $checked = $this->reportWeek($this->diary, 2, 'checked');

        $this->actingAs($this->staff)
            ->getJson("/api/v1/diaries/{$this->diary->id}")
            ->assertOk()
            ->assertJsonPath('data.can_manage', true)
            ->assertJsonPath('data.can_manage_reviewers', true)
            ->assertJsonPath('data.can_correct_period', false)
            ->assertJsonPath('data.weeks.0.can_review', true)
            ->assertJsonPath('data.weeks.0.can_return', true);

        $this->actingAs($this->staff)
            ->postJson("/api/v1/diary-weeks/{$submitted->id}/check", ['reviewer_comment' => 'Ок'])
            ->assertOk();

        $this->actingAs($this->staff)
            ->postJson("/api/v1/diary-weeks/{$checked->id}/return", [
                'reviewer_comment' => 'Исправить',
                'until' => CarbonImmutable::today()->addDays(7)->toDateString(),
            ])
            ->assertOk();

        $this->actingAs($this->staff)
            ->postJson("/api/v1/diaries/{$this->diary->id}/reviewers", [
                'user_id' => $this->external->id,
            ])
            ->assertCreated();

        $reviewer = $this->diary->reviewers()->where('user_id', $this->external->id)->firstOrFail();

        $this->actingAs($this->staff)
            ->deleteJson("/api/v1/diary-reviewers/{$reviewer->id}")
            ->assertNoContent();

        $draftDiary = $this->reportDiary(
            $this->student,
            $this->tutor,
            institution: Institution::factory()->create(),
        );

        $this->actingAs($this->staff)
            ->patchJson("/api/v1/diaries/{$draftDiary->id}", [
                'starts_on' => '2026-01-05',
                'ends_on' => '2026-01-11',
            ])
            ->assertOk();

        $this->actingAs($this->staff)
            ->post(
                "/api/v1/diaries/{$this->diary->id}/school-characteristic/file",
                ['file' => UploadedFile::fake()->create('scan.pdf', 100, 'application/pdf')],
                ['Accept' => 'application/json'],
            )
            ->assertOk();
    }

    public function test_department_staff_publishes_a_scoped_diary(): void
    {
        $past = $this->reportDiary(
            $this->student,
            $this->tutor,
            '2026-01-05',
            '2026-01-11',
            institution: Institution::factory()->create(),
        );

        $this->reportWeek($past, 1, 'checked');
        $this->reportReviewer($past, $this->tutor, 80);
        $this->reportReviewer($past, $this->external, 90);

        $this->actingAs($this->staff)
            ->postJson("/api/v1/diaries/{$past->id}/publish")
            ->assertOk()
            ->assertJsonPath('data.final_grade', 85)
            ->assertJsonPath('data.can_manage', false);
    }

    public function test_department_staff_cannot_manage_a_foreign_department_diary(): void
    {
        [$facultyB, $departmentB, , $groupB] = $this->academicUnit('Факультет Б');
        $foreignStudent = $this->reportStudent($facultyB, $departmentB, $groupB, 'Чужой');
        $foreignDiary = $this->reportDiary($foreignStudent, $this->tutor);
        $foreignWeek = $this->reportWeek($foreignDiary, 1, 'submitted');

        $this->actingAs($this->staff)
            ->getJson("/api/v1/diaries/{$foreignDiary->id}")
            ->assertForbidden();

        $this->actingAs($this->staff)
            ->postJson("/api/v1/diary-weeks/{$foreignWeek->id}/check")
            ->assertForbidden();

        $this->actingAs($this->staff)
            ->postJson("/api/v1/diaries/{$foreignDiary->id}/reviewers", [
                'user_id' => $this->external->id,
            ])
            ->assertForbidden();

        $this->actingAs($this->staff)
            ->patchJson("/api/v1/diaries/{$foreignDiary->id}", [
                'starts_on' => '2026-01-05',
                'ends_on' => '2026-01-11',
            ])
            ->assertForbidden();
    }

    public function test_post_activity_permissions_are_matrix_grants_for_department_staff(): void
    {
        $week = $this->reportWeek($this->diary, 1, 'submitted');

        $this->actingAs($this->staff)
            ->postJson("/api/v1/diaries/{$this->diary->id}/period-correction", [
                'weeks' => [[
                    'id' => $week->id,
                    'starts_on' => '2026-01-06',
                    'ends_on' => '2026-01-12',
                ]],
                'reason' => 'Ошибка в датах приказа',
                'confirm' => true,
            ])
            ->assertForbidden();

        $this->grantRolePermission($this->staff, [
            'diaries.manage_past_submission',
            'diaries.regrade',
        ]);

        $this->actingAs($this->staff)
            ->postJson("/api/v1/diaries/{$this->diary->id}/period-correction", [
                'weeks' => [[
                    'id' => $week->id,
                    'starts_on' => '2026-01-06',
                    'ends_on' => '2026-01-12',
                ]],
                'reason' => 'Ошибка в датах приказа',
                'confirm' => true,
            ])
            ->assertOk();

        $this->assertDatabaseHas('audit_logs', ['action' => 'diary.period_corrected']);
    }

    public function test_reseeding_keeps_the_default_diary_manage_grant(): void
    {
        $role = Role::findByName('department_staff', 'web');
        $role->givePermissionTo('diaries.regrade');

        $this->seed(RoleSeeder::class);

        $this->assertTrue($role->fresh()->hasPermissionTo('diaries.manage'));
        $this->assertTrue($role->fresh()->hasPermissionTo('diaries.regrade'));
    }
}
