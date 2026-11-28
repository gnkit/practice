<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Models\User;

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
}
