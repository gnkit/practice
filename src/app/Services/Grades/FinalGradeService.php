<?php

declare(strict_types=1);

namespace App\Services\Grades;

use App\Enums\DiaryWeekStatus;
use App\Models\Diary;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Notifications\PracticeNotificationService;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

final class FinalGradeService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly PracticeNotificationService $notifications,
    ) {}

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
            $blockers[] = __('messages.grades.blocker.published');
        }

        if (CarbonImmutable::today()->lte($diary->ends_on)) {
            $blockers[] = __('messages.grades.blocker.practice_not_ended');
        }

        if ($diary->weeks->isEmpty()
            || $diary->weeks->contains(
                fn ($week): bool => $week->status !== DiaryWeekStatus::Checked,
            )) {
            $blockers[] = __('messages.grades.blocker.weeks_unchecked');
        }

        if ($diary->reviewers->isEmpty()) {
            $blockers[] = __('messages.grades.blocker.no_reviewers');
        }

        if ($diary->reviewers->contains(fn ($reviewer): bool => $reviewer->grade === null)) {
            $blockers[] = __('messages.grades.grades_missing');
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

    /**
     * A published final stays in place while a composition correction added a
     * reviewer without a grade; the derived flag tells the UI/API to warn
     * instead of pretending the old average still matches the composition.
     */
    public static function isPending(Diary $diary): bool
    {
        $diary->loadMissing('reviewers');

        return $diary->final_grade !== null
            && $diary->reviewers->contains(
                fn ($reviewer): bool => $reviewer->grade === null,
            );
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
                'publication' => __('messages.grades.average_failed'),
            ]);
        }

        $diary->update(['final_grade' => $average]);

        $this->audit->log($actor, 'grade.published', $diary, [], [
            'final_grade' => $average,
        ]);

        $published = $diary->refresh()->load([
            'assignment.order',
            'assignment.student',
            'assignment.institution',
            'assignment.tutor',
            'weeks.schoolConfirmations.user',
            'reviewers.user',
        ]);

        $this->notifications->gradePublished($published);

        return $published;
    }

    public function recalculate(
        Diary $diary,
        User $actor,
        string $reason,
        ?string $source = null,
    ): void {
        $average = $this->average($diary);

        if ($average === null) {
            throw ValidationException::withMessages([
                'grade' => __('messages.grades.grades_missing'),
            ]);
        }

        $before = ['final_grade' => $diary->final_grade];

        $diary->update(['final_grade' => $average]);

        $after = [
            'final_grade' => $average,
            'reason' => $reason,
        ];

        if ($source !== null) {
            $after['source'] = $source;
        }

        $this->audit->log($actor, 'grade.recalculated', $diary, $before, $after);
    }
}
