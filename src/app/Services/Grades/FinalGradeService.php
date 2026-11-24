<?php

declare(strict_types=1);

namespace App\Services\Grades;

use App\Enums\DiaryWeekStatus;
use App\Models\Diary;
use App\Models\User;
use App\Services\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

final class FinalGradeService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @return list<string>
     */
    public function blockers(Diary $diary): array
    {
        return self::blockersFor($diary);
    }

    /**
     * @return list<string>
     */
    public static function blockersFor(Diary $diary): array
    {
        $diary->loadMissing(['weeks', 'reviewers']);

        $blockers = [];

        if ($diary->final_grade !== null) {
            $blockers[] = 'Итог уже опубликован.';
        }

        if (CarbonImmutable::today()->lte($diary->ends_on)) {
            $blockers[] = 'Практика ещё не закончилась.';
        }

        if ($diary->weeks->isEmpty()
            || $diary->weeks->contains(
                fn ($week): bool => $week->status !== DiaryWeekStatus::Checked,
            )) {
            $blockers[] = 'Не все недели проверены.';
        }

        if ($diary->reviewers->isEmpty()) {
            $blockers[] = 'Нет оценивающих.';
        }

        if ($diary->reviewers->contains(fn ($reviewer): bool => $reviewer->grade === null)) {
            $blockers[] = 'Не все оценивающие выставили оценки.';
        }

        return $blockers;
    }

    public function average(Diary $diary): ?float
    {
        return self::averageFor($diary);
    }

    public static function averageFor(Diary $diary): ?float
    {
        $diary->loadMissing('reviewers');

        if ($diary->reviewers->isEmpty()) {
            return null;
        }

        if ($diary->reviewers->contains(fn ($reviewer): bool => $reviewer->grade === null)) {
            return null;
        }

        return round((float) $diary->reviewers->avg('grade'), 2);
    }

    public function publish(Diary $diary, User $actor): Diary
    {
        $blockers = $this->blockers($diary);

        if ($blockers !== []) {
            throw ValidationException::withMessages([
                'publication' => $blockers,
            ]);
        }

        $average = $this->average($diary);

        if ($average === null) {
            throw ValidationException::withMessages([
                'publication' => 'Не удалось вычислить итог.',
            ]);
        }

        $diary->update(['final_grade' => $average]);

        $this->audit->log($actor, 'grade.published', $diary, [], [
            'final_grade' => $average,
        ]);

        return $diary->refresh()->load(['assignment.order', 'assignment.student', 'weeks', 'reviewers.user']);
    }

    public function recalculate(Diary $diary, User $actor, string $reason): void
    {
        $average = $this->average($diary);

        if ($average === null) {
            throw ValidationException::withMessages([
                'grade' => 'Не все оценивающие выставили оценки.',
            ]);
        }

        $before = ['final_grade' => $diary->final_grade];

        $diary->update(['final_grade' => $average]);

        $this->audit->log($actor, 'grade.recalculated', $diary, $before, [
            'final_grade' => $average,
            'reason' => $reason,
        ]);
    }
}
