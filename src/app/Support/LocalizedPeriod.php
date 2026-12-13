<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Kazakh/Russian practice-period wording used by the order document.
 */
final class LocalizedPeriod
{
    /** @var array<int, string> */
    private const KK_MONTHS = [
        1 => 'қаңтар', 2 => 'ақпан', 3 => 'наурыз', 4 => 'сәуір',
        5 => 'мамыр', 6 => 'маусым', 7 => 'шілде', 8 => 'тамыз',
        9 => 'қыркүйек', 10 => 'қазан', 11 => 'қараша', 12 => 'желтоқсан',
    ];

    /** @var array<int, string> */
    private const RU_MONTHS = [
        1 => 'января', 2 => 'февраля', 3 => 'марта', 4 => 'апреля',
        5 => 'мая', 6 => 'июня', 7 => 'июля', 8 => 'августа',
        9 => 'сентября', 10 => 'октября', 11 => 'ноября', 12 => 'декабря',
    ];

    public static function range(?Carbon $from, ?Carbon $to, string $locale): string
    {
        if ($from === null || $to === null) {
            return '';
        }

        return match ($locale) {
            'kk' => sprintf(
                '%s жылғы %d %s%s %s жылғы %d %s аралығына',
                $from->year,
                $from->day,
                self::KK_MONTHS[$from->month] ?? $from->format('m'),
                self::kkAblative(self::KK_MONTHS[$from->month] ?? ''),
                $to->year,
                $to->day,
                self::KK_MONTHS[$to->month] ?? $to->format('m'),
            ),
            'ru' => sprintf(
                'с %d %s %d по %d %s %d',
                $from->day,
                self::RU_MONTHS[$from->month] ?? $from->format('m'),
                $from->year,
                $to->day,
                self::RU_MONTHS[$to->month] ?? $to->format('m'),
                $to->year,
            ),
            default => $from->format('d.m.Y').' – '.$to->format('d.m.Y'),
        };
    }

    public static function date(?Carbon $date, string $locale): string
    {
        if ($date === null) {
            return '';
        }

        return match ($locale) {
            'kk' => sprintf('%d %s %d', $date->day, self::KK_MONTHS[$date->month] ?? $date->format('m'), $date->year),
            'ru' => sprintf('%d %s %d', $date->day, self::RU_MONTHS[$date->month] ?? $date->format('m'), $date->year),
            default => $date->format('d.m.Y'),
        };
    }

    private static function kkAblative(string $month): string
    {
        if ($month === '') {
            return 'дан';
        }

        $last = mb_substr($month, -1);

        return in_array($last, ['а', 'ә', 'е', 'ё', 'и', 'о', 'ө', 'у', 'ү', 'ы', 'і'], true)
            ? 'ден'
            : 'дан';
    }
}
