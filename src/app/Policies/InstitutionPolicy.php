<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Institution;
use App\Models\User;
use App\Support\OrdersAccess;

class InstitutionPolicy
{
    public function viewAny(User $user): bool
    {
        return OrdersAccess::canView($user);
    }

    public function view(User $user, Institution $model): bool
    {
        return OrdersAccess::canView($user);
    }

    public function create(User $user): bool
    {
        return OrdersAccess::canManageOrders($user);
    }

    public function update(User $user, Institution $model): bool
    {
        return OrdersAccess::canManageOrders($user);
    }

    public function delete(User $user, Institution $model): bool
    {
        return OrdersAccess::canManageOrders($user);
    }
}
