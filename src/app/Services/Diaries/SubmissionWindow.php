<?php

declare(strict_types=1);

namespace App\Services\Diaries;

use App\Enums\DiaryWeekStatus;
use App\Models\DiaryWeek;
use Carbon\CarbonImmutable;

/**
 * A week accepts files and submission from its first day until the end of the
 * next day after `ends_on` (088 alignment with ТЗ §10.1). After that only a
 * staff-opened window can extend the deadline.
 */
final class SubmissionWindow
{
    public const STATE_NOT_STARTED = 'not_started';

    public const STATE_OPEN = 'open';

    public const STATE_CLOSED = 'closed';

    /** One submission-window extension may add at most one week (088). */
    public const MAX_EXTENSION_DAYS = 7;

    /** The latest date an actor may set for one extension. */
    public static function maxOpenUntil(): CarbonImmutable
    {
        return CarbonImmutable::today()->addDays(self::MAX_EXTENSION_DAYS);
    }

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
        return CarbonImmutable::today()->gt(self::deadline($week))
            || $week->submission_open_until !== null;
    }

    /**
     * Natural deadline is the end of the day after the stored week end;
     * an existing extension never shortens it.
     */
    public static function deadline(DiaryWeek $week): CarbonImmutable
    {
        $natural = $week->ends_on->addDay();
        $openUntil = $week->submission_open_until;

        if ($openUntil !== null && $openUntil->gt($natural)) {
            return $openUntil;
        }

        return $natural;
    }

    /**
     * Return/revision deadline: until the end of practice, but never less
     * than one week after today. Late returns after practice end still get
     * a working grace period instead of an impossible past date.
     */
    public static function returnMax(DiaryWeek $week): CarbonImmutable
    {
        $week->loadMissing('diary');

        $minimum = CarbonImmutable::today()->addDays(self::MAX_EXTENSION_DAYS);
        $diaryEnd = $week->diary?->ends_on;
        $practiceEnd = $diaryEnd !== null
            ? CarbonImmutable::instance($diaryEnd)->addDay()
            : null;

        if ($practiceEnd !== null && $practiceEnd->gt($minimum)) {
            return $practiceEnd;
        }

        return $minimum;
    }
}
