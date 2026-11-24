<?php

declare(strict_types=1);

namespace App\Enums;

enum DiaryReviewerRole: string
{
    case Tutor = 'tutor';
    case Predm = 'predm';
    case Klruk = 'klruk';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Tutor => 'Тьютор',
            self::Predm => 'Предметник',
            self::Klruk => 'Класрук',
            self::Other => 'Другое',
        };
    }
}
