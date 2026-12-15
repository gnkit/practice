<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Assignment;
use App\Models\Department;
use App\Models\Diary;
use App\Models\Faculty;
use App\Models\Group;
use App\Models\Order;
use App\Models\Program;
use App\Models\User;
use App\Support\Rbac\RoleCatalog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;

/**
 * One source of truth for staff data visibility.
 *
 * Permissions decide actions; this class decides which rows a user can see.
 * A module-level view_all permission (users.view_all, orders.view_all,
 * diaries.view_all, reports.view_all) means "all rows in that module". Without
 * it, rows are scoped by the user's own faculty/department placement; an empty
 * placement matches nobody.
 *
 * Students, teachers and external reviewers keep their own policy branches;
 * this class is used only after the permission gate.
 */
final class DataScope
{
    /**
     * @param  Builder<User>  $query
     */
    public static function applyToUsers(Builder $query, User $viewer): void
    {
        if ($viewer->can('users.view_all')) {
            return;
        }

        self::applyPlacement($query, $viewer);
    }

    /**
     * @param  Builder<Assignment>  $query
     */
    public static function applyToAssignments(Builder $query, User $viewer): void
    {
        if ($viewer->can('orders.view_all')) {
            return;
        }

        $query->whereHas(
            'student',
            fn (Builder $student) => self::applyPlacement($student, $viewer),
        );
    }

    /**
     * @param  Builder<Diary>  $query
     */
    public static function applyToDiaries(Builder $query, User $viewer): void
    {
        if ($viewer->can('diaries.view_all')) {
            return;
        }

        $query->whereHas(
            'assignment',
            fn (Builder $assignment) => $assignment->whereHas(
                'student',
                fn (Builder $student) => self::applyPlacement($student, $viewer),
            ),
        );
    }

    /**
     * Reports read diaries; the global flag is reports.view_all.
     *
     * @param  Builder<Diary>  $query
     */
    public static function applyToReports(Builder $query, User $viewer): void
    {
        if ($viewer->can('reports.view_all')) {
            return;
        }

        $query->whereHas(
            'assignment',
            fn (Builder $assignment) => $assignment->whereHas(
                'student',
                fn (Builder $student) => self::applyPlacement($student, $viewer),
            ),
        );
    }

    /**
     * @param  Builder<Order>  $query
     */
    public static function applyToOrders(Builder $query, User $viewer): void
    {
        if ($viewer->can('orders.view_all')) {
            return;
        }

        $departmentIds = self::departmentIds($viewer);
        $facultyIds = self::facultyIds($viewer);

        $query->where(function (Builder $scoped) use ($departmentIds, $facultyIds, $viewer): void {
            if ($departmentIds !== []) {
                $scoped->orWhereIn('department_id', $departmentIds);
            }

            if ($facultyIds !== []) {
                $scoped->orWhereIn('faculty_id', $facultyIds);
            }

            // Legacy orders created before 116 have no placement columns;
            // keep the previous assignment-based visibility for them.
            $scoped->orWhere(function (Builder $legacy) use ($viewer): void {
                $legacy->whereNull('department_id')
                    ->whereNull('faculty_id')
                    ->whereHas(
                        'assignments',
                        fn (Builder $assignment) => $assignment->whereHas(
                            'student',
                            fn (Builder $student) => self::applyPlacement($student, $viewer),
                        ),
                    );
            });
        });
    }

    public static function canViewUser(User $viewer, User $target): bool
    {
        if ($viewer->can('users.view_all')) {
            return true;
        }

        return self::placementMatches(UserPlacement::context($target), $viewer);
    }

    public static function canViewAssignment(User $viewer, Assignment $assignment): bool
    {
        if ($viewer->can('orders.view_all')) {
            return true;
        }

        $query = Assignment::query()->whereKey($assignment->getKey());
        self::applyToAssignments($query, $viewer);

        return $query->exists();
    }

    public static function canViewDiary(User $viewer, Diary $diary): bool
    {
        if ($viewer->can('diaries.view_all')) {
            return true;
        }

        $query = Diary::query()->whereKey($diary->getKey());
        self::applyToDiaries($query, $viewer);

        return $query->exists();
    }

    public static function canViewOrder(User $viewer, Order $order): bool
    {
        if ($viewer->can('orders.view_all')) {
            return true;
        }

        $query = Order::query()->whereKey($order->getKey());
        self::applyToOrders($query, $viewer);

        return $query->exists();
    }

