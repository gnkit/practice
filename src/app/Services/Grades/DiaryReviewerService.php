<?php

declare(strict_types=1);

namespace App\Services\Grades;

use App\Enums\DiaryReviewerKind;
use App\Enums\UserStatus;
use App\Models\Diary;
use App\Models\DiaryReviewer;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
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
        /** @var DiaryReviewer $reviewer */
        $reviewer = DB::transaction(function () use ($diary, $user, $actor, $reason, $confirm): DiaryReviewer {
            /** @var Diary $locked */
            $locked = Diary::query()->whereKey($diary->getKey())->lockForUpdate()->firstOrFail();
            $published = $this->guardCompositionChange($locked, $actor, $reason, $confirm);

            if ($user->status !== UserStatus::Active || ! $user->hasRole('external_reviewer')) {
                throw ValidationException::withMessages([
                    'user_id' => __('messages.validation.reviewer.not_allowed'),
                ]);
            }

            $exists = $locked->reviewers()->where('user_id', $user->id)->exists();

            if ($exists) {
                throw ValidationException::withMessages([
                    'user_id' => __('messages.grades.reviewer_duplicate'),
                ]);
            }

            /** @var DiaryReviewer $reviewer */
            $reviewer = $locked->reviewers()->create([
                'user_id' => $user->id,
            ]);

            $after = [
                'diary_id' => $locked->id,
                'user_id' => $user->id,
                'role' => DiaryReviewerKind::External->value,
            ];

            if ($published) {
                $after['reason'] = $reason;
                $after['published'] = true;
                $after['source'] = 'composition_correction';
            }

            $this->audit->log($actor, 'reviewer.added', $reviewer, [], $after);

            return $reviewer;
        });

        return $reviewer->load(['user', 'diary']);
    }

    public function remove(
        DiaryReviewer $reviewer,
        User $actor,
        ?string $reason = null,
        bool $confirm = false,
    ): void {
        DB::transaction(function () use ($reviewer, $actor, $reason, $confirm): void {
            /** @var Diary $diary */
            $diary = Diary::query()
                ->whereKey($reviewer->diary_id)
                ->lockForUpdate()
                ->firstOrFail();

            /** @var DiaryReviewer $locked */
            $locked = DiaryReviewer::query()
                ->whereKey($reviewer->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $locked->setRelation('diary', $diary);

            $published = $this->guardCompositionChange($diary, $actor, $reason, $confirm);

            if (DiaryReviewerKind::for($locked, $diary) === DiaryReviewerKind::Tutor) {
                throw ValidationException::withMessages([
                    'reviewer' => __('messages.grades.tutor_removal_forbidden'),
                ]);
            }

            if ($diary->reviewers()->count() <= 1) {
                throw ValidationException::withMessages([
                    'reviewer' => __('messages.grades.last_reviewer'),
                ]);
            }

            $this->removeConfirmations($locked, $actor);

            $before = [
                'diary_id' => $locked->diary_id,
                'user_id' => $locked->user_id,
                'role' => DiaryReviewerKind::External->value,
                'grade' => $locked->grade,
            ];

            $after = [];

            if ($published) {
                $after = [
                    'reason' => $reason,
                    'published' => true,
                    'source' => 'composition_correction',
                ];
            }

            $this->audit->log($actor, 'reviewer.removed', $locked, $before, $after);

            $locked->delete();

            if ($published) {
                $this->recalculateAfterComposition($diary, $actor, $reason);
            }
        });
    }

    public function grade(DiaryReviewer $reviewer, ?int $grade, User $actor): DiaryReviewer
    {
        /** @var DiaryReviewer $updated */
        $updated = DB::transaction(function () use ($reviewer, $grade, $actor): DiaryReviewer {
            /** @var Diary $diary */
            $diary = Diary::query()
                ->whereKey($reviewer->diary_id)
                ->lockForUpdate()
                ->firstOrFail();

            $weeks = $diary->weeks()->orderBy('id')->lockForUpdate()->get();
            $reviewers = $diary->reviewers()->orderBy('id')->lockForUpdate()->get();
            $diary->setRelation('weeks', $weeks);
            $diary->setRelation('reviewers', $reviewers);

            /** @var DiaryReviewer|null $locked */
            $locked = $reviewers->firstWhere('id', (int) $reviewer->getKey());

            if ($locked === null) {
                throw (new ModelNotFoundException)->setModel(
                    DiaryReviewer::class,
                    [$reviewer->getKey()],
                );
            }

            $locked->setRelation('diary', $diary);

            // Re-authorise on the locked rows: ownership, the publication
            // rule and the all-weeks-checked gate may have changed after the
            // request loaded the model.
            $this->gate->forUser($actor)->authorize('grade', $locked);

            $published = $diary->final_grade !== null;
            $before = ['grade' => $locked->grade];

            $locked->update(['grade' => $grade]);

            $this->audit->log($actor, 'grade.updated', $locked, $before, [
                'grade' => $grade,
            ]);

            if ($published && $grade !== null) {
                $this->recalculateAfterComposition($diary, $actor, 'reviewer_composition');
            }

            return $locked;
        });

        return $updated->refresh()->load(['user', 'diary']);
    }

    public function regrade(
        DiaryReviewer $reviewer,
        int $grade,
        string $reason,
        User $actor,
    ): DiaryReviewer {
        /** @var DiaryReviewer $updated */
        $updated = DB::transaction(function () use ($reviewer, $grade, $reason, $actor): DiaryReviewer {
            /** @var Diary $diary */
            $diary = Diary::query()
                ->whereKey($reviewer->diary_id)
                ->lockForUpdate()
                ->firstOrFail();

            $reviewers = $diary->reviewers()->orderBy('id')->lockForUpdate()->get();
            $diary->setRelation('reviewers', $reviewers);

            /** @var DiaryReviewer|null $locked */
            $locked = $reviewers->firstWhere('id', (int) $reviewer->getKey());

            if ($locked === null) {
                throw (new ModelNotFoundException)->setModel(
                    DiaryReviewer::class,
                    [$reviewer->getKey()],
                );
            }

            $locked->setRelation('diary', $diary);

            if ($diary->final_grade === null) {
                throw ValidationException::withMessages([
                    'grade' => __('messages.grades.not_published'),
                ]);
            }

            if ($reviewers->contains(
                static fn (DiaryReviewer $row): bool => $row->grade === null,
            )) {
                throw ValidationException::withMessages([
                    'grade' => __('messages.grades.grades_missing'),
                ]);
            }

            // Re-authorise on the locked rows, like grade(): the request may
            // have been authorised before the scope or publication changed.
            $this->gate->forUser($actor)->authorize('regrade', $locked);

            $before = ['grade' => $locked->grade];

            $locked->update(['grade' => $grade]);

            $this->audit->log($actor, 'grade.regraded', $locked, $before, [
                'grade' => $grade,
                'reason' => $reason,
            ]);

            $this->grades->recalculate($diary, $actor, $reason);

            return $locked;
        });

        return $updated->refresh()->load(['user', 'diary']);
    }

    private function removeConfirmations(DiaryReviewer $reviewer, User $actor): void
    {
        $diary = $reviewer->diary;

        if ($diary === null) {
            return;
        }

        $weeks = $diary->weeks()
            ->whereHas(
                'confirmations',
                fn (Builder $query) => $query->where('user_id', $reviewer->user_id),
            )
            ->get();

        foreach ($weeks as $week) {
            $confirmation = $week->confirmations()
                ->where('user_id', $reviewer->user_id)
                ->first();

            if ($confirmation === null) {
                continue;
            }

            $this->audit->log($actor, 'week.confirmation_removed', $week, [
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
                throw new AuthorizationException(__('messages.grades.composition_forbidden'));
            }

            return false;
        }

        if (! $gate->allows('correctReviewersAfterPublication', $diary)) {
            throw new AuthorizationException(__('messages.grades.composition_forbidden'));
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
