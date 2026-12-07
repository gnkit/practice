<?php

declare(strict_types=1);

namespace Tests\Feature\Roles;

use App\Models\Role;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class RoleMatrixGuardTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    /**
     * @param  array<string, list<string>>  $matrix
     */
    private function saveMatrix(array $matrix): TestResponse
    {
        return $this->actingAs($this->userWithRole('admin'))
            ->putJson('/api/v1/roles/matrix', ['matrix' => $matrix]);
    }

    public function test_student_cannot_receive_a_staff_permission(): void
    {
        $this->saveMatrix([
            'student' => ['diaries.view', 'users.view'],
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'role_permission_forbidden');

        $this->assertFalse(Role::findByName('student', 'web')->hasPermissionTo('users.view'));
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'role.matrix_rejected',
            'entity_type' => Role::class,
        ]);
    }

    public function test_external_reviewer_cannot_receive_write_permissions(): void
    {
        $this->saveMatrix([
            'external_reviewer' => ['diaries.view', 'diaries.manage'],
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'role_permission_forbidden');
    }

    public function test_staff_positions_can_receive_scoped_writes(): void
    {
        $this->saveMatrix([
            'dean' => [
                'reference.view',
                'users.view',
                'orders.view',
                'orders.manage',
                'assignments.manage',
                'diaries.view',
                'diaries.manage',
                'diaries.manage_past_submission',
                'diaries.regrade',
            ],
        ])->assertOk();

        Role::create(['name' => 'career_center', 'guard_name' => 'web']);

        $this->saveMatrix([
            'career_center' => [
                'reference.view',
                'orders.manage',
                'assignments.manage',
                'diaries.manage_past_submission',
                'diaries.regrade',
            ],
        ])->assertOk();

        $this->assertTrue(Role::findByName('dean', 'web')->hasPermissionTo('orders.manage'));
        $this->assertTrue(Role::findByName('dean', 'web')->hasPermissionTo('diaries.regrade'));
        $this->assertTrue(Role::findByName('career_center', 'web')->hasPermissionTo('orders.manage'));
        $this->assertTrue(Role::findByName('career_center', 'web')->hasPermissionTo('diaries.manage_past_submission'));
    }

    public function test_teacher_cannot_receive_scoped_writes(): void
    {
        $this->saveMatrix([
            'teacher' => ['diaries.view', 'diaries.manage'],
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'role_permission_forbidden');
    }

    public function test_non_admin_role_cannot_receive_admin_only_writes(): void
    {
        $this->saveMatrix([
            'dean' => ['reference.view', 'users.view', 'users.manage'],
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'role_permission_forbidden');

        Role::create(['name' => 'career_center', 'guard_name' => 'web']);

        $this->saveMatrix([
            'career_center' => ['orders.view', 'reference.manage'],
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'role_permission_forbidden');
    }

    public function test_department_staff_can_receive_full_diary_write_set(): void
    {
        $role = Role::findByName('department_staff', 'web');

        /** @var list<string> $permissions */
        $permissions = $role->permissions()->pluck('name')->all();
        $permissions[] = 'diaries.manage';

        $this->saveMatrix([
            'department_staff' => $permissions,
        ])->assertOk();

        $this->assertTrue($role->fresh()->hasPermissionTo('diaries.manage'));

        $this->saveMatrix([
            'department_staff' => [
                'diaries.view',
                'diaries.manage',
                'diaries.manage_past_submission',
                'diaries.regrade',
            ],
        ])->assertOk();

        $this->assertTrue($role->fresh()->hasPermissionTo('diaries.manage_past_submission'));
        $this->assertTrue($role->fresh()->hasPermissionTo('diaries.regrade'));
    }

    public function test_view_all_is_allowed_for_staff_roles(): void
    {
        $this->saveMatrix([
            'dean' => ['users.view', 'users.view_all', 'orders.view', 'orders.view_all'],
        ])->assertOk();

        $dean = Role::findByName('dean', 'web');
        $this->assertTrue($dean->hasPermissionTo('users.view_all'));
        $this->assertTrue($dean->hasPermissionTo('orders.view_all'));
    }

    public function test_view_all_is_allowed_for_custom_roles(): void
    {
        Role::create(['name' => 'career_center', 'guard_name' => 'web']);

        $this->saveMatrix([
            'career_center' => ['orders.view', 'orders.view_all', 'reports.view', 'reports.view_all'],
        ])->assertOk();

        $role = Role::findByName('career_center', 'web');
        $this->assertTrue($role->hasPermissionTo('orders.view_all'));
        $this->assertTrue($role->hasPermissionTo('reports.view_all'));
    }

    public function test_orders_view_own_permission_is_gone(): void
    {
        $this->saveMatrix([
            'student' => ['diaries.view', 'orders.view_own'],
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('matrix.student.1');

        $this->assertFalse(
            Role::findByName('student', 'web')
                ->permissions()
                ->where('name', 'orders.view_own')
                ->exists(),
        );
    }

    public function test_student_and_external_allowed_sets_are_saved(): void
    {
        $this->saveMatrix([
            'student' => ['diaries.view'],
            'external_reviewer' => ['diaries.view'],
        ])->assertOk();

        $this->assertTrue(Role::findByName('student', 'web')->hasPermissionTo('diaries.view'));
        $this->assertTrue(Role::findByName('external_reviewer', 'web')->hasPermissionTo('diaries.view'));
    }

    public function test_admin_permissions_cannot_be_reduced(): void
    {
        $this->saveMatrix([
            'admin' => ['roles.manage'],
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'admin_role_immutable');

        $admin = Role::findByName('admin', 'web');
        $this->assertTrue($admin->hasPermissionTo('roles.manage'));
        $this->assertTrue($admin->hasPermissionTo('users.manage'));
        $this->assertTrue($admin->hasPermissionTo('orders.manage'));
    }

    public function test_non_admin_cannot_receive_roles_view(): void
    {
        $this->saveMatrix([
            'dean' => ['reference.view', 'users.view', 'roles.view'],
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'role_permission_forbidden');
    }

    public function test_rejected_matrix_does_not_change_permissions(): void
    {
        $student = Role::findByName('student', 'web');
        $before = $student->permissions()->pluck('name')->sort()->values()->all();

        $this->saveMatrix([
            'student' => ['diaries.view', 'users.manage'],
        ])->assertStatus(422);

        $after = $student->fresh()->permissions()->pluck('name')->sort()->values()->all();

        $this->assertSame($before, $after);
    }

    public function test_legacy_forbidden_permission_can_be_removed_through_the_matrix(): void
    {
        // Simulate old data: the write permission was granted before the
        // guardrail existed. The matrix must accept the cleaned set (092).
        $teacher = Role::findByName('teacher', 'web');
        $teacher->syncPermissions(['diaries.view', 'diaries.manage']);

        $this->saveMatrix([
            'teacher' => ['diaries.view'],
        ])->assertOk();

        $teacher = $teacher->fresh();

        $this->assertTrue($teacher->hasPermissionTo('diaries.view'));
        $this->assertFalse($teacher->hasPermissionTo('diaries.manage'));
    }

    public function test_legacy_forbidden_permission_cannot_be_regranted(): void
    {
        $teacher = Role::findByName('teacher', 'web');
        $teacher->syncPermissions(['diaries.view', 'diaries.manage']);

        $this->saveMatrix([
            'teacher' => ['diaries.view', 'diaries.manage', 'orders.manage'],
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'role_permission_forbidden');

        $this->assertTrue($teacher->fresh()->hasPermissionTo('diaries.manage'));
    }
}
