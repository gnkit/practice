<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\AcademicYear;
use App\Models\User;
use App\Support\ReferenceAccess;

class AcademicYearPolicy
{
    public function viewAny(User $user): bool
    {
        return ReferenceAccess::canRead($user);
    }

    public function view(User $user, AcademicYear $year): bool
    {
        return ReferenceAccess::canRead($user);
    }

    public function create(User $user): bool
    {
        return ReferenceAccess::canWrite($user);
    }

    public function update(User $user, AcademicYear $year): bool
    {
        return ReferenceAccess::canWrite($user);
    }

    public function delete(User $user, AcademicYear $year): bool
    {
        return ReferenceAccess::canWrite($user);
    }
}
