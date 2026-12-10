<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Diary;
use App\Models\User;
use App\Support\DataScope;
use App\Support\SchoolRepresentative;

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

        $own = $user->hasRole('student')
            && $diary->assignment()->where('student_id', $user->id)->exists();

        $reviewer = $diary->reviewers()->where('user_id', $user->id)->exists();

        $staff = ($user->can('orders.view')
                || $user->can('diaries.manage')
                || $user->can('diaries.manage_past_submission')
                || $user->can('diaries.regrade')
                || $user->can('diaries.view_all')
                // 093: a scoped staff role that may extend submission windows
                // gets the same scoped read path as the other staff markers.
                || $user->can('diaries.extend_submission'))
            && DataScope::canViewDiary($user, $diary);

        return $own || $reviewer || $staff;
    }

    /**
     * Narrow submission-window write (093). Requires the ordinary diary read
     * permission so the window write never becomes a read path of its own.
     */
    public function extendSubmission(User $user, Diary $diary): bool
    {
        return $user->can('diaries.view')
            && ($user->can('diaries.manage') || $user->can('diaries.extend_submission'))
            && $diary->final_grade === null
            && DataScope::canManageDiary($user, $diary);
    }

    public function update(User $user, Diary $diary): bool
    {
        return $user->can('diaries.view')
            && $user->can('diaries.manage')
            && DataScope::canManageDiary($user, $diary)
            && $diary->final_grade === null;
    }

    public function manageReviewers(User $user, Diary $diary): bool
    {
        return $this->update($user, $diary);
    }

    /**
     * Post-publication reviewer composition correction. It is deliberately
     * separate from manageReviewers(): the ordinary composition is closed once
     * the final grade exists, and only the regrade permission may reopen it.
     */
    public function correctReviewersAfterPublication(User $user, Diary $diary): bool
    {
        return $user->can('diaries.view')
            && $user->can('diaries.regrade')
            && DataScope::canManageDiary($user, $diary)
            && $diary->final_grade !== null;
    }

    /**
     * Correcting persisted week dates is performed by staff with the
     * manage-past-submission permission inside their placement. A published
     * diary is rejected by the service with 422, not 403, so the client gets
     * the precise `published_period_locked` code.
     */
    public function correctPeriod(User $user, Diary $diary): bool
    {
        return $user->can('diaries.view')
            && $user->can('diaries.manage_past_submission')
            && DataScope::canManageDiary($user, $diary);
    }

    public function manageSchoolCharacteristic(User $user, Diary $diary): bool
    {
        if (! $user->can('diaries.view') || $diary->final_grade !== null) {
            return false;
        }

        if ($user->can('diaries.manage') && DataScope::canManageDiary($user, $diary)) {
            return true;
        }

        return SchoolRepresentative::matches($user, $diary);
    }

    public function publish(User $user, Diary $diary): bool
    {
        // Blockers are returned by FinalGradeService as a 422 with reasons;
        // checking them here would turn every blocker into a generic 403.
        return $user->can('diaries.view')
            && $user->can('diaries.manage')
            && DataScope::canManageDiary($user, $diary)
            && $diary->final_grade === null;
    }

    public function inviteReviewer(User $user, Diary $diary): bool
    {
        if (! $user->can('diaries.view')
            || $diary->final_grade !== null
            || ! $user->hasRole('student')) {
            return false;
        }

        $diary->loadMissing('assignment');

        return (int) $diary->assignment?->student_id === $user->id;
    }
}
