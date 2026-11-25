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
        if (self::seesEveryone($viewer)) {
            return;
        }

        $facultyIds = self::scopeIds($viewer, 'faculty');
        $departmentIds = self::scopeIds($viewer, 'department');

        UserPlacement::applyScope($query, $facultyIds, $departmentIds);
    }

    public static function seesEveryone(User $user): bool
    {
        return $user->can('users.view_all');
    }

    public static function canRead(User $user): bool
    {
        return $user->can('users.view');
    }

    public static function canWrite(User $user): bool
    {
        return $user->can('users.manage');
    }

    /**
     * @return list<int>
     */
    private static function scopeIds(User $user, string $type): array
    {
        return array_values($user->scopes()
            ->where('scope_type', $type)
            ->pluck('scope_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all());
    }
}
