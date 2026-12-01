<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Order;
use App\Models\User;
use App\Support\DataScope;

class OrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->canRead($user);
    }

    public function view(User $user, Order $model): bool
    {
        return $this->canRead($user)
            && DataScope::canViewOrder($user, $model);
    }

    public function create(User $user): bool
    {
        return $user->can('orders.manage');
    }

    public function update(User $user, Order $model): bool
    {
        return $user->can('orders.manage');
    }

    public function delete(User $user, Order $model): bool
    {
        return $user->can('orders.manage');
    }

    private function canRead(User $user): bool
    {
        return $user->can('orders.view') || $user->can('orders.manage');
    }
}
