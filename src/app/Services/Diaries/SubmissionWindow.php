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
    public static function isOpen(DiaryWeek $week): bool
    {
        if ($week->status !== DiaryWeekStatus::Draft) {
            return false;
        }

        $today = CarbonImmutable::today();
        [$startsOn, $endsOn] = self::bounds($week);

        if ($today->lt($startsOn)) {
            return false;
        }

        if ($today->lte($endsOn)) {
            return true;
        }

        return $week->submission_open_until !== null
            && $today->lte($week->submission_open_until);
    }

    public static function deadline(DiaryWeek $week): CarbonImmutable
    {
        [, $endsOn] = self::bounds($week);

        $openUntil = $week->submission_open_until;

        return $openUntil !== null && $openUntil->gt($endsOn) ? $openUntil : $endsOn;
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private static function bounds(DiaryWeek $week): array
    {
        $diary = $week->diary;

        return WeekGenerator::boundsFor(
            $diary->starts_on->toDateString(),
            $diary->ends_on->toDateString(),
            $week->number,
        );
    }
}
