<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Role;
use App\Support\Rbac\RoleCatalog;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->seedPermissions();
        $this->seedRoles();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function seedPermissions(): void
    {
        /** @var array<string, array{label: string, permissions: array<string, string>}> $groups */
        $groups = config('permissions.groups', []);

        foreach ($groups as $group) {
            foreach (array_keys($group['permissions']) as $permission) {
                Permission::findOrCreate($permission, 'web');
            }
        }
    }

    private function seedRoles(): void
    {
        $all = $this->allPermissionNames();

        foreach (RoleCatalog::roles() as $name => $definition) {
            $role = Role::findOrCreate($name, 'web');

            // The wildcard role always gets every permission, including those
            // added after the first seed. Other roles keep whatever the admin
            // configured, so a re-run never wipes the matrix.
            if ($definition['permissions'] === '*') {
                $role->syncPermissions($all);

                continue;
            }

            if ($role->permissions()->count() === 0) {
                $role->syncPermissions($definition['permissions']);
            }
        }

        // Department staff diaries are read-only (084). Remove a grant left
        // by an older seed or matrix without touching the rest of the role.
        $departmentStaff = Role::findByName('department_staff', 'web');

        if ($departmentStaff->hasPermissionTo('diaries.manage')) {
            $departmentStaff->revokePermissionTo('diaries.manage');
        }
    }

    /**
     * @return list<string>
     */
    private function allPermissionNames(): array
    {
        /** @var array<string, array{label: string, permissions: array<string, string>}> $groups */
        $groups = config('permissions.groups', []);
        $names = [];

        foreach ($groups as $group) {
            foreach (array_keys($group['permissions']) as $permission) {
                $names[] = $permission;
            }
        }

        return $names;
    }
}
