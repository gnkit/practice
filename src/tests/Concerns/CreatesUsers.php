<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Models\User;

trait CreatesUsers
{
    protected function userWithRole(string $role): User
    {
        /** @var User $user */
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }
}
