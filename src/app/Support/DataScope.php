<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Assignment;
use App\Models\Diary;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * One source of truth for staff data visibility.
 *
 * Admin, UMO and CCiBP see everything. A dean is always scoped to their own
 * faculty, a department head to their own department. A custom staff role is
 * scoped when it has users.view without users.view_all, otherwise it keeps
 * full access. Students, teachers and external reviewers never use this class:
 * their policies keep their own branches.
 */
final class DataScope
{
    /** @var list<string> */
    private const GLOBAL_ROLES = ['admin', 'umo', 'ccibp'];

    /** @var list<string> */
    private const SCOPED_ROLES = ['dean', 'department_head'];

    public static function isGlobal(User $user): bool
    {
        if ($user->hasAnyRole(self::GLOBAL_ROLES)) {
            return true;
        }

        if ($user->hasAnyRole(self::SCOPED_ROLES)) {
            return false;
        }

        // A custom role is scoped when it sees users but not everyone. Columns
        // are only its placement in that case, not a scope.
        return ! $user->can('users.view') || $user->can('users.view_all');
    }

    public static function isScoped(User $user): bool
    {
        return ! self::isGlobal($user);
    }

    /**
     * Scope ids come from the user's own placement columns. A dean is scoped
     * only by faculty, a department head only by department; a custom scoped
     * role may use both.
     *
     * @return list<int>
     */
    public static function scopeIds(User $user, string $type): array
    {
        if ($user->hasRole('dean') && $type === 'department') {
            return [];
        }

        if ($user->hasRole('department_head') && $type === 'faculty') {
            return [];
        }

        $id = $type === 'faculty' ? $user->faculty_id : $user->department_id;

        return $id === null ? [] : [(int) $id];
    }

    /**
     * @param  Builder<User>  $query
     */
    public static function applyToStudents(Builder $query, User $viewer): void
    {
        if (self::isGlobal($viewer)) {
            return;
        }

        UserPlacement::applyScope(
            $query,
            self::scopeIds($viewer, 'faculty'),
            self::scopeIds($viewer, 'department'),
        );
    }

    /**
     * @param  Builder<Assignment>  $query
     */
    public static function applyToAssignments(Builder $query, User $viewer): void
    {
        if (self::isGlobal($viewer)) {
            return;
        }

        $query->whereHas(
            'student',
            fn (Builder $student) => self::applyToStudents($student, $viewer),
        );
    }

    /**
     * @param  Builder<Diary>  $query
     */
    public static function applyToDiaries(Builder $query, User $viewer): void
    {
        if (self::isGlobal($viewer)) {
            return;
        }

        $query->whereHas(
            'assignment',
            fn (Builder $assignment) => self::applyToAssignments($assignment, $viewer),
        );
    }

    /**
     * @param  Builder<Order>  $query
     */
    public static function applyToOrders(Builder $query, User $viewer): void
    {
        if (self::isGlobal($viewer)) {
            return;
        }

        $query->whereHas(
            'assignments',
            fn (Builder $assignment) => self::applyToAssignments($assignment, $viewer),
        );
    }

    public static function canViewStudent(User $viewer, User $student): bool
    {
        if (self::isGlobal($viewer)) {
            return true;
        }

        $query = User::query()->whereKey($student->getKey());
        self::applyToStudents($query, $viewer);

        return $query->exists();
    }

    public static function canViewAssignment(User $viewer, Assignment $assignment): bool
    {
        if (self::isGlobal($viewer)) {
            return true;
        }

        $query = Assignment::query()->whereKey($assignment->getKey());
        self::applyToAssignments($query, $viewer);

        return $query->exists();
    }

    public static function canViewDiary(User $viewer, Diary $diary): bool
    {
        if (self::isGlobal($viewer)) {
            return true;
        }

        $query = Diary::query()->whereKey($diary->getKey());
        self::applyToDiaries($query, $viewer);

        return $query->exists();
    }

    public static function canViewOrder(User $viewer, Order $order): bool
    {
        if (self::isGlobal($viewer)) {
            return true;
        }

        $query = Order::query()->whereKey($order->getKey());
        self::applyToOrders($query, $viewer);

        return $query->exists();
    }
}
