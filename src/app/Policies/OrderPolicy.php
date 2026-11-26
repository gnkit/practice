<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Order;
use App\Models\User;
use App\Support\DataScope;
use App\Support\OrdersAccess;

class OrderPolicy
{
    public function viewAny(User $user): bool
    {
        return OrdersAccess::canView($user);
    }

    public function view(User $user, Order $model): bool
    {
        if (! OrdersAccess::canView($user)) {
            return false;
        }

        if (DataScope::isGlobal($user)) {
            return true;
        }

        return DataScope::canViewOrder($user, $model);
    }

    public function create(User $user): bool
    {
        return OrdersAccess::canManageOrders($user);
    }

    public function update(User $user, Order $model): bool
    {
        return OrdersAccess::canManageOrders($user);
    }

    public function delete(User $user, Order $model): bool
    {
        return OrdersAccess::canManageOrders($user);
    }
}
