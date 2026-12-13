<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\PracticeType;
use App\Models\User;
use App\Support\ReferenceAccess;

class PracticeTypePolicy
{
    public function viewAny(User $user): bool
    {
        return ReferenceAccess::canRead($user);
    }

    public function view(User $user, PracticeType $type): bool
    {
        return ReferenceAccess::canRead($user);
    }
}
