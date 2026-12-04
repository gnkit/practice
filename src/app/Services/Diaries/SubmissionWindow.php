<?php

declare(strict_types=1);

namespace App\Services\Diaries;

use App\Enums\DiaryWeekStatus;
use App\Models\DiaryWeek;
use Carbon\CarbonImmutable;

/**
 * A week accepts files and submission from its first day until its last day.
 * Dates are persisted on the week; after the natural window only a staff-opened
 * window can extend the deadline.
 */
final class SubmissionWindow
{
    public const STATE_NOT_STARTED = 'not_started';

    public const STATE_OPEN = 'open';

    public const STATE_CLOSED = 'closed';

    public static function state(DiaryWeek $week): string
    {
        $today = CarbonImmutable::today();

        if ($today->lt($week->starts_on)) {
            return self::STATE_NOT_STARTED;
        }

        if ($today->lte(self::deadline($week))) {
            return self::STATE_OPEN;
        }

        return self::STATE_CLOSED;
    }

    public static function isOpen(DiaryWeek $week): bool
    {
        return $week->status === DiaryWeekStatus::Draft
            && self::state($week) === self::STATE_OPEN;
    }

    /**
     * Opening only makes sense after the natural window has closed, or to
     * extend an already opened submission.
     */
    public static function canBeOpened(DiaryWeek $week): bool
    {
        return CarbonImmutable::today()->gt($week->ends_on)
            || $week->submission_open_until !== null;
    }

    public static function deadline(DiaryWeek $week): CarbonImmutable
    {
        $openUntil = $week->submission_open_until;

        if ($openUntil !== null && $openUntil->gt($week->ends_on)) {
            return $openUntil;
        }

        return $week->ends_on;
    }
}
