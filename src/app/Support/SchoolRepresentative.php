<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\DiaryReviewerKind;
use App\Models\Diary;
use App\Models\User;
use App\Support\Rbac\RoleCatalog;

/**
 * A school representative is a diary reviewer with the external role active.
 * users.institution_id is the representative's home institution; when it is
 * empty the assignment itself is treated as the limit. The tutor row derived
 * from assignments.tutor_id never qualifies: the tutor is the internal
 * supervisor, not the school.
 */
final class SchoolRepresentative
{
    public static function matches(User $user, Diary $diary): bool
    {
        if (RoleCatalog::family($user->activeRole() ?? '') !== 'external') {
            return false;
        }

        $diary->loadMissing('assignment', 'reviewers');

        if ($diary->assignment === null) {
            return false;
        }

        $reviewer = $diary->reviewers->firstWhere('user_id', $user->id);

        if ($reviewer === null) {
            return false;
        }

        if (DiaryReviewerKind::for($reviewer, $diary) !== DiaryReviewerKind::External) {
            return false;
        }

        return $user->institution_id === null
            || (int) $user->institution_id === (int) $diary->assignment->institution_id;
    }
}
