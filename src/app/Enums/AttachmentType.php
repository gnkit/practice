<?php

declare(strict_types=1);

namespace App\Enums;

enum AttachmentType: string
{
    case Task = 'task';
    case Report = 'report';
    case Explanation = 'explanation';

    public function label(): string
    {
        return match ($this) {
            self::Task => 'Задание',
            self::Report => 'Отчёт',
            self::Explanation => 'Пояснение',
        };
    }
}
