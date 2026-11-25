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
