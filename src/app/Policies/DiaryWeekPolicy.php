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
use App\Support\SchoolRepresentative;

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
        return $this->canManageWindow($user, $week)
            && $week->diary?->final_grade === null
            && $week->status === DiaryWeekStatus::Draft
            && SubmissionWindow::canBeOpened($week);
    }

    public function closeSubmission(User $user, DiaryWeek $week): bool
    {
        return $this->canManageWindow($user, $week);
    }

    /**
     * Who may open or close the submission window of a week (093):
     * staff with diaries.manage in scope, the assignment tutor in an active
     * staff role (canReview already limits that branch to kind tutor and
     * excludes external/student), or staff holding the narrow
     * diaries.extend_submission in the diary's placement scope. Every branch
     * also needs the ordinary diaries.view permission.
     */
    private function canManageWindow(User $user, DiaryWeek $week): bool
    {
        if ($week->diary === null || ! $user->can('diaries.view')) {
            return false;
        }

        if ($this->canReview($user, $week)) {
            return true;
        }

        return $user->can('extendSubmission', $week->diary);
    }

    public function check(User $user, DiaryWeek $week): bool
    {
        return $this->canReview($user, $week)
            && $week->diary?->final_grade === null
            && $week->status === DiaryWeekStatus::Submitted;
    }

    /**
     * Broad organization-representative check used for removal and to turn a
     * confirmation of a draft week into a 422 instead of a 403.
     */
    public function manageWeekConfirmation(User $user, DiaryWeek $week): bool
    {
        return $user->can('diaries.view')
            && $week->diary !== null
            && $week->diary->final_grade === null
            && SchoolRepresentative::matches($user, $week->diary);
    }

    public function confirmWeek(User $user, DiaryWeek $week): bool
    {
        return $this->manageWeekConfirmation($user, $week)
            && in_array($week->status, [DiaryWeekStatus::Submitted, DiaryWeekStatus::Checked], true);
    }

    public function returnWeek(User $user, DiaryWeek $week): bool
    {
        if (! $this->canReview($user, $week)) {
            return false;
        }

        if ($week->diary?->final_grade !== null) {
            return false;
        }

        // A checked week is accepted, but the tutor or staff with
        // diaries.manage may still reopen it for a correction before
        // publication. canReview() above already limits this to those actors.
        return in_array($week->status, [DiaryWeekStatus::Submitted, DiaryWeekStatus::Checked], true);
    }

    private function canReview(User $user, DiaryWeek $week): bool
    {
        if (! $user->can('diaries.view')) {
            return false;
        }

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
        return $user->can('diaries.view')
            && $user->can('diaries.manage')
            && $week->diary !== null
            && DataScope::canManageDiary($user, $week->diary);
    }

    private function ownedOpenDraft(User $user, DiaryWeek $week): bool
    {
        if (! $user->can('diaries.view')
            || ! $user->hasRole('student')
            || ! SubmissionWindow::isOpen($week)) {
            return false;
        }

        return $week->diary()
            ->whereHas('assignment', fn ($query) => $query->where('student_id', $user->id))
            ->exists();
    }
}
