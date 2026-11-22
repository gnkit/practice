<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Program;
use App\Models\User;
use App\Support\ReferenceAccess;

class ProgramPolicy
{
    public function viewAny(User $user): bool
    {
        return ReferenceAccess::canRead($user);
    }

    public function view(User $user, Program $program): bool
    {
        return ReferenceAccess::canRead($user);
    }

    public function create(User $user): bool
    {
        return ReferenceAccess::canWrite($user);
    }

    public function update(User $user, Program $program): bool
    {
        return ReferenceAccess::canWrite($user);
    }

    public function delete(User $user, Program $program): bool
    {
        return ReferenceAccess::canWrite($user);
    }
}
