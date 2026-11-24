<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\DiaryWeekStatus;
use App\Models\DiaryWeek;
use App\Models\User;
use App\Services\Diaries\SubmissionWindow;

class DiaryWeekPolicy
{
    public function update(User $user, DiaryWeek $week): bool
    {
        return $this->ownedOpenDraft($user, $week);
    }

    public function submit(User $user, DiaryWeek $week): bool
    {
        return $this->ownedOpenDraft($user, $week);
    }

    public function uploadReport(User $user, DiaryWeek $week): bool
    {
        return $this->ownedOpenDraft($user, $week);
    }

    public function deleteReport(User $user, DiaryWeek $week): bool
    {
        return $this->ownedOpenDraft($user, $week);
    }

    public function openSubmission(User $user, DiaryWeek $week): bool
    {
        return $user->can('diaries.manage')
            && $week->status === DiaryWeekStatus::Draft
            && SubmissionWindow::canBeOpened($week);
    }

    public function closeSubmission(User $user, DiaryWeek $week): bool
    {
        return $user->can('diaries.manage');
    }

    private function ownedOpenDraft(User $user, DiaryWeek $week): bool
    {
        if (! $user->hasRole('student') || ! SubmissionWindow::isOpen($week)) {
            return false;
        }

        return $week->diary()
            ->whereHas('assignment', fn ($query) => $query->where('student_id', $user->id))
            ->exists();
    }
}
