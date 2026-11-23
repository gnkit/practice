<?php

declare(strict_types=1);

namespace Tests\Feature\Roles;

use App\Models\Role;
use App\Models\User;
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

    public function test_matrix_records_an_audit_entry(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->putJson('/api/v1/roles/matrix', [
                'matrix' => ['ccibp' => ['reference.view', 'reference.manage']],
            ])
            ->assertOk();

        $this->assertDatabaseHas('audit_logs', ['action' => 'role.permissions_updated']);
    }

    public function test_admin_cannot_lock_itself_out(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->putJson('/api/v1/roles/matrix', [
                'matrix' => ['admin' => ['users.view']],
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'self_lockout');

        $adminRole = Role::findByName('admin', 'web');
        $this->assertTrue($adminRole->hasPermissionTo('roles.manage'));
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

    public function test_umo_can_read_roles_but_not_manage(): void
    {
        $umo = $this->userWithRole('umo');

        $this->actingAs($umo)->getJson('/api/v1/roles')->assertOk();
        $this->actingAs($umo)->getJson('/api/v1/permissions')->assertOk();

        $this->actingAs($umo)
            ->postJson('/api/v1/roles', ['name' => 'auditor'])
            ->assertForbidden();

        $this->actingAs($umo)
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
        $ccibp = Role::findByName('ccibp', 'web');
        $ccibp->syncPermissions(['reference.view', 'reference.manage']);

        $this->seed(RoleSeeder::class);

        $this->assertTrue($ccibp->fresh()->hasPermissionTo('reference.manage'));
    }
}
