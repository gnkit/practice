<?php

declare(strict_types=1);

namespace Tests\Feature\Roles;

use App\Models\Role;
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

    public function test_it_adds_missing_default_permissions_and_keeps_custom_ones(): void
    {
        $dean = Role::findByName('dean', 'web');
        $dean->revokePermissionTo('reports.view');

        $custom = Permission::findOrCreate('custom.permission', 'web');
        $dean->givePermissionTo($custom);

        $this->artisan('practice:sync-permissions', ['--role' => ['dean']])
            ->assertSuccessful();

        $dean->refresh();

        $this->assertTrue($dean->hasPermissionTo('reports.view'));
        $this->assertTrue($dean->hasPermissionTo('custom.permission'));

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'role.permissions_updated',
            'entity_type' => Role::class,
            'entity_id' => $dean->id,
        ]);
    }

    public function test_it_adds_the_new_staff_diary_defaults_without_granting_post_activity_rights_to_department_staff(): void
    {
        $dean = Role::findByName('dean', 'web');
        $head = Role::findByName('department_head', 'web');
        $staff = Role::findByName('department_staff', 'web');

        $dean->revokePermissionTo(['assignments.manage', 'diaries.regrade']);
        $head->revokePermissionTo(['assignments.manage', 'diaries.manage_past_submission']);
        $staff->revokePermissionTo(['diaries.manage', 'diaries.regrade']);

        $this->artisan('practice:sync-permissions', [
            '--role' => ['dean', 'department_head', 'department_staff'],
        ])->assertSuccessful();

        $this->assertTrue($dean->fresh()->hasPermissionTo('assignments.manage'));
        $this->assertTrue($dean->fresh()->hasPermissionTo('diaries.regrade'));
        $this->assertTrue($head->fresh()->hasPermissionTo('assignments.manage'));
        $this->assertTrue($head->fresh()->hasPermissionTo('diaries.manage_past_submission'));
        $this->assertTrue($staff->fresh()->hasPermissionTo('diaries.manage'));
        $this->assertFalse($staff->fresh()->hasPermissionTo('diaries.regrade'));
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
