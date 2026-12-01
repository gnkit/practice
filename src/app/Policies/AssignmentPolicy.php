<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Assignment;
use App\Models\User;
use App\Support\DataScope;

class AssignmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('orders.view');
    }

    public function view(User $user, Assignment $assignment): bool
    {
        return $user->can('orders.view')
            && DataScope::canViewAssignment($user, $assignment);
    }

    public function create(User $user): bool
    {
        return $user->can('assignments.manage')
            && DataScope::hasWritePlacement($user);
    }

    public function update(User $user, Assignment $assignment): bool
    {
        return $user->can('assignments.manage')
            && DataScope::canManageAssignment($user, $assignment);
    }

    public function delete(User $user, Assignment $assignment): bool
    {
        return $user->can('assignments.manage')
            && DataScope::canManageAssignment($user, $assignment);
    }
}
