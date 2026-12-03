<?php

declare(strict_types=1);

namespace Tests\Feature\Roles;

use App\Models\Diary;
use App\Models\Institution;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesReportData;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class DepartmentStaffReadOnlyTest extends TestCase
{
    use CreatesReportData;
    use CreatesUsers;
    use RefreshDatabase;

    private User $admin;

    private User $staff;

    private User $student;

    private User $tutor;

    private User $external;

    private Diary $diary;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        [$faculty, $department, , $group] = $this->academicUnit('Факультет А');

        $this->admin = $this->userWithRole('admin');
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
        $this->diary->reviewers()->create(['user_id' => $this->external->id]);
    }

    public function test_default_department_staff_role_has_no_diary_write_permission(): void
    {
        $role = Role::findByName('department_staff', 'web');

        $this->assertTrue($role->hasPermissionTo('diaries.view'));
        $this->assertFalse($role->hasPermissionTo('diaries.manage'));
        $this->assertTrue($role->hasPermissionTo('orders.manage'));
        $this->assertTrue($role->hasPermissionTo('assignments.manage'));
    }

    public function test_department_staff_diaries_are_read_only(): void
    {
        $week = $this->reportWeek($this->diary, 1, 'submitted');

        $this->actingAs($this->staff)
            ->getJson("/api/v1/diaries/{$this->diary->id}")
            ->assertOk()
            ->assertJsonPath('data.can_manage', false)
            ->assertJsonPath('data.can_manage_reviewers', false)
            ->assertJsonPath('data.can_publish', false)
            ->assertJsonPath('data.can_manage_school_characteristic', false)
            ->assertJsonPath('data.weeks.0.can_review', false)
            ->assertJsonPath('data.weeks.0.can_return', false)
            ->assertJsonPath('data.weeks.0.can_confirm_school', false)
            ->assertJsonPath('data.weeks.0.can_remove_school_confirmation', false);

        $this->actingAs($this->staff)
            ->postJson("/api/v1/diary-weeks/{$week->id}/check", ['reviewer_comment' => 'Ок'])
            ->assertForbidden();

        $this->actingAs($this->staff)
            ->postJson("/api/v1/diary-weeks/{$week->id}/return", [
                'reviewer_comment' => 'Исправить',
                'until' => '2026-03-20',
            ])
            ->assertForbidden();

        $this->actingAs($this->staff)
            ->patchJson("/api/v1/diaries/{$this->diary->id}", [
                'starts_on' => '2026-01-05',
                'ends_on' => '2026-01-18',
            ])
            ->assertForbidden();

        $this->actingAs($this->staff)
            ->postJson("/api/v1/diaries/{$this->diary->id}/reviewers", [
                'user_id' => $this->external->id,
            ])
            ->assertForbidden();

        $this->actingAs($this->staff)
            ->postJson("/api/v1/diaries/{$this->diary->id}/publish")
            ->assertForbidden();

        $this->actingAs($this->staff)
            ->postJson("/api/v1/diary-weeks/{$week->id}/open-submission", ['until' => '2026-03-20'])
            ->assertForbidden();

        $this->actingAs($this->staff)
            ->patchJson("/api/v1/diaries/{$this->diary->id}/school-characteristic", [
                'school_characteristic' => 'Нельзя',
            ])
            ->assertForbidden();
    }

    public function test_role_matrix_cannot_grant_diaries_manage_to_department_staff(): void
    {
        $role = Role::findByName('department_staff', 'web');

        /** @var list<string> $permissions */
        $permissions = $role->permissions()->pluck('name')->all();
        $permissions[] = 'diaries.manage';

        $this->actingAs($this->admin)
            ->putJson('/api/v1/roles/matrix', [
                'matrix' => ['department_staff' => $permissions],
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'role_permission_forbidden');

        $this->assertFalse($role->fresh()->hasPermissionTo('diaries.manage'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'role.matrix_rejected']);
    }

    public function test_reseeding_removes_a_stale_diary_write_grant(): void
    {
        $role = Role::findByName('department_staff', 'web');
        $role->givePermissionTo('diaries.manage');

        $this->seed(RoleSeeder::class);

        $this->assertFalse($role->fresh()->hasPermissionTo('diaries.manage'));
        $this->assertTrue($role->fresh()->hasPermissionTo('diaries.view'));
    }
}
