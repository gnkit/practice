<?php

declare(strict_types=1);

namespace App\Enums;

enum DiaryWeekStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Checked = 'checked';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Черновик',
            self::Submitted => 'Сдан',
            self::Checked => 'Проверен',
        };
    }
}
