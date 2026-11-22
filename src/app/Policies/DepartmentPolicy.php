<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Department;
use App\Models\User;
use App\Support\ReferenceAccess;

class DepartmentPolicy
{
    public function viewAny(User $user): bool
    {
        return ReferenceAccess::canRead($user);
    }

    public function view(User $user, Department $department): bool
    {
        return ReferenceAccess::canRead($user);
    }

    public function create(User $user): bool
    {
        return ReferenceAccess::canWrite($user);
    }

    public function update(User $user, Department $department): bool
    {
        return ReferenceAccess::canWrite($user);
    }

    public function delete(User $user, Department $department): bool
    {
        return ReferenceAccess::canWrite($user);
    }
}
