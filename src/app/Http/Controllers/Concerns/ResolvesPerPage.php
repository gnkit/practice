<?php

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;

trait ResolvesPerPage
{
    protected function perPage(Request $request, int $default = 20, int $max = 100): int
    {
        $value = $request->integer('per_page');

        if ($value < 1) {
            return $default;
        }

        return min($value, $max);
    }
}
