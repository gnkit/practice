<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Models\Diary;
use App\Models\User;
use App\Support\DataScope;
use Illuminate\Database\Eloquent\Builder;

/**
 * Report visibility.
 *
 * Admin, UMO and CCiBP see every practice. A dean is limited to their own
 * faculty and a department head to their own department; a scoped user without
 * placement sees nothing. The placement rule itself lives in UserPlacement and
 * is shared with the users list, so both screens agree on a student's faculty
 * and department.
 *
 * The global/scoped decision and the scope ids are delegated to DataScope so
 * every staff screen agrees on the same rules.
 */
final class ReportScope
{
    public static function isGlobal(User $user): bool
    {
        return DataScope::isGlobal($user);
    }

    public static function isScoped(User $user): bool
    {
        return DataScope::isScoped($user);
    }

    /**
     * @param  Builder<Diary>  $query
     */
    public static function apply(Builder $query, User $user): void
    {
        DataScope::applyToDiaries($query, $user);
    }

    /**
     * @return list<int>
     */
    public static function scopeIds(User $user, string $type): array
    {
        return DataScope::scopeIds($user, $type);
    }
}
