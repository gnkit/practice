<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\DiaryReviewerKind;
use App\Models\Diary;
use App\Models\DiaryReviewer;
use App\Models\User;
use App\Support\Rbac\RoleCatalog;
use Illuminate\Database\Eloquent\Collection;

/**
 * An organization representative is a diary reviewer with the external role active.
 * users.institution_id is the representative's home institution; when it is
 * empty the assignment itself is treated as the limit. The tutor row derived
 * from assignments.tutor_id never qualifies: the tutor is the internal
 * supervisor, not the organization.
 */
final class SchoolRepresentative
{
    public static function matches(User $user, Diary $diary): bool
    {
        if (RoleCatalog::family($user->activeRole() ?? '') !== 'external') {
            return false;
        }

        return self::reviewersFor($diary)->contains('id', $user->id);
    }

    /**
     * Eligible representatives of a diary, independent of the current active
     * role. Used by the SLA command, which runs without a session: a combined
     * staff+external account is still an organization reviewer of that diary.
     *
     * @return Collection<int, User>
     */
    public static function reviewersFor(Diary $diary): Collection
    {
        $diary->loadMissing('assignment', 'reviewers.user');

        if ($diary->assignment === null) {
            return new Collection;
        }

        return $diary->reviewers
            ->filter(function (DiaryReviewer $reviewer) use ($diary): bool {
                if (DiaryReviewerKind::for($reviewer, $diary) !== DiaryReviewerKind::External) {
                    return false;
                }

                $user = $reviewer->user;

                return $user !== null
                    && ($user->institution_id === null
                        || (int) $user->institution_id === (int) $diary->assignment->institution_id);
            })
            ->map(static fn (DiaryReviewer $reviewer): User => $reviewer->user)
            ->values();
    }
}
