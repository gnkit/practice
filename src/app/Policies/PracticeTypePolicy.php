<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\PracticeType;
use App\Models\User;
use App\Support\OrdersAccess;

class PracticeTypePolicy
{
    public function viewAny(User $user): bool
    {
        return OrdersAccess::canView($user);
    }

    public function view(User $user, PracticeType $model): bool
    {
        return OrdersAccess::canView($user);
    }

    public function create(User $user): bool
    {
        return OrdersAccess::canManageOrders($user);
    }

    public function update(User $user, PracticeType $model): bool
    {
        return OrdersAccess::canManageOrders($user);
    }

    public function delete(User $user, PracticeType $model): bool
    {
        return OrdersAccess::canManageOrders($user);
    }
}
