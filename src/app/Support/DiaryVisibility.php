<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Diary;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;

/**
 * The query form of DiaryPolicy@view: own diary, assigned reviewer, or the
 * active role's staff scope. Kept in one place so the SLA summary cannot see
 * rows the diary list would not return.
 */
final class DiaryVisibility
{
    /**
     * @param  Builder<Diary>  $query
     */
    public static function apply(Builder $query, User $viewer): void
    {
        if ($viewer->can('diaries.view_all')) {
            return;
        }

        $staff = $viewer->can('orders.view')
            || $viewer->can('diaries.manage')
            || $viewer->can('diaries.manage_past_submission')
            || $viewer->can('diaries.regrade')
            || $viewer->can('diaries.extend_submission');

        if ($staff) {
            $query->where(function (Builder $inner) use ($viewer): void {
                $inner->where(
                    fn (Builder $scoped) => DataScope::applyToDiaries($scoped, $viewer),
                );

                if ($viewer->hasRole('student')) {
                    $inner->orWhereHas(
                        'assignment',
                        fn (Builder $assignment) => $assignment->where('student_id', $viewer->id),
                    );
                }

                $inner->orWhereHas(
                    'reviewers',
                    fn (Builder $reviewer) => $reviewer->where('user_id', $viewer->id),
                );
            });

            return;
        }

        if ($viewer->hasRole('student')) {
            $query->whereHas(
                'assignment',
                fn (Builder $assignment) => $assignment->where('student_id', $viewer->id),
            );

            return;
        }

        $query->whereHas(
            'reviewers',
            fn (Builder $reviewer) => $reviewer->where('user_id', $viewer->id),
        );
    }

    public static function assertCanView(User $viewer, Diary $diary): void
    {
        $query = Diary::query()->whereKey($diary->getKey());
        self::apply($query, $viewer);

        if (! $query->exists()) {
            throw new AuthorizationException(__('messages.diaries.not_visible'));
        }
    }
}
