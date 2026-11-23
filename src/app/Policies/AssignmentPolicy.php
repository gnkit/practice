<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Assignment;
use App\Models\User;
use App\Support\OrdersAccess;

class AssignmentPolicy
{
    public function viewAny(User $user): bool
    {
        return OrdersAccess::canView($user);
    }

    public function view(User $user, Assignment $assignment): bool
    {
        return OrdersAccess::canView($user);
    }

    public function create(User $user): bool
    {
        return OrdersAccess::canManageAssignments($user);
    }

    public function update(User $user, Assignment $assignment): bool
    {
        return OrdersAccess::canManageAssignments($user);
    }

    public function delete(User $user, Assignment $assignment): bool
    {
        return OrdersAccess::canManageAssignments($user);
    }
}
