<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Institution;
use App\Models\User;

class InstitutionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('orders.view');
    }

    public function view(User $user, Institution $model): bool
    {
        return $user->can('orders.view');
    }

    public function create(User $user): bool
    {
        return $user->can('orders.manage');
    }

    public function update(User $user, Institution $model): bool
    {
        return $user->can('orders.manage');
    }

    public function delete(User $user, Institution $model): bool
    {
        return $user->can('orders.manage');
    }
}
