<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\DiaryWeekStatus;
use App\Models\Diary;
use App\Models\DiaryReviewer;
use App\Models\DiaryWeek;

/**
 * A diary is "active" once a week leaves draft or any submitted data exists.
 *
 * Activity locks the ordinary period edit: existing week dates must not move.
 * Week data (files, comments, confirmations) separately blocks deleting a
 * week even while the diary is still fully draft.
 */
final class DiaryActivity
{
    public static function hasActivity(Diary $diary): bool
    {
        $diary->loadMissing(['weeks.schoolConfirmations', 'reviewers']);

        $weekActivity = $diary->weeks->contains(
            static fn (DiaryWeek $week): bool => $week->status !== DiaryWeekStatus::Draft
                || $week->report_path !== null
                || $week->explanation_path !== null
                || $week->schoolConfirmations->isNotEmpty(),
        );

        if ($weekActivity) {
            return true;
        }

        return $diary->reviewers->contains(
            static fn (DiaryReviewer $reviewer): bool => $reviewer->grade !== null,
        );
    }

    public static function hasWeekData(DiaryWeek $week): bool
    {
        $week->loadMissing('schoolConfirmations');

        return $week->status !== DiaryWeekStatus::Draft
            || $week->report_path !== null
            || $week->explanation_path !== null
            || $week->student_comment !== null
            || $week->reviewer_comment !== null
            || $week->submission_open_until !== null
            || $week->schoolConfirmations->isNotEmpty();
    }
}
