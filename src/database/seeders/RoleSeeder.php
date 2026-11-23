<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Role;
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
        /** @var array<string, array{label: string, permissions: list<string>|string}> $roles */
        $roles = config('permissions.roles', []);
        $all = $this->allPermissionNames();

        foreach ($roles as $name => $definition) {
            $role = Role::findOrCreate($name, 'web');

            $role->forceFill([
                'label' => $definition['label'],
                'is_system' => true,
            ])->save();

            // Seed defaults only when the role has no permissions yet, so a
            // re-run does not wipe the matrix an admin configured.
            if ($role->permissions()->count() === 0) {
                $permissions = $definition['permissions'] === '*' ? $all : $definition['permissions'];
                $role->syncPermissions($permissions);
            }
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
