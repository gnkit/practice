<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ProgramGroup;
use App\Models\User;
use App\Support\ReferenceAccess;

class ProgramGroupPolicy
{
    public function viewAny(User $user): bool
    {
        return ReferenceAccess::canRead($user);
    }

    public function view(User $user, ProgramGroup $programGroup): bool
    {
        return ReferenceAccess::canRead($user);
    }

    public function create(User $user): bool
    {
        return ReferenceAccess::canWrite($user);
    }

    public function update(User $user, ProgramGroup $programGroup): bool
    {
        return ReferenceAccess::canWrite($user);
    }

    public function delete(User $user, ProgramGroup $programGroup): bool
    {
        return ReferenceAccess::canWrite($user);
    }
}
