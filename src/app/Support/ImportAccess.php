<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;

final class ImportAccess
{
    public static function canManage(?User $user): bool
    {
        return $user !== null && $user->hasAnyRole(['admin', 'umo']);
    }
}
