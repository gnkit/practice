<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\DiaryWeekStatus;
use App\Models\DiaryWeek;
use App\Models\User;

class DiaryWeekPolicy
{
    public function update(User $user, DiaryWeek $week): bool
    {
        return $this->ownedDraft($user, $week);
    }

    public function submit(User $user, DiaryWeek $week): bool
    {
        return $this->ownedDraft($user, $week);
    }

    public function uploadReport(User $user, DiaryWeek $week): bool
    {
        return $this->ownedDraft($user, $week);
    }

    public function deleteReport(User $user, DiaryWeek $week): bool
    {
        return $this->ownedDraft($user, $week);
    }

    private function ownedDraft(User $user, DiaryWeek $week): bool
    {
        if (! $user->hasRole('student') || $week->status !== DiaryWeekStatus::Draft) {
            return false;
        }

        return $week->diary()
            ->whereHas('assignment', fn ($query) => $query->where('student_id', $user->id))
            ->exists();
    }
}
