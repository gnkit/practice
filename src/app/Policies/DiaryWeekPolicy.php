<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\DiaryReviewerKind;
use App\Enums\DiaryWeekStatus;
use App\Models\DiaryWeek;
use App\Models\User;
use App\Services\Diaries\SubmissionWindow;
use App\Support\DataScope;
use App\Support\Rbac\RoleCatalog;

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
        return $this->canManageDiary($user, $week)
            && $week->diary?->final_grade === null
            && $week->status === DiaryWeekStatus::Draft
            && SubmissionWindow::canBeOpened($week);
    }

    public function closeSubmission(User $user, DiaryWeek $week): bool
    {
        return $this->canManageDiary($user, $week);
    }

    public function check(User $user, DiaryWeek $week): bool
    {
        return $this->canReview($user, $week)
            && $week->diary?->final_grade === null
            && $week->status === DiaryWeekStatus::Submitted;
    }

    public function returnWeek(User $user, DiaryWeek $week): bool
    {
        if (! $this->canReview($user, $week)) {
            return false;
        }

        if ($week->diary?->final_grade !== null) {
            return false;
        }

        if ($week->status === DiaryWeekStatus::Submitted) {
            return true;
        }

        // Reopening an already checked week is a correction: staff only.
        return $week->status === DiaryWeekStatus::Checked
            && $this->canManageDiary($user, $week);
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
        if ($this->canManageDiary($user, $week)) {
            return true;
        }

        if ($week->diary === null) {
            return false;
        }

        $reviewer = $week->diary->reviewers->firstWhere('user_id', $user->id);

        if ($reviewer === null || DiaryReviewerKind::for($reviewer, $week->diary) !== DiaryReviewerKind::Tutor) {
            return false;
        }

        return RoleCatalog::family($user->activeRole() ?? '') === 'staff';
    }

    private function canManageDiary(User $user, DiaryWeek $week): bool
    {
        return $user->can('diaries.manage')
            && $week->diary !== null
            && DataScope::canManageDiary($user, $week->diary);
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
