<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Access matrix and visibility scope for the users slice.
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

        /** @var list<int> $facultyIds */
        $facultyIds = $viewer->scopes()
            ->where('scope_type', 'faculty')
            ->pluck('scope_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        /** @var list<int> $departmentIds */
        $departmentIds = $viewer->scopes()
            ->where('scope_type', 'department')
            ->pluck('scope_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        if ($facultyIds === [] && $departmentIds === []) {
            // A scoped user without a scope sees nothing at all.
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where(function (Builder $inner) use ($facultyIds, $departmentIds): void {
            if ($facultyIds !== [] && $departmentIds !== []) {
                $inner->whereIn('users.faculty_id', $facultyIds)
                    ->orWhereIn('users.department_id', $departmentIds);

                return;
            }

            if ($facultyIds !== []) {
                $inner->whereIn('users.faculty_id', $facultyIds);

                return;
            }

            $inner->whereIn('users.department_id', $departmentIds);
        });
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
}
