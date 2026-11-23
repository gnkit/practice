<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;

/**
 * Access matrix for the reference data slice (faculties, departments,
 * programs, groups). Backed by permissions so custom roles work too.
 */
final class ReferenceAccess
{
    public static function canRead(User $user): bool
    {
        return $user->can('reference.view');
    }

    public static function canWrite(User $user): bool
    {
        return $user->can('reference.manage');
    }
}
