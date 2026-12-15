<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\OrderStatus;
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
        return $user->can('orders.manage')
            && DataScope::hasWritePlacement($user);
    }

    public function update(User $user, Order $model): bool
    {
        return $model->status === OrderStatus::Draft
            && $user->can('orders.manage')
            && DataScope::canManageOrder($user, $model);
    }

    public function delete(User $user, Order $model): bool
    {
        return $model->status === OrderStatus::Draft
            && $user->can('orders.manage')
            && DataScope::canManageOrder($user, $model);
    }

    public function submit(User $user, Order $model): bool
    {
        return $model->status === OrderStatus::Draft
            && $user->can('orders.manage')
            && DataScope::canManageOrder($user, $model);
    }

    public function approve(User $user, Order $model): bool
    {
        return $model->status === OrderStatus::OnApproval
            && $user->can('orders.approve')
            && DataScope::canViewOrder($user, $model);
    }

    public function returnToDraft(User $user, Order $model): bool
    {
        return $this->approve($user, $model);
    }

    public function withdraw(User $user, Order $model): bool
    {
        if ($model->status !== OrderStatus::OnApproval) {
            return false;
        }

        if ($user->activeRole() === 'admin') {
            return true;
        }

        return $user->can('orders.manage') && DataScope::canManageOrder($user, $model);
    }

    public function reopen(User $user, Order $model): bool
    {
        if ($model->status !== OrderStatus::Approved) {
            return false;
        }

        if ($user->activeRole() === 'admin') {
            return true;
        }

        return $user->activeRole() === 'academic_office'
            && $user->can('orders.register')
            && DataScope::canViewOrder($user, $model);
    }

    public function sign(User $user, Order $model): bool
    {
        return $model->status === OrderStatus::Approved
            && $user->can('orders.approve')
            && DataScope::canViewOrder($user, $model);
    }

    public function revertSign(User $user, Order $model): bool
    {
        return $model->status === OrderStatus::Signed
            && $user->activeRole() === 'admin'
            && $user->can('orders.revert_sign');
    }

    private function canRead(User $user): bool
    {
        return $user->can('orders.view') || $user->can('orders.manage');
    }
}
