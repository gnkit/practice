<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;

/**
 * The reviewer label is derived from the user's global role, so the diary never
 * stores a second, possibly conflicting, copy of it.
 */
final class DiaryReviewerRoles
{
    public static function forUser(User $user): string
    {
        $role = $user->getRoleNames()->first();

        return match ($role) {
            'teacher' => 'tutor',
            'subject_teacher' => 'predm',
            'class_teacher' => 'klruk',
            default => 'other',
        };
    }

    public static function label(string $role): string
    {
        return match ($role) {
            'tutor' => 'Руководитель',
            'predm' => 'Предметник',
            'klruk' => 'Классрук',
            default => 'Другое',
        };
    }
}
