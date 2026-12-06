<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Str;

trait CreatesUsers
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function userWithRole(string $role, array $attributes = []): User
    {
        /** @var User $user */
        $user = User::factory()->create($attributes);
        $user->assignRole($role);

        return $user;
    }

    /**
     * Grants a permission through the user's role, not directly to the user.
     * Direct permissions deliberately do not bypass the active role.
     *
     * @param  string|list<string>  $permissions
     */
    protected function grantRolePermission(User $user, string|array $permissions): void
    {
        $role = $user->roles()->first();

        if ($role === null) {
            return;
        }

        $role->givePermissionTo($permissions);
        $user->unsetRelation('roles');
    }

    /**
     * Revokes a permission from the user's role, mirroring grantRolePermission.
     *
     * @param  string|list<string>  $permissions
     */
    protected function revokeRolePermission(User $user, string|array $permissions): void
    {
        $role = $user->roles()->first();

        if ($role === null) {
            return;
        }

        $role->revokePermissionTo($permissions);
        $user->unsetRelation('roles');
    }

    /**
     * A custom staff role with an explicit permission set.
     *
     * @param  list<string>  $permissions
     * @param  array<string, mixed>  $attributes
     */
    protected function userWithPermissions(array $permissions, array $attributes = []): User
    {
        $role = Role::create([
            'name' => 'test_'.Str::lower(Str::random(10)),
            'guard_name' => 'web',
        ]);
        $role->syncPermissions($permissions);

        return $this->userWithRole($role->name, $attributes);
    }
}
