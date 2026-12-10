<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\UserStatus;
use App\Models\User;

/**
 * One rule for "who may be an assignment tutor". The request validators and
 * both assignment write paths must agree; a blocked or pending teacher is
 * never a valid tutor.
 */
final class TutorEligibility
{
    public const NOT_TEACHER = 'not_teacher';

    public const NOT_ACTIVE = 'not_active';

    public static function reason(User $tutor): ?string
    {
        if (! $tutor->hasRole('teacher')) {
            return self::NOT_TEACHER;
        }

        if ($tutor->status !== UserStatus::Active) {
            return self::NOT_ACTIVE;
        }

        return null;
    }
}
