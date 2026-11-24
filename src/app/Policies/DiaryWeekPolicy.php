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

    public function check(User $user, DiaryWeek $week): bool
    {
        return $this->canReview($user, $week)
            && $week->status === DiaryWeekStatus::Submitted;
    }

    public function returnWeek(User $user, DiaryWeek $week): bool
    {
        return $this->canReview($user, $week)
            && $week->status === DiaryWeekStatus::Submitted;
    }

    public function uploadExplanation(User $user, DiaryWeek $week): bool
    {
        return $this->canReview($user, $week)
            && $week->status !== DiaryWeekStatus::Draft;
    }

    public function deleteExplanation(User $user, DiaryWeek $week): bool
    {
        return $this->uploadExplanation($user, $week);
    }

    private function canReview(User $user, DiaryWeek $week): bool
    {
        if ($user->can('diaries.manage')) {
            return true;
        }

        if (! $user->hasRole('teacher') || $week->diary === null) {
            return false;
        }

        return $week->diary->reviewers()->where('user_id', $user->id)->exists();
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
