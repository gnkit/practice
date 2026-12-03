<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Department;
use App\Models\Faculty;
use App\Models\Group;
use App\Models\Program;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * One canonical placement for a user.
 *
 * A student's group defines the programme, department and faculty; explicit
 * department/faculty fields are only a fallback when the group chain is
 * incomplete. The same rule is used by report scope, the users list and the
 * report rows, so a dean can never see a row attributed to another faculty.
 */
final class UserPlacement
{
    /**
     * @return array{
     *     group: Group|null,
     *     program: Program|null,
     *     department: Department|null,
     *     faculty: Faculty|null
     * }
     */
    public static function context(User $user): array
    {
        $group = $user->group;
        $group?->loadMissing('program.department.faculty');

        $program = $group?->program;
        $program?->loadMissing('department.faculty');

        // A student may have a programme without a student group (Platonus
        // exports do not always provide groups). The group chain still wins.
        if ($program?->department === null) {
            $program = $user->program;
            $program?->loadMissing('department.faculty');
        }

        $programDepartment = $program?->department;

        if ($programDepartment !== null) {
            return [
                'group' => $group,
                'program' => $program,
                'department' => $programDepartment,
                'faculty' => $programDepartment->faculty,
            ];
        }

        $department = $user->department;
        $department?->loadMissing('faculty');

        $user->loadMissing('faculty');

        return [
            'group' => $group,
            'program' => $program,
            'department' => $department,
            'faculty' => $department !== null ? $department->faculty : $user->faculty,
        ];
    }

    /**
     * Applies a faculty or department scope with the same precedence as
     * context(). An empty scope matches nobody.
     *
     * @param  Builder<User>  $query
     * @param  list<int>  $facultyIds
     * @param  list<int>  $departmentIds
     */
    public static function applyScope(Builder $query, array $facultyIds, array $departmentIds): void
    {
        if ($facultyIds === [] && $departmentIds === []) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where(function (Builder $inner) use ($facultyIds, $departmentIds): void {
            if ($facultyIds !== [] && $departmentIds !== []) {
                self::whereFaculty($inner, $facultyIds);
                $inner->orWhere(function (Builder $departments) use ($departmentIds): void {
                    self::whereDepartment($departments, $departmentIds);
                });

                return;
            }

            if ($facultyIds !== []) {
                self::whereFaculty($inner, $facultyIds);

                return;
            }

            self::whereDepartment($inner, $departmentIds);
        });
    }

    /**
     * @param  Builder<User>  $query
     * @param  list<int>  $facultyIds
     */
    public static function whereFaculty(Builder $query, array $facultyIds): void
    {
        $query->where(function (Builder $inner) use ($facultyIds): void {
            $inner->whereHas(
                'group.program.department.faculty',
                fn (Builder $faculty) => $faculty->whereIn('id', $facultyIds),
            )->orWhere(function (Builder $programScope) use ($facultyIds): void {
                $programScope->whereDoesntHave('group.program.department')
                    ->whereHas(
                        'program.department.faculty',
                        fn (Builder $faculty) => $faculty->whereIn('id', $facultyIds),
                    );
            })->orWhere(function (Builder $fallback) use ($facultyIds): void {
                $fallback->whereDoesntHave('group.program.department')
                    ->whereDoesntHave('program.department')
                    ->where(function (Builder $explicit) use ($facultyIds): void {
                        $explicit->whereHas(
                            'department.faculty',
                            fn (Builder $faculty) => $faculty->whereIn('id', $facultyIds),
                        )->orWhere(function (Builder $direct) use ($facultyIds): void {
                            $direct->whereDoesntHave('department')
                                ->whereIn('users.faculty_id', $facultyIds);
                        });
                    });
            });
        });
    }

    /**
     * @param  Builder<User>  $query
     * @param  list<int>  $departmentIds
     */
    public static function whereDepartment(Builder $query, array $departmentIds): void
    {
        $query->where(function (Builder $inner) use ($departmentIds): void {
            $inner->whereHas(
                'group.program.department',
                fn (Builder $department) => $department->whereIn('id', $departmentIds),
            )->orWhere(function (Builder $programScope) use ($departmentIds): void {
                $programScope->whereDoesntHave('group.program.department')
                    ->whereHas(
                        'program.department',
                        fn (Builder $department) => $department->whereIn('id', $departmentIds),
                    );
            })->orWhere(function (Builder $fallback) use ($departmentIds): void {
                $fallback->whereDoesntHave('group.program.department')
                    ->whereDoesntHave('program.department')
                    ->whereHas(
                        'department',
                        fn (Builder $department) => $department->whereIn('id', $departmentIds),
                    );
            });
        });
    }
}
