<?php

declare(strict_types=1);

namespace App\Services\Diaries;

use App\Enums\DiaryWeekStatus;
use App\Models\DiaryWeek;
use Carbon\CarbonImmutable;

/**
 * A week accepts files and submission from its first day until its last day.
 * After that only a staff-opened window extends the deadline.
 */
final class SubmissionWindow
{
    public const STATE_NOT_STARTED = 'not_started';

    public const STATE_OPEN = 'open';

    public const STATE_CLOSED = 'closed';

    public static function state(DiaryWeek $week): string
    {
        $bounds = self::bounds($week);

        if ($bounds === null) {
            return self::STATE_CLOSED;
        }

        [$startsOn, $endsOn] = $bounds;
        $today = CarbonImmutable::today();

        if ($today->lt($startsOn)) {
            return self::STATE_NOT_STARTED;
        }

        if ($today->lte($endsOn)) {
            return self::STATE_OPEN;
        }

        if ($week->submission_open_until !== null && $today->lte($week->submission_open_until)) {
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
        $bounds = self::bounds($week);

        if ($bounds === null) {
            return false;
        }

        [, $endsOn] = $bounds;

        return CarbonImmutable::today()->gt($endsOn)
            || $week->submission_open_until !== null;
    }

    public static function deadline(DiaryWeek $week): CarbonImmutable
    {
        $bounds = self::bounds($week);
        $endsOn = $bounds[1] ?? CarbonImmutable::today();

        $openUntil = $week->submission_open_until;

        return $openUntil !== null && $openUntil->gt($endsOn) ? $openUntil : $endsOn;
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}|null
     */
    private static function bounds(DiaryWeek $week): ?array
    {
        $diary = $week->diary;

        if ($diary === null) {
            return null;
        }

        return WeekGenerator::boundsFor(
            $diary->starts_on->toDateString(),
            $diary->ends_on->toDateString(),
            $week->number,
        );
    }
}
