<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;

/**
 * The reviewer label is derived from the user's roles, so the diary never
 * stores a second, possibly conflicting, copy of it.
 */
final class DiaryReviewerRoles
{
    public static function forUser(User $user): string
    {
        if ($user->hasRole('external_reviewer')) {
            return 'external';
        }

        if ($user->hasRole('teacher')) {
            return 'tutor';
        }

        return 'other';
    }

    public static function label(string $role): string
    {
        return match ($role) {
            'tutor' => __('messages.reviewer.tutor'),
            'external' => __('messages.reviewer.external'),
            default => __('messages.reviewer.other'),
        };
    }
}
