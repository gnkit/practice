<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Access matrix and visibility scope for the users slice.
 *
 * Placement is shared with reports: a student's group defines the faculty and
 * department, with the explicit fields as a fallback.
 */
final class UserAccess
{
    /**
     * Restricts the query to the viewer's faculties and departments.
     *
     * @param  Builder<User>  $query
     */
    public static function applyScope(Builder $query, User $viewer): void
    {
        if (DataScope::isGlobal($viewer)) {
            return;
        }

        $facultyIds = DataScope::scopeIds($viewer, 'faculty');
        $departmentIds = DataScope::scopeIds($viewer, 'department');

        UserPlacement::applyScope($query, $facultyIds, $departmentIds);
    }

    public static function canRead(User $user): bool
    {
        return $user->can('users.view');
    }

    public static function canWrite(User $user): bool
    {
        return $user->can('users.manage');
    }
}
