<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Support\UserAccess;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return UserAccess::canRead($user);
    }

    public function view(User $user, User $target): bool
    {
        if (! UserAccess::canRead($user)) {
            return false;
        }

        if ($user->hasAnyRole(['admin', 'umo'])) {
            return true;
        }

        $facultyIds = $user->scopes()->where('scope_type', 'faculty')->pluck('scope_id');
        $departmentIds = $user->scopes()->where('scope_type', 'department')->pluck('scope_id');

        return ($target->faculty_id !== null && $facultyIds->contains($target->faculty_id))
            || ($target->department_id !== null && $departmentIds->contains($target->department_id));
    }

    public function create(User $user): bool
    {
        return UserAccess::canWrite($user);
    }

    public function update(User $user, User $target): bool
    {
        return UserAccess::canWrite($user);
    }

    public function changeRole(User $user, User $target): bool
    {
        return UserAccess::canWrite($user) && $user->id !== $target->id;
    }

    public function block(User $user, User $target): bool
    {
        return UserAccess::canWrite($user) && $user->id !== $target->id;
    }

    public function invite(User $user, User $target): bool
    {
        return UserAccess::canWrite($user);
    }
}
