<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Group;
use App\Models\User;
use App\Support\ReferenceAccess;

class GroupPolicy
{
    public function viewAny(User $user): bool
    {
        return ReferenceAccess::canRead($user);
    }

    public function view(User $user, Group $group): bool
    {
        return ReferenceAccess::canRead($user);
    }

    public function create(User $user): bool
    {
        return ReferenceAccess::canWrite($user);
    }

    public function update(User $user, Group $group): bool
    {
        return ReferenceAccess::canWrite($user);
    }

    public function delete(User $user, Group $group): bool
    {
        return ReferenceAccess::canWrite($user);
    }
}
