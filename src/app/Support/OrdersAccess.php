<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;

final class OrdersAccess
{
    public static function canView(User $user): bool
    {
        return $user->can('orders.view');
    }

    public static function canManageOrders(User $user): bool
    {
        return $user->can('orders.manage');
    }

    public static function canManageAssignments(User $user): bool
    {
        return $user->can('assignments.manage');
    }
}
