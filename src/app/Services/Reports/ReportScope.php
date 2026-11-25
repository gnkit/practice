<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Models\Diary;
use App\Models\User;
use App\Support\UserPlacement;
use Illuminate\Database\Eloquent\Builder;

/**
 * Report visibility.
 *
 * Admin, UMO and CCiBP see every practice. A dean and a department head are
 * limited to their own user_scopes; a scoped user without scopes sees nothing.
 * The placement rule itself lives in UserPlacement and is shared with the
 * users list, so both screens agree on a student's faculty and department.
 */
final class ReportScope
{
    /** @var list<string> */
    private const GLOBAL_ROLES = ['admin', 'umo', 'ccibp'];

    /** @var list<string> */
    private const SCOPED_ROLES = ['dean', 'department_head'];

    public static function isScoped(User $user): bool
    {
        if ($user->hasAnyRole(self::GLOBAL_ROLES)) {
            return false;
        }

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

        $query->whereHas(
            'assignment.student',
            fn (Builder $student) => UserPlacement::applyScope($student, $facultyIds, $departmentIds),
        );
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
