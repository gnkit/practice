<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $roles = [
            'admin',
            'dean',
            'department_head',
            'student',
            'teacher',
            'subject_teacher',
            'class_teacher',
            'umo',
            'ccibp',
        ];

        foreach ($roles as $role) {
            Role::findOrCreate($role, 'web');
        }

        // Permissions are registered as the API surface grows.
        foreach ([] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
    }
}
