<?php

declare(strict_types=1);

namespace App\Services\Grades;

use App\Enums\DiaryReviewerKind;
use App\Models\Diary;
use App\Models\DiaryReviewer;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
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

    public function add(
        Diary $diary,
        User $user,
        User $actor,
        ?string $reason = null,
        bool $confirm = false,
    ): DiaryReviewer {
        $published = $this->guardCompositionChange($diary, $actor, $reason, $confirm);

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

        $after = [
            'diary_id' => $diary->id,
            'user_id' => $user->id,
            'role' => DiaryReviewerKind::External->value,
        ];

        if ($published) {
            $after['reason'] = $reason;
            $after['published'] = true;
            $after['source'] = 'composition_correction';
        }

        $this->audit->log($actor, 'reviewer.added', $reviewer, [], $after);

        return $reviewer->load(['user', 'diary']);
    }

    public function remove(
        DiaryReviewer $reviewer,
        User $actor,
        ?string $reason = null,
        bool $confirm = false,
    ): void {
        $diary = $reviewer->diary;
        $published = $this->guardCompositionChange($diary, $actor, $reason, $confirm);

        if (DiaryReviewerKind::for($reviewer, $reviewer->diary) === DiaryReviewerKind::Tutor) {
            throw ValidationException::withMessages([
                'reviewer' => __('messages.grades.tutor_removal_forbidden'),
            ]);
        }

        if ($diary !== null && $diary->reviewers()->count() <= 1) {
            throw ValidationException::withMessages([
                'reviewer' => __('messages.grades.last_reviewer'),
            ]);
        }

        DB::transaction(function () use ($reviewer, $actor, $published, $reason, $diary): void {
            $this->removeSchoolConfirmations($reviewer, $actor);

            $before = [
                'diary_id' => $reviewer->diary_id,
                'user_id' => $reviewer->user_id,
                'role' => DiaryReviewerKind::External->value,
                'grade' => $reviewer->grade,
            ];

            $after = [];

            if ($published) {
                $before['reason'] = $reason;
                $after = [
                    'reason' => $reason,
                    'published' => true,
                    'source' => 'composition_correction',
                ];
            }

            $this->audit->log($actor, 'reviewer.removed', $reviewer, $before, $after);

            $reviewer->delete();

            if ($published && $diary !== null) {
                $this->recalculateAfterComposition($diary, $actor, $reason);
            }
        });
    }

    public function grade(DiaryReviewer $reviewer, ?int $grade, User $actor): DiaryReviewer
    {
        $this->gate->forUser($actor)->authorize('grade', $reviewer);

        $diary = $reviewer->diary;

        if ($diary === null) {
            throw ValidationException::withMessages([
                'diary' => __('messages.diaries.missing'),
            ]);
        }

        $published = $diary->final_grade !== null;

        if ($published && $reviewer->grade !== null) {
            throw ValidationException::withMessages([
                'diary' => __('messages.grades.published_locked'),
            ]);
        }

        $before = ['grade' => $reviewer->grade];

        DB::transaction(function () use (
            $reviewer,
            $grade,
            $actor,
            $before,
            $published,
            $diary,
        ): void {
            $reviewer->update(['grade' => $grade]);

            $this->audit->log($actor, 'grade.updated', $reviewer, $before, [
                'grade' => $grade,
            ]);

            if ($published && $grade !== null) {
                $this->recalculateAfterComposition($diary, $actor, 'reviewer_composition');
            }
        });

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

    private function guardCompositionChange(
        ?Diary $diary,
        User $actor,
        ?string $reason,
        bool $confirm,
    ): bool {
        if ($diary === null) {
            throw ValidationException::withMessages([
                'diary' => __('messages.diaries.missing'),
            ]);
        }

        $gate = $this->gate->forUser($actor);
        $published = $diary->final_grade !== null;

        if (! $published) {
            if (! $gate->allows('manageReviewers', $diary)) {
                throw new AuthorizationException(__('messages.grades.published_locked'));
            }

            return false;
        }

        if (! $gate->allows('correctReviewersAfterPublication', $diary)) {
            throw new AuthorizationException(__('messages.grades.published_locked'));
        }

        $trimmed = trim((string) $reason);

        if (mb_strlen($trimmed) < 5 || mb_strlen($trimmed) > 500) {
            throw ValidationException::withMessages([
                'reason' => __('messages.grades.composition_reason_required'),
            ]);
        }

        if (! $confirm) {
            throw ValidationException::withMessages([
                'confirm' => __('messages.grades.composition_confirm_required'),
            ]);
        }

        return true;
    }

    private function recalculateAfterComposition(
        Diary $diary,
        User $actor,
        ?string $reason,
    ): void {
        $diary->refresh()->load('reviewers');

        if ($diary->reviewers->isEmpty() || FinalGradeService::isPending($diary)) {
            return;
        }

        $this->grades->recalculate(
            $diary,
            $actor,
            $reason ?? 'reviewer_composition',
            'reviewer_composition',
        );
    }
}
