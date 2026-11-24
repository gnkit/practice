<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

final class OverlapsRequireConfirmation extends RuntimeException
{
    /**
     * @param  list<array<string, mixed>>  $warnings
     */
    public function __construct(public readonly array $warnings)
    {
        parent::__construct('Overlaps require confirmation.');
    }
}
