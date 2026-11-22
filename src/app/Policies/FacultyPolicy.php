<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Faculty;
use App\Models\User;
use App\Support\ReferenceAccess;

class FacultyPolicy
{
    public function viewAny(User $user): bool
    {
        return ReferenceAccess::canRead($user);
    }

    public function view(User $user, Faculty $faculty): bool
    {
        return ReferenceAccess::canRead($user);
    }

    public function create(User $user): bool
    {
        return ReferenceAccess::canWrite($user);
    }

    public function update(User $user, Faculty $faculty): bool
    {
        return ReferenceAccess::canWrite($user);
    }

    public function delete(User $user, Faculty $faculty): bool
    {
        return ReferenceAccess::canWrite($user);
    }
}