    public static function canManageOrder(User $viewer, Order $order): bool
    {
        if (! $viewer->can('orders.manage')) {
            return false;
        }

        if (self::isGlobalAdmin($viewer)) {
            return true;
        }

        if ($order->department_id !== null && in_array((int) $order->department_id, self::departmentIds($viewer), true)) {
            return true;
        }

        return $order->faculty_id !== null && in_array((int) $order->faculty_id, self::facultyIds($viewer), true);
    }

    /**
     * Guards write paths: the actor may reference only an order they can read.
     */
    public static function assertCanViewOrder(User $viewer, int $orderId): void
    {
        $order = Order::query()->find($orderId);

        if ($order !== null && ! self::canViewOrder($viewer, $order)) {
            throw new AuthorizationException(__('messages.orders.not_visible'));
        }
    }

    /**
     * Writes are placement-only: a module view_all never widens them.
     */
    public static function isGlobalAdmin(User $user): bool
    {
        return RoleCatalog::scope($user->activeRole() ?? '') === 'global';
    }

    public static function hasWritePlacement(User $user): bool
    {
        return self::isGlobalAdmin($user)
            || self::facultyIds($user) !== []
            || self::departmentIds($user) !== [];
    }

    public static function canManageStudent(User $viewer, User $student): bool
    {
        return self::isGlobalAdmin($viewer)
            || self::placementMatches(UserPlacement::context($student), $viewer);
    }

    /**
     * Write scope for a batch of students: the subset of the given ids the
     * viewer may manage. Same rule as canManageStudent(), but resolved in one
     * query so a 100-row batch does not lazy-load every placement chain.
     *
     * Writes are placement-only: a module view_all never widens this.
     *
     * @param  list<int>  $studentIds
     * @return array<int, true>
     */
    public static function managedStudentIds(User $viewer, array $studentIds): array
    {
        if ($studentIds === []) {
            return [];
        }

        if (self::isGlobalAdmin($viewer)) {
            return array_fill_keys($studentIds, true);
        }

        $facultyIds = self::facultyIds($viewer);
        $departmentIds = self::departmentIds($viewer);

        if ($facultyIds === [] && $departmentIds === []) {
            return [];
        }

        $query = User::query()->whereIn('id', $studentIds);
        UserPlacement::applyScope($query, $facultyIds, $departmentIds);

        $managed = [];

        foreach ($query->pluck('id') as $id) {
            $managed[(int) $id] = true;
        }

        return $managed;
    }

    public static function canManageAssignment(User $viewer, Assignment $assignment): bool
    {
        $assignment->loadMissing('student');

        return $assignment->student !== null
            && self::canManageStudent($viewer, $assignment->student);
    }

    public static function canManageDiary(User $viewer, Diary $diary): bool
    {
        $diary->loadMissing('assignment.student');

        $student = $diary->assignment?->student;

        return $student !== null && self::canManageStudent($viewer, $student);
    }

    /**
     * @return list<int>
     */
    public static function facultyIds(User $user): array
    {
        $scope = RoleCatalog::scope($user->activeRole() ?? '');

        if (! in_array($scope, ['faculty', 'placement'], true)) {
            return [];
        }

        return $user->faculty_id === null ? [] : [(int) $user->faculty_id];
    }

    /**
     * @return list<int>
     */
    public static function departmentIds(User $user): array
    {
        $scope = RoleCatalog::scope($user->activeRole() ?? '');

        if (! in_array($scope, ['department', 'placement'], true)) {
            return [];
        }

        return $user->department_id === null ? [] : [(int) $user->department_id];
    }

    /**
     * @param  Builder<User>  $query
     */
    private static function applyPlacement(Builder $query, User $viewer): void
    {
        $facultyIds = self::facultyIds($viewer);
        $departmentIds = self::departmentIds($viewer);

        if ($facultyIds === [] && $departmentIds === []) {
            $query->whereRaw('1 = 0');

            return;
        }

        UserPlacement::applyScope($query, $facultyIds, $departmentIds);
    }

    /**
     * @param  array{
     *     group: Group|null,
     *     program: Program|null,
     *     department: Department|null,
     *     faculty: Faculty|null
     * }  $placement
     */
    private static function placementMatches(array $placement, User $viewer): bool
    {
        $facultyIds = self::facultyIds($viewer);
        $departmentIds = self::departmentIds($viewer);

        return ($placement['faculty'] !== null && in_array($placement['faculty']->id, $facultyIds, true))
            || ($placement['department'] !== null && in_array($placement['department']->id, $departmentIds, true));
    }
}
