<?php

declare(strict_types=1);

namespace App\Enums;

enum OrderType: string
{
    case Direction = 'direction';
    case BaseChange = 'base_change';
    case Extension = 'extension';
    case Dismissal = 'dismissal';

    public function requiresParent(): bool
    {
        return $this !== self::Direction;
    }
}
