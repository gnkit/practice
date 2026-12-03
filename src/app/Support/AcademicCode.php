<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Academic codes come from Platonus/Excel in mixed Latin/Cyrillic forms:
 * "6В02113", "(6B02113) Дизайн интерьера", "B031". Store one canonical
 * Latin-uppercase form so lookups and uniqueness checks are stable.
 */
final class AcademicCode
{
    private const CYRILLIC = ['В', 'М', 'Д', 'в', 'м', 'д'];

    private const LATIN = ['B', 'M', 'D', 'B', 'M', 'D'];

    public static function normalize(string $value): string
    {
        $value = str_replace(self::CYRILLIC, self::LATIN, trim($value));
        $value = preg_replace('/[^A-Za-z0-9]/', '', $value) ?? '';

        return strtoupper($value);
    }

    /**
     * @return array{code: string, name: string|null}
     */
    public static function parse(string $value): array
    {
        $value = trim($value);

        if ($value === '') {
            return ['code' => '', 'name' => null];
        }

        // Platonus codes are digit/letter/digit sequences and may contain
        // spaces or hyphens: "6В 02113", "B-031", "(6B02113) Название".
        if (preg_match(
            '/^\s*\(?\s*([0-9]{0,2})\s*([A-Za-zА-Яа-яЁё])\s*[-–]?\s*([0-9]{2,})/u',
            $value,
            $matches,
        ) === 1) {
            $name = trim(substr($value, strlen($matches[0])));
            $name = trim($name, " \t\n\r\0\x0B;»(),.");

            return [
                'code' => self::normalize($matches[1].$matches[2].$matches[3]),
                'name' => $name === '' ? null : $name,
            ];
        }

        return ['code' => self::normalize($value), 'name' => null];
    }
}
