<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Search terms are user input passed to LIKE. Two characters is the minimum
 * that can narrow a list, and %/_ must not turn a search into a wildcard scan.
 */
final class SearchTerm
{
    public static function pattern(?string $value): ?string
    {
        $term = trim((string) $value);

        if (mb_strlen($term) < 2) {
            return null;
        }

        return '%'.addcslashes($term, '\\%_').'%';
    }
}
