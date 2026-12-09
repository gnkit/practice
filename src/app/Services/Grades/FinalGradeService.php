<?php

declare(strict_types=1);

namespace App\Services\Grades;

use App\Enums\DiaryWeekStatus;
use App\Models\Diary;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Notifications\PracticeNotificationService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class FinalGradeService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly PracticeNotificationService $notifications,
        private readonly Gate $gate,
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
        $locked = DB::transaction(function () use ($diary, $actor): Diary {
            // Publication owns the outermost transaction and follows the
            // stable diary → weeks → reviewers lock order.
            /** @var Diary $current */
            $current = Diary::query()
                ->whereKey($diary->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $weeks = $current->weeks()->orderBy('id')->lockForUpdate()->get();
            $reviewers = $current->reviewers()->orderBy('id')->lockForUpdate()->get();
            $current->setRelation('weeks', $weeks);
            $current->setRelation('reviewers', $reviewers);

            // Blockers and the average are recomputed on the locked rows: a
            // concurrent return or date edit must produce a 422 instead of a
            // stale publication.
            $blockers = $this->blockers($current);

            if ($blockers !== []) {
                throw ValidationException::withMessages([
                    'publication' => $blockers,
                ]);
            }

            $average = $this->average($current);

            if ($average === null) {
                throw ValidationException::withMessages([
                    'publication' => __('messages.grades.average_failed'),
                ]);
            }

            // Re-authorise on the locked diary: scope or permission may have
            // changed while the request waited for the lock. Blockers run
            // first so a stale second publish still returns 422.
            $this->gate->forUser($actor)->authorize('publish', $current);

            $current->update(['final_grade' => $average]);

            $this->audit->log($actor, 'grade.published', $current, [], [
                'final_grade' => $average,
            ]);

            return $current;
        });

        $published = $locked->refresh()->load([
            'assignment.order',
            'assignment.student',
            'assignment.institution',
            'assignment.tutor',
            'weeks.schoolConfirmations.user',
            'reviewers.user',
        ]);

        // Notification is sent only after a successful commit.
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
