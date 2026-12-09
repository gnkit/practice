<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\DiaryWeek;
use App\Models\DiaryWeekSchoolConfirmation;

/**
 * Canonical audit snapshot for a deleted week. Shared by the normal boundary
 * edit and the explicit period correction so both audit streams stay aligned.
 */
final class DiaryWeekSnapshot
{
    /**
     * @return array{
     *     number: int,
     *     starts_on: string,
     *     ends_on: string,
     *     status: string,
     *     report_path: string|null,
     *     student_comment: string|null,
     *     reviewer_comment: string|null,
     *     submission_open_until: string|null,
     *     submitted_at: string|null,
     *     checked_at: string|null,
     *     school_confirmations: list<array{user_id: int, comment: string|null}>
     * }
     */
    public static function for(DiaryWeek $week): array
    {
        $week->loadMissing('schoolConfirmations');

        return [
            'number' => $week->number,
            'starts_on' => $week->starts_on->toDateString(),
            'ends_on' => $week->ends_on->toDateString(),
            'status' => $week->status->value,
            'report_path' => $week->report_path,
            'student_comment' => $week->student_comment,
            'reviewer_comment' => $week->reviewer_comment,
            'submission_open_until' => $week->submission_open_until?->toDateString(),
            'submitted_at' => $week->submitted_at?->toIso8601String(),
            'checked_at' => $week->checked_at?->toIso8601String(),
            'school_confirmations' => array_values(
                $week->schoolConfirmations
                    ->map(static fn (DiaryWeekSchoolConfirmation $confirmation): array => [
                        'user_id' => $confirmation->user_id,
                        'comment' => $confirmation->comment,
                    ])
                    ->all(),
            ),
        ];
    }
}
