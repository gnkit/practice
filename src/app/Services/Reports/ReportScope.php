<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Models\Diary;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Report visibility.
 *
 * Admin, UMO and CCiBP see every practice. A dean and a department head are
 * limited to their own user_scopes; a scoped user without scopes sees nothing.
 * The student's own faculty/department wins, with the group -> program ->
 * department -> faculty chain as a fallback for imported students.
 */
final class ReportScope
{
    /** @var list<string> */
    private const SCOPED_ROLES = ['dean', 'department_head'];

    public static function isScoped(User $user): bool
    {
        // Fixed scoped roles are always restricted, even without a scope row,
        // so a dean never falls back to "all". A custom role with scopes is
        // restricted too; a custom role without scopes keeps full access.
        return $user->hasAnyRole(self::SCOPED_ROLES)
            || $user->scopes()->exists();
    }

    /**
     * @param  Builder<Diary>  $query
     */
    public static function apply(Builder $query, User $user): void
    {
        if (! self::isScoped($user)) {
            return;
        }

        $facultyIds = self::scopeIds($user, 'faculty');
        $departmentIds = self::scopeIds($user, 'department');

        if ($facultyIds === [] && $departmentIds === []) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->whereHas('assignment.student', function (Builder $student) use ($facultyIds, $departmentIds): void {
            if ($facultyIds !== [] && $departmentIds !== []) {
                $student->where(function (Builder $inner) use ($facultyIds, $departmentIds): void {
                    self::whereFaculty($inner, $facultyIds);
                    $inner->orWhere(function (Builder $departments) use ($departmentIds): void {
                        self::whereDepartment($departments, $departmentIds);
                    });
                });

                return;
            }

            if ($facultyIds !== []) {
                self::whereFaculty($student, $facultyIds);

                return;
            }

            self::whereDepartment($student, $departmentIds);
        });
    }

    /**
     * Restricts a student query to the given faculties.
     *
     * @param  Builder<User>  $query
     * @param  list<int>  $facultyIds
     */
    public static function whereFaculty(Builder $query, array $facultyIds): void
    {
        $query->where(function (Builder $inner) use ($facultyIds): void {
            $inner->whereIn('users.faculty_id', $facultyIds)
                ->orWhereHas(
                    'group.program.department',
                    fn (Builder $department) => $department->whereIn('faculty_id', $facultyIds),
                );
        });
    }

    /**
     * Restricts a student query to the given departments.
     *
     * @param  Builder<User>  $query
     * @param  list<int>  $departmentIds
     */
    public static function whereDepartment(Builder $query, array $departmentIds): void
    {
        $query->where(function (Builder $inner) use ($departmentIds): void {
            $inner->whereIn('users.department_id', $departmentIds)
                ->orWhereHas(
                    'group.program',
                    fn (Builder $program) => $program->whereIn('department_id', $departmentIds),
                );
        });
    }

    /**
     * @return list<int>
     */
    public static function scopeIds(User $user, string $type): array
    {
        return array_values($user->scopes()
            ->where('scope_type', $type)
            ->pluck('scope_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all());
    }
}
