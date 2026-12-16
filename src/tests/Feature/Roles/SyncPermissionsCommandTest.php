<?php

declare(strict_types=1);

namespace Tests\Feature\Roles;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class SyncPermissionsCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_revoked_default_permissions_are_not_restored_and_custom_ones_survive(): void
    {
        $dean = Role::findByName('dean', 'web');
        $dean->revokePermissionTo('reports.view');

        $custom = Permission::findOrCreate('custom.permission', 'web');
        $dean->givePermissionTo($custom);

        $this->artisan('practice:sync-permissions', ['--role' => ['dean']])
            ->assertSuccessful();

        $dean->refresh();

        $this->assertFalse($dean->hasPermissionTo('reports.view'));
        $this->assertTrue($dean->hasPermissionTo('custom.permission'));
    }

    public function test_only_newly_created_catalog_permissions_are_granted_to_existing_roles(): void
    {
        $dean = Role::findByName('dean', 'web');
        $dean->revokePermissionTo('reports.view');

        $groups = config('permissions.groups');
        $groups['audit']['permissions']['audit.new_audit'] = 'Новый аудит';
        config(['permissions.groups' => $groups]);

        $roleConfig = config('permissions.roles.dean');
        $roleConfig['permissions'][] = 'audit.new_audit';
        config(['permissions.roles.dean' => $roleConfig]);

        $this->artisan('practice:sync-permissions', ['--role' => ['dean']])
            ->assertSuccessful();

        $dean->refresh();

        $this->assertTrue($dean->hasPermissionTo('audit.new_audit'));
        $this->assertFalse($dean->hasPermissionTo('reports.view'));

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'role.permissions_updated',
            'entity_type' => Role::class,
            'entity_id' => $dean->id,
        ]);
    }

    public function test_missing_system_role_is_created_with_its_defaults(): void
    {
        Role::findByName('academic_office', 'web')->delete();

        $this->artisan('practice:sync-permissions', ['--role' => ['academic_office']])
            ->assertSuccessful();

        $role = Role::findByName('academic_office', 'web');

        $this->assertTrue($role->hasPermissionTo('orders.approve'));
        $this->assertTrue($role->hasPermissionTo('orders.register'));
        $this->assertTrue($role->hasPermissionTo('reports.view'));
        $this->assertTrue($role->hasPermissionTo('reports.view_all'));
        $this->assertTrue($role->hasPermissionTo('reports.export'));

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'role.permissions_updated',
            'entity_type' => Role::class,
            'entity_id' => $role->id,
        ]);
    }

    public function test_rector_and_vice_rector_defaults_are_read_only_but_matrix_can_grant_writes(): void
    {
        foreach (['rector', 'vice_rector'] as $name) {
            $role = Role::findByName($name, 'web');

            $this->assertTrue($role->hasPermissionTo('orders.view_all'));
            $this->assertTrue($role->hasPermissionTo('orders.approve'));
            $this->assertFalse($role->hasPermissionTo('assignments.manage'));
            $this->assertFalse($role->hasPermissionTo('diaries.manage'));
            $this->assertFalse($role->hasPermissionTo('diaries.manage_past_submission'));
            $this->assertFalse($role->hasPermissionTo('diaries.regrade'));
            $this->assertFalse($role->hasPermissionTo('diaries.extend_submission'));
        }

        $rector = Role::findByName('rector', 'web');
        $permissions = $rector->permissions()->pluck('name')->all();
        $permissions[] = 'diaries.manage';

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin)
            ->putJson('/api/v1/roles/matrix', ['matrix' => ['rector' => $permissions]])
            ->assertOk();

        $this->assertTrue($rector->fresh()->hasPermissionTo('diaries.manage'));
    }

    public function test_academic_office_has_full_report_access_by_default(): void
    {
        $role = Role::findByName('academic_office', 'web');

        $this->assertTrue($role->hasPermissionTo('orders.view_all'));
        $this->assertTrue($role->hasPermissionTo('orders.approve'));
        $this->assertTrue($role->hasPermissionTo('orders.register'));
        $this->assertTrue($role->hasPermissionTo('reports.view'));
        $this->assertTrue($role->hasPermissionTo('reports.view_all'));
        $this->assertTrue($role->hasPermissionTo('reports.export'));
        $this->assertFalse($role->hasPermissionTo('orders.manage'));
    }

    public function test_prune_removes_permissions_outside_the_defaults(): void
    {
        $head = Role::findByName('department_head', 'web');
        $head->givePermissionTo('orders.view_all');

        $this->artisan('practice:sync-permissions', [
            '--role' => ['department_head'],
            '--prune' => true,
        ])->assertSuccessful();

        $head->refresh();

        $this->assertFalse($head->hasPermissionTo('orders.view_all'));
        $this->assertTrue($head->hasPermissionTo('orders.manage') === false);
        $this->assertTrue($head->hasPermissionTo('assignments.manage'));

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'role.permissions_updated',
            'entity_type' => Role::class,
            'entity_id' => $head->id,
        ]);
    }

    public function test_prune_dry_run_does_not_remove(): void
    {
        $head = Role::findByName('department_head', 'web');
        $head->givePermissionTo('orders.view_all');

        $this->artisan('practice:sync-permissions', [
            '--role' => ['department_head'],
            '--prune' => true,
            '--dry-run' => true,
        ])->assertSuccessful();

        $this->assertTrue($head->fresh()->hasPermissionTo('orders.view_all'));
    }

    public function test_dry_run_does_not_write(): void
    {
        $dean = Role::findByName('dean', 'web');
        $dean->revokePermissionTo('reports.view');

        $this->artisan('practice:sync-permissions', [
            '--role' => ['dean'],
            '--dry-run' => true,
        ])->assertSuccessful();

        $this->assertFalse(
            $dean->permissions()->where('name', 'reports.view')->exists(),
        );
    }

    public function test_unknown_role_fails(): void
    {
        $this->artisan('practice:sync-permissions', ['--role' => ['ghost']])
            ->assertFailed();
    }
}
