<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;

/**
 * Access matrix for the reference data slice (faculties, departments,
 * programs, groups). Kept in one place so all four policies stay in sync.
 */
final class ReferenceAccess
{
    /** @var list<string> */
    public const READ_ROLES = ['admin', 'umo', 'dean', 'department_head', 'ccibp'];

    /** @var list<string> */
    public const WRITE_ROLES = ['admin', 'umo'];

    public static function canRead(User $user): bool
    {
        return $user->hasAnyRole(self::READ_ROLES);
    }

    public static function canWrite(User $user): bool
    {
        return $user->hasAnyRole(self::WRITE_ROLES);
    }
}
