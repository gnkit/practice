<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\DiaryReviewerKind;
use App\Enums\DiaryWeekStatus;
use App\Models\DiaryReviewer;
use App\Models\User;
use App\Support\DataScope;

class DiaryReviewerPolicy
{
    public function grade(User $user, DiaryReviewer $reviewer): bool
    {
        $diary = $reviewer->diary;

        if (! $user->can('diaries.view') || $reviewer->user_id !== $user->id || $diary === null) {
            return false;
        }

        // Published diaries are frozen, except that a reviewer added by a
        // composition correction starts with null and may set their own grade.
        if ($diary->final_grade !== null && $reviewer->grade !== null) {
            return false;
        }

        $diary->loadMissing('weeks');

        return $diary->weeks->isNotEmpty()
            && $diary->weeks->every(
                fn ($week): bool => $week->status === DiaryWeekStatus::Checked,
            );
    }

    public function regrade(User $user, DiaryReviewer $reviewer): bool
    {
        return $user->can('diaries.view')
            && $user->can('diaries.regrade')
            && $reviewer->diary !== null
            && DataScope::canManageDiary($user, $reviewer->diary)
            && $reviewer->diary->final_grade !== null;
    }

    public function delete(User $user, DiaryReviewer $reviewer): bool
    {
        $diary = $reviewer->diary;

        if (! $user->can('diaries.view')
            || $diary === null
            || DiaryReviewerKind::for($reviewer, $diary) === DiaryReviewerKind::Tutor) {
            return false;
        }

        $allowed = $diary->final_grade === null
            ? $user->can('diaries.manage')
            : $user->can('diaries.regrade');

        return $allowed && DataScope::canManageDiary($user, $diary);
    }
}
