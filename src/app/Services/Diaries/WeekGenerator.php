<?php

declare(strict_types=1);

namespace App\Services\Diaries;

use Carbon\CarbonImmutable;

/**
 * Initial week boundaries come from the approved diary period.
 *
 * Week N starts at `starts_on + 7 * (N - 1)` and ends six days later; the last
 * week is cut at `ends_on`. Dates are persisted on `diary_weeks` when the
 * diary is created — runtime display, deadlines and reports must read the
 * stored columns, never call this class.
 */
final class WeekGenerator
{
    public function count(string $startsOn, string $endsOn): int
    {
        $start = CarbonImmutable::parse($startsOn)->startOfDay();
        $end = CarbonImmutable::parse($endsOn)->startOfDay();

        if ($end->lt($start)) {
            return 0;
        }

        $days = (int) $start->diffInDays($end) + 1;

        return (int) ceil($days / 7);
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function boundsFor(string $startsOn, string $endsOn, int $number): array
    {
        $start = CarbonImmutable::parse($startsOn)->startOfDay()->addDays(7 * ($number - 1));
        $end = $start->addDays(6);
        $limit = CarbonImmutable::parse($endsOn)->startOfDay();

        if ($end->gt($limit)) {
            $end = $limit;
        }

        return [$start, $end];
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function bounds(string $startsOn, string $endsOn, int $number): array
    {
        return self::boundsFor($startsOn, $endsOn, $number);
    }

    /**
     * The first Monday strictly after the given date. Friday + 3, Sunday + 1,
     * Monday + 7; used by the legacy added-week rhythm (Mon–Sun).
     */
    public function nextMondayStart(string $value): CarbonImmutable
    {
        $date = CarbonImmutable::parse($value)->startOfDay();
        $dayOfWeek = (int) $date->dayOfWeekIso;

        return $date->addDays($dayOfWeek === 1 ? 7 : 8 - $dayOfWeek);
    }
}
