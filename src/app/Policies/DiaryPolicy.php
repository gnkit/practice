<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Diary;
use App\Models\User;
use App\Services\Grades\FinalGradeService;

class DiaryPolicy
{
    public function __construct(private readonly FinalGradeService $grades) {}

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
        return $user->can('diaries.manage') && $diary->final_grade === null;
    }

    public function manageReviewers(User $user, Diary $diary): bool
    {
        return $user->can('diaries.manage') && $diary->final_grade === null;
    }

    public function publish(User $user, Diary $diary): bool
    {
        return $user->can('diaries.manage')
            && $diary->final_grade === null
            && $this->grades->blockers($diary) === [];
    }

    public function inviteReviewer(User $user, Diary $diary): bool
    {
        return $diary->final_grade === null
            && $user->hasRole('student')
            && $diary->assignment()->where('student_id', $user->id)->exists();
    }
}
