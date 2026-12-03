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

        if ($reviewer->user_id !== $user->id || $diary === null || $diary->final_grade !== null) {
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
        return $user->can('diaries.regrade')
            && $reviewer->diary?->final_grade !== null;
    }

    public function delete(User $user, DiaryReviewer $reviewer): bool
    {
        return $user->can('diaries.manage')
            && $reviewer->diary !== null
            && DataScope::canManageDiary($user, $reviewer->diary)
            && $reviewer->diary->final_grade === null
            && DiaryReviewerKind::for($reviewer, $reviewer->diary) !== DiaryReviewerKind::Tutor;
    }
}
