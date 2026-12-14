<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Verbal document date (Правила документирования РК, п. 21): day and year
 * in digits, month spelled out. Used for the order date+number line on the
 * letterhead rule. Section body text is free-form (spec 118) — no period
 * generation from section dates.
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
}
