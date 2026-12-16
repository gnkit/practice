<?php

declare(strict_types=1);

namespace Tests\Feature\Roles;

use App\Models\Role;
use App\Models\User;
use App\Support\Rbac\PermissionCatalog;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class RoleTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_admin_lists_roles_with_labels_and_counts(): void
    {
        $this->userWithRole('student');

        $response = $this->actingAs($this->userWithRole('admin'))
            ->getJson('/api/v1/roles')
            ->assertOk();

        $student = collect($response->json('data'))->firstWhere('name', 'student');

        $this->assertSame('Студент', $student['label']);
        $this->assertTrue($student['is_system']);
        $this->assertSame(1, $student['users_count']);
    }

    public function test_roles_are_listed_in_priority_order_with_custom_roles_last(): void
    {
        Role::create(['name' => 'zzz_custom', 'guard_name' => 'web']);
        Role::create(['name' => 'aaa_custom', 'guard_name' => 'web']);

        $response = $this->actingAs($this->userWithRole('admin'))
            ->getJson('/api/v1/roles')
            ->assertOk();

        $this->assertSame([
            'admin',
            'rector',
            'vice_rector',
            'dean',
            'department_head',
            'department_staff',
            'academic_office',
            'teacher',
            'student',
            'external_reviewer',
            'aaa_custom',
            'zzz_custom',
        ], array_column($response->json('data'), 'name'));
    }

    public function test_permission_catalog_is_grouped(): void
    {
        $response = $this->actingAs($this->userWithRole('admin'))
            ->getJson('/api/v1/permissions')
            ->assertOk();

        $groups = $response->json('data');
        $keys = array_column($groups, 'key');

        $this->assertContains('reference', $keys);
        $this->assertContains('users', $keys);
        $this->assertContains('roles', $keys);
        $this->assertContains('audit', $keys);
    }

    public function test_roles_include_server_driven_grantable_permissions(): void
    {
        $response = $this->actingAs($this->userWithRole('admin'))
            ->getJson('/api/v1/roles')
            ->assertOk();

        $byName = collect($response->json('data'))->keyBy('name');

        $this->assertSame(['diaries.view'], $byName['student']['grantable_permissions']);
        $this->assertSame(
            ['diaries.view'],
            $byName['external_reviewer']['grantable_permissions'],
        );
        $this->assertSame(PermissionCatalog::names(), $byName['admin']['grantable_permissions']);

        $dean = $byName['dean']['grantable_permissions'];
        $this->assertContains('orders.manage', $dean);
        $this->assertContains('assignments.manage', $dean);
        $this->assertContains('diaries.manage', $dean);
        $this->assertContains('diaries.manage_past_submission', $dean);
        $this->assertContains('diaries.regrade', $dean);
        $this->assertNotContains('roles.manage', $dean);
        $this->assertNotContains('roles.view', $dean);

        $teacher = $byName['teacher']['grantable_permissions'];
        $this->assertNotContains('orders.manage', $teacher);
        $this->assertNotContains('assignments.manage', $teacher);
        $this->assertNotContains('diaries.manage', $teacher);
        $this->assertNotContains('diaries.regrade', $teacher);
        $this->assertContains('diaries.view', $teacher);

        $departmentStaff = $byName['department_staff']['grantable_permissions'];
        $this->assertContains('diaries.manage', $departmentStaff);
        $this->assertContains('diaries.manage_past_submission', $departmentStaff);
        $this->assertContains('diaries.regrade', $departmentStaff);
        $this->assertContains('orders.manage', $departmentStaff);
        $this->assertContains('assignments.manage', $departmentStaff);

        $this->assertContains('diaries.extend_submission', $dean);
        $this->assertContains('diaries.extend_submission', $departmentStaff);
        $this->assertNotContains('diaries.extend_submission', $teacher);
    }

    public function test_legacy_permission_stays_listed_but_is_not_grantable(): void
    {
        $teacher = Role::findByName('teacher', 'web');
        $teacher->syncPermissions(['diaries.view', 'diaries.manage']);

        $response = $this->actingAs($this->userWithRole('admin'))
            ->getJson('/api/v1/roles')
            ->assertOk();

        $teacher = collect($response->json('data'))->firstWhere('name', 'teacher');

        $this->assertContains('diaries.manage', $teacher['permissions']);
        $this->assertNotContains('diaries.manage', $teacher['grantable_permissions']);
    }

    public function test_admin_creates_a_custom_role(): void
    {
        $response = $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/roles', ['name' => 'Бухгалтер'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Бухгалтер')
            ->assertJsonPath('data.label', 'Бухгалтер')
            ->assertJsonPath('data.is_system', false)
            ->assertJsonPath('data.permissions', []);

        $this->assertDatabaseHas('audit_logs', ['action' => 'role.created']);
        $this->assertNotNull($response->json('data.id'));
    }

    public function test_role_name_must_be_unique_and_safe(): void
    {
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->postJson('/api/v1/roles', ['name' => 'Бухгалтер'])
            ->assertCreated();

        $this->actingAs($admin)
            ->postJson('/api/v1/roles', ['name' => 'Бухгалтер'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('name');

        $this->actingAs($admin)
            ->postJson('/api/v1/roles', ['name' => 'Плохое!Имя'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('name');
    }

    public function test_admin_renames_a_custom_role(): void
    {
        $role = Role::create(['name' => 'auditor', 'guard_name' => 'web']);

        $this->actingAs($this->userWithRole('admin'))
            ->patchJson("/api/v1/roles/{$role->id}", ['name' => 'Внутренний аудитор'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Внутренний аудитор')
            ->assertJsonPath('data.label', 'Внутренний аудитор');
    }

    public function test_system_role_cannot_be_renamed(): void
    {
        $student = Role::findByName('student', 'web');

        $this->actingAs($this->userWithRole('admin'))
            ->patchJson("/api/v1/roles/{$student->id}", ['name' => 'Стажёр'])
            ->assertForbidden()
            ->assertJsonPath('code', 'system_role');
    }

    public function test_system_role_cannot_be_deleted(): void
    {
        $student = Role::findByName('student', 'web');

        $this->actingAs($this->userWithRole('admin'))
            ->deleteJson("/api/v1/roles/{$student->id}")
            ->assertForbidden()
            ->assertJsonPath('code', 'system_role');
    }

    public function test_custom_role_with_users_cannot_be_deleted(): void
    {
        $role = Role::create(['name' => 'auditor', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole('auditor');

        $this->actingAs($this->userWithRole('admin'))
            ->deleteJson("/api/v1/roles/{$role->id}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'role_in_use');
    }

    public function test_empty_custom_role_can_be_deleted(): void
    {
        $role = Role::create(['name' => 'auditor', 'guard_name' => 'web']);

        $this->actingAs($this->userWithRole('admin'))
            ->deleteJson("/api/v1/roles/{$role->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('roles', ['name' => 'auditor']);
    }

    public function test_matrix_self_lockout_is_rejected(): void
    {
        $role = Role::create(['name' => 'auditor', 'guard_name' => 'web']);
        // Legacy direct grant bypassing the matrix guardrails.
        $role->givePermissionTo('roles.manage');
        $user = User::factory()->create();
        $user->assignRole('auditor');

        $this->actingAs($user)
            ->putJson('/api/v1/roles/matrix', [
                'matrix' => ['auditor' => ['users.view']],
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'self_lockout');

        $this->assertTrue($role->refresh()->hasPermissionTo('roles.manage'));
    }

    public function test_matrix_grants_access_to_a_custom_role(): void
    {
        Role::create(['name' => 'auditor', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole('auditor');

        $this->actingAs($user)->getJson('/api/v1/users')->assertForbidden();

        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->putJson('/api/v1/roles/matrix', [
                'matrix' => ['auditor' => ['users.view', 'users.view_all']],
            ])
            ->assertOk();

        $this->actingAs($user->refresh())->getJson('/api/v1/users')->assertOk();
    }

    public function test_user_readers_get_role_options_without_the_matrix(): void
    {
        $dean = $this->userWithRole('dean');

        $this->actingAs($dean)
            ->getJson('/api/v1/roles/options')
            ->assertOk()
            ->assertJsonStructure(['data' => [['name', 'label']]])
            ->assertJsonMissingPath('data.0.permissions');

        $this->actingAs($dean)
            ->getJson('/api/v1/roles')
            ->assertForbidden();
    }

    public function test_users_without_users_view_cannot_read_role_options(): void
    {
        $this->actingAs($this->userWithRole('student'))
            ->getJson('/api/v1/roles/options')
            ->assertForbidden();
    }

    public function test_matrix_records_an_audit_entry(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->putJson('/api/v1/roles/matrix', [
                'matrix' => ['dean' => ['reference.view', 'users.view', 'users.view_all']],
            ])
            ->assertOk();

        $this->assertDatabaseHas('audit_logs', ['action' => 'role.permissions_updated']);
    }

    public function test_admin_role_is_immutable(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->putJson('/api/v1/roles/matrix', [
                'matrix' => ['admin' => ['users.view']],
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'admin_role_immutable');

        $adminRole = Role::findByName('admin', 'web');
        $this->assertTrue($adminRole->hasPermissionTo('roles.manage'));
        $this->assertTrue($adminRole->hasPermissionTo('users.manage'));
    }

    public function test_matrix_rejects_unknown_role(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->putJson('/api/v1/roles/matrix', [
                'matrix' => ['ghost' => ['users.view']],
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'unknown_role');
    }

    public function test_matrix_rejects_unknown_permission(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->putJson('/api/v1/roles/matrix', [
                'matrix' => ['student' => ['users.hack']],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('matrix.student.0');
    }

    public function test_non_admin_cannot_read_or_manage_roles(): void
    {
        $dean = $this->userWithRole('dean');

        $this->actingAs($dean)->getJson('/api/v1/roles')->assertForbidden();
        $this->actingAs($dean)->getJson('/api/v1/permissions')->assertForbidden();

        $this->actingAs($dean)
            ->postJson('/api/v1/roles', ['name' => 'auditor'])
            ->assertForbidden();

        $this->actingAs($dean)
            ->putJson('/api/v1/roles/matrix', ['matrix' => ['student' => []]])
            ->assertForbidden();
    }

    public function test_students_cannot_read_roles(): void
    {
        $this->actingAs($this->userWithRole('student'))
            ->getJson('/api/v1/roles')
            ->assertForbidden();
    }

    public function test_custom_role_survives_reseeding(): void
    {
        Role::create(['name' => 'auditor', 'guard_name' => 'web']);

        $this->seed(RoleSeeder::class);

        $this->assertDatabaseHas('roles', ['name' => 'auditor']);
    }

    public function test_system_role_permissions_survive_reseeding(): void
    {
        $role = Role::findByName('department_staff', 'web');
        $role->syncPermissions(['reference.view', 'orders.view']);

        $this->seed(RoleSeeder::class);

        $this->assertTrue($role->fresh()->hasPermissionTo('orders.view'));
    }
}
