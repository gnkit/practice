<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Diary;
use App\Models\User;

class DiaryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('diaries.view');
    }

    public function view(User $user, Diary $diary): bool
    {
        if (! $user->can('diaries.view')) {
            return false;
        }

        // Staff with order access sees every diary. Scoped faculties and
        // departments arrive with the reports slice.
        if ($user->can('orders.view')) {
            return true;
        }

        if ($user->hasRole('student')) {
            return $diary->assignment()->where('student_id', $user->id)->exists();
        }

        return $diary->reviewers()->where('user_id', $user->id)->exists();
    }

    public function update(User $user, Diary $diary): bool
    {
        return $user->can('diaries.manage');
    }
}
