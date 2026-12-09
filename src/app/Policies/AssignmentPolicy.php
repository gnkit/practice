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

    /**
     * A tutor is an assignment field, not a removable diary reviewer. Before
     * publication the ordinary assignment scope is enough; after publication
     * the change is a composition correction and needs diaries.regrade too.
     */
    public function changeTutor(User $user, Assignment $assignment): bool
    {
        if (! $user->can('diaries.view') || ! $this->update($user, $assignment)) {
            return false;
        }

        $diary = $assignment->relationLoaded('diary')
            ? $assignment->diary
            : $assignment->diary()->first();

        return $diary === null
            || $diary->final_grade === null
            || $user->can('diaries.regrade');
    }

    public function delete(User $user, Assignment $assignment): bool
    {
        return $user->can('assignments.manage')
            && DataScope::canManageAssignment($user, $assignment);
    }
}
