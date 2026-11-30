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
