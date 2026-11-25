<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Support\UserAccess;
use App\Support\UserPlacement;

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

        if (UserAccess::seesEveryone($user)) {
            return true;
        }

        $placement = UserPlacement::context($target);

        $facultyIds = $user->scopes()
            ->where('scope_type', 'faculty')
            ->pluck('scope_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();
        $departmentIds = $user->scopes()
            ->where('scope_type', 'department')
            ->pluck('scope_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        return ($placement['faculty'] !== null && in_array($placement['faculty']->id, $facultyIds, true))
            || ($placement['department'] !== null && in_array($placement['department']->id, $departmentIds, true));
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
