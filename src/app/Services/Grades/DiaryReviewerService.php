<?php

declare(strict_types=1);

namespace App\Services\Grades;

use App\Models\Diary;
use App\Models\DiaryReviewer;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\DiaryReviewerRoles;
use Illuminate\Validation\ValidationException;

final class DiaryReviewerService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly FinalGradeService $grades,
    ) {}

    public function add(Diary $diary, User $user, User $actor): DiaryReviewer
    {
        $this->guardNotPublished($diary);

        $exists = $diary->reviewers()->where('user_id', $user->id)->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'user_id' => 'Пользователь уже добавлен в оценивающие.',
            ]);
        }

        /** @var DiaryReviewer $reviewer */
        $reviewer = $diary->reviewers()->create([
            'user_id' => $user->id,
        ]);

        $this->audit->log($actor, 'reviewer.added', $reviewer, [], [
            'diary_id' => $diary->id,
            'user_id' => $user->id,
            'role' => DiaryReviewerRoles::forUser($user),
        ]);

        return $reviewer->load(['user', 'diary']);
    }

    public function remove(DiaryReviewer $reviewer, User $actor): void
    {
        $this->guardNotPublished($reviewer->diary);

        $this->audit->log($actor, 'reviewer.removed', $reviewer, [
            'diary_id' => $reviewer->diary_id,
            'user_id' => $reviewer->user_id,
            'role' => $reviewer->user !== null
                ? DiaryReviewerRoles::forUser($reviewer->user)
                : null,
            'grade' => $reviewer->grade,
        ]);

        $reviewer->delete();
    }

    public function grade(DiaryReviewer $reviewer, ?int $grade, User $actor): DiaryReviewer
    {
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
                'grade' => 'Итог ещё не опубликован.',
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

    private function guardNotPublished(?Diary $diary): void
    {
        if ($diary !== null && $diary->final_grade !== null) {
            throw ValidationException::withMessages([
                'diary' => 'Итог опубликован: состав и оценки заблокированы.',
            ]);
        }
    }
}
