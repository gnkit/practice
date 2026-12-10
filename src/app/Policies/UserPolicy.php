<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Support\DataScope;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('users.view');
    }

    public function view(User $user, User $target): bool
    {
        return $user->can('users.view')
            && DataScope::canViewUser($user, $target);
    }

    public function create(User $user): bool
    {
        return $user->can('users.manage');
    }

    public function update(User $user, User $target): bool
    {
        return $user->can('users.manage');
    }

    public function changeRole(User $user, User $target): bool
    {
        return $user->can('users.manage') && $user->id !== $target->id;
    }

    public function block(User $user, User $target): bool
    {
        return $user->can('users.manage') && $user->id !== $target->id;
    }

    public function invite(User $user, User $target): bool
    {
        return $user->can('users.manage');
    }

    public function resetPassword(User $user, User $target): bool
    {
        return $user->can('users.manage') && $user->id !== $target->id;
    }
}
