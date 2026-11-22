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
    /** @var list<string> */
    public const READ_ROLES = ['admin', 'umo', 'dean', 'department_head'];

    /**
     * Restricts the query to the viewer's faculties and departments.
     *
     * @param  Builder<User>  $query
     */
    public static function applyScope(Builder $query, User $viewer): void
    {
        if ($viewer->hasAnyRole(['admin', 'umo'])) {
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
            // Dean or head without a scope sees nothing at all.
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

    public static function canRead(User $user): bool
    {
        return $user->hasAnyRole(self::READ_ROLES);
    }

    public static function canWrite(User $user): bool
    {
        return $user->hasRole('admin');
    }
}
