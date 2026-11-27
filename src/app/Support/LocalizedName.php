<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\App;

/**
 * Picks a reference name for the current locale. Russian is the base: a
 * missing kk/en translation always falls back to it.
 */
final class LocalizedName
{
    public static function resolve(?string $ru, ?string $kk, ?string $en): ?string
    {
        return match (App::getLocale()) {
            'kk' => $kk ?: $ru,
            'en' => $en ?: $ru,
            default => $ru,
        };
    }
}
