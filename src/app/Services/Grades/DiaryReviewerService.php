<?php

declare(strict_types=1);

namespace App\Services\Grades;

use App\Enums\DiaryReviewerKind;
use App\Models\Diary;
use App\Models\DiaryReviewer;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DiaryReviewerService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly FinalGradeService $grades,
        private readonly Gate $gate,
    ) {}

    public function add(Diary $diary, User $user, User $actor): DiaryReviewer
    {
        $this->guardNotPublished($diary);

        $exists = $diary->reviewers()->where('user_id', $user->id)->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'user_id' => __('messages.grades.reviewer_duplicate'),
            ]);
        }

        /** @var DiaryReviewer $reviewer */
        $reviewer = $diary->reviewers()->create([
            'user_id' => $user->id,
        ]);

        $this->audit->log($actor, 'reviewer.added', $reviewer, [], [
            'diary_id' => $diary->id,
            'user_id' => $user->id,
            'role' => DiaryReviewerKind::External->value,
        ]);

        return $reviewer->load(['user', 'diary']);
    }

    public function remove(DiaryReviewer $reviewer, User $actor): void
    {
        $this->guardNotPublished($reviewer->diary);

        if (DiaryReviewerKind::for($reviewer, $reviewer->diary) === DiaryReviewerKind::Tutor) {
            throw ValidationException::withMessages([
                'reviewer' => __('messages.grades.tutor_removal_forbidden'),
            ]);
        }

        DB::transaction(function () use ($reviewer, $actor): void {
            $this->removeSchoolConfirmations($reviewer, $actor);

            $this->audit->log($actor, 'reviewer.removed', $reviewer, [
                'diary_id' => $reviewer->diary_id,
                'user_id' => $reviewer->user_id,
                'role' => DiaryReviewerKind::External->value,
                'grade' => $reviewer->grade,
            ]);

            $reviewer->delete();
        });
    }

    public function grade(DiaryReviewer $reviewer, ?int $grade, User $actor): DiaryReviewer
    {
        $this->gate->forUser($actor)->authorize('grade', $reviewer);

        $this->guardNotPublished($reviewer->diary);

        $before = ['grade' => $reviewer->grade];

        $reviewer->update(['grade' => $grade]);

        $this->audit->log($actor, 'grade.updated', $reviewer, $before, [
            'grade' => $grade,
        ]);

        return $reviewer->refresh()->load(['user', 'diary']);
    }

    public function regrade(
        DiaryReviewer $reviewer,
        int $grade,
        string $reason,
        User $actor,
    ): DiaryReviewer {
        if ($reviewer->diary?->final_grade === null) {
            throw ValidationException::withMessages([
                'grade' => __('messages.grades.not_published'),
            ]);
        }

        $before = ['grade' => $reviewer->grade];

        $reviewer->update(['grade' => $grade]);

        $this->audit->log($actor, 'grade.regraded', $reviewer, $before, [
            'grade' => $grade,
            'reason' => $reason,
        ]);

        $this->grades->recalculate($reviewer->diary, $actor, $reason);

        return $reviewer->refresh()->load(['user', 'diary']);
    }

    private function removeSchoolConfirmations(DiaryReviewer $reviewer, User $actor): void
    {
        $diary = $reviewer->diary;

        if ($diary === null) {
            return;
        }

        $weeks = $diary->weeks()
            ->whereHas(
                'schoolConfirmations',
                fn (Builder $query) => $query->where('user_id', $reviewer->user_id),
            )
            ->get();

        foreach ($weeks as $week) {
            $confirmation = $week->schoolConfirmations()
                ->where('user_id', $reviewer->user_id)
                ->first();

            if ($confirmation === null) {
                continue;
            }

            $this->audit->log($actor, 'week.school_confirmation_removed', $week, [
                'confirmation_id' => $confirmation->id,
                'user_id' => $reviewer->user_id,
                'comment' => $confirmation->comment,
                'source' => 'reviewer_removed',
            ]);

            $confirmation->delete();
        }
    }

    private function guardNotPublished(?Diary $diary): void
    {
        if ($diary !== null && $diary->final_grade !== null) {
            throw ValidationException::withMessages([
                'diary' => __('messages.grades.published_locked'),
            ]);
        }
    }
}
