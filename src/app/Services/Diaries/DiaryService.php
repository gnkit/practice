<?php

declare(strict_types=1);

namespace App\Services\Diaries;

use App\Enums\DiaryWeekStatus;
use App\Exceptions\DiaryPeriodException;
use App\Models\Assignment;
use App\Models\Diary;
use App\Models\DiaryWeek;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\DataScope;
use App\Support\DiaryActivity;
use App\Support\DiaryWeekSnapshot;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DiaryService
{
    /** @var list<string> */
    private const RELATIONS = [
        'assignment.order',
        'assignment.student',
        'assignment.institution',
        'assignment.tutor',
        'weeks.schoolConfirmations.user',
        'reviewers.user',
    ];

    public function __construct(
        private readonly WeekGenerator $generator,
        private readonly AuditLogger $audit,
        private readonly Gate $gate,
    ) {}

    public function createForAssignment(
        Assignment $assignment,
        string $startsOn,
        string $endsOn,
        User $actor,
        bool $audit = true,
    ): Diary {
        $this->assertPeriod($startsOn, $endsOn);

        return DB::transaction(function () use ($assignment, $startsOn, $endsOn, $actor, $audit): Diary {
            if ($assignment->diary()->exists()) {
                throw ValidationException::withMessages([
                    'assignment_id' => __('messages.diaries.duplicate'),
                ]);
            }

            /** @var Diary $diary */
            $diary = Diary::query()->create([
                'assignment_id' => $assignment->id,
                'starts_on' => $startsOn,
                'ends_on' => $endsOn,
            ]);

            $this->createWeeks($diary, $startsOn, $endsOn);

            $diary->reviewers()->firstOrCreate([
                'user_id' => $assignment->tutor_id,
            ]);

            if ($audit) {
                $this->audit->log($actor, 'diary.created', $diary, [], [
                    'assignment_id' => $assignment->id,
                    'starts_on' => $startsOn,
                    'ends_on' => $endsOn,
                ]);
            }

            return $diary->load(self::RELATIONS);
        });
    }

    /**
     * Normal period edit: with no activity the draft schedule is rebuilt from
     * the new period; once activity exists only boundary append/remove of
     * trailing empty draft weeks is allowed and existing week dates never move.
     */
    public function updateDates(
        Diary $diary,
        string $startsOn,
        string $endsOn,
        User $actor,
    ): Diary {
        $this->assertPeriod($startsOn, $endsOn);

        return DB::transaction(function () use ($diary, $startsOn, $endsOn, $actor): Diary {
            /** @var Diary $locked */
            $locked = Diary::query()->whereKey($diary->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->final_grade !== null) {
                throw ValidationException::withMessages([
                    'diary' => __('messages.diaries.published_dates_locked'),
                ]);
            }

            $this->gate->forUser($actor)->authorize('update', $locked);

            $before = [
                'starts_on' => $locked->starts_on->toDateString(),
                'ends_on' => $locked->ends_on->toDateString(),
            ];

            if ($before['starts_on'] === $startsOn && $before['ends_on'] === $endsOn) {
                return $locked->load(self::RELATIONS);
            }

            // Lock the week set before deciding whether data exists: a
            // concurrent submit/upload/check would otherwise be invisible to
            // this transaction and its week could be moved or deleted.
            /** @var Collection<int, DiaryWeek> $weeks */
            $weeks = $locked->weeks()->with('schoolConfirmations')->orderBy('number')->lockForUpdate()->get();
            $locked->setRelation('weeks', $weeks);

            $hasActivity = DiaryActivity::hasActivity($locked);
            $canBoundary = DataScope::isGlobalAdmin($actor)
                || ($actor->can('diaries.manage')
                    && $actor->can('diaries.manage_past_submission'));

            if ($hasActivity && ! $canBoundary) {
                throw new DiaryPeriodException(
                    'period_locked',
                    __('messages.diaries.period_locked'),
                );
            }

            if ($hasActivity) {
                $this->applyBoundaryUpdate($locked, $startsOn, $endsOn, $weeks, $actor);
            } else {
                $this->rebuildDraftSchedule($locked, $startsOn, $endsOn, $weeks, $actor);
            }

            $locked->update([
                'starts_on' => $startsOn,
                'ends_on' => $endsOn,
            ]);

            $this->audit->log($actor, 'diary.dates_updated', $locked, $before, [
                'starts_on' => $startsOn,
                'ends_on' => $endsOn,
            ]);

            return $locked->refresh()->load(self::RELATIONS);
        });
    }

    private function createWeeks(Diary $diary, string $startsOn, string $endsOn): void
    {
        $count = $this->generator->count($startsOn, $endsOn);

        /** @var list<array<string, mixed>> $rows */
        $rows = [];

        for ($number = 1; $number <= $count; $number++) {
            [$weekStart, $weekEnd] = $this->generator->bounds($startsOn, $endsOn, $number);

            $rows[] = [
                'diary_id' => $diary->id,
                'number' => $number,
                'starts_on' => $weekStart->toDateString(),
                'ends_on' => $weekEnd->toDateString(),
                'status' => DiaryWeekStatus::Draft->value,
            ];
        }

        if ($rows !== []) {
            $diary->weeks()->insert($rows);
        }
    }

    /**
     * Fully draft diary: dates follow the new period, numbers and comments stay.
     * Only trailing draft weeks without data may disappear; renumbering is
     * never done.
     *
     * @param  Collection<int, DiaryWeek>  $weeks
     */
    private function rebuildDraftSchedule(
        Diary $diary,
        string $startsOn,
        string $endsOn,
        Collection $weeks,
        User $actor,
    ): void {
        $count = $this->generator->count($startsOn, $endsOn);

        /** @var Collection<int, DiaryWeek> $existing */
        $existing = $weeks->keyBy('number');

        /** @var list<array<string, mixed>> $newRows */
        $newRows = [];

        /** @var Collection<int, DiaryWeek> $trailing */
        $trailing = $existing->filter(
            static fn (DiaryWeek $week): bool => $week->number > $count,
        );

        foreach ($trailing as $week) {
            if (DiaryActivity::hasWeekData($week)) {
                throw ValidationException::withMessages([
                    'ends_on' => __('messages.diaries.shorten_blocked'),
                ]);
            }
        }

        foreach ($trailing as $week) {
            $this->auditWeekDeleted($week, $actor);
            $week->delete();
        }

        for ($number = 1; $number <= $count; $number++) {
            [$weekStart, $weekEnd] = $this->generator->bounds($startsOn, $endsOn, $number);
            $week = $existing->get($number);

            if ($week !== null) {
                $week->update([
                    'starts_on' => $weekStart->toDateString(),
                    'ends_on' => $weekEnd->toDateString(),
                ]);

                continue;
            }

            $newRows[] = [
                'diary_id' => $diary->id,
                'number' => $number,
                'starts_on' => $weekStart->toDateString(),
                'ends_on' => $weekEnd->toDateString(),
                'status' => DiaryWeekStatus::Draft->value,
            ];
        }

        if ($newRows !== []) {
            $diary->weeks()->insert($newRows);
        }
    }

    /**
     * Active diary, admin or scoped manage-past staff: keep every existing
     * week's dates. The start is immutable; the end may only grow by appending
     * or shrink by deleting trailing draft weeks that contain no data.
     *
     * @param  Collection<int, DiaryWeek>  $weeks
     */
    private function applyBoundaryUpdate(
        Diary $diary,
        string $startsOn,
        string $endsOn,
        Collection $weeks,
        User $actor,
    ): void {
        if ($weeks->isEmpty()) {
            $this->rebuildDraftSchedule($diary, $startsOn, $endsOn, $weeks, $actor);

            return;
        }

        $first = $weeks->first();

        if ($first->starts_on->toDateString() !== $startsOn) {
            throw new DiaryPeriodException(
                'period_start_locked',
                __('messages.diaries.period_start_locked'),
            );
        }

        $last = $weeks->last();
        $currentEnd = $last->ends_on->toDateString();

        if ($endsOn === $currentEnd) {
            return;
        }

        if ($endsOn > $currentEnd) {
            $this->appendWeeks($diary, $last, $endsOn);

            return;
        }

        $target = $weeks
            ->filter(static fn (DiaryWeek $week): bool => $week->ends_on->toDateString() <= $endsOn)
            ->last();

        if ($target === null || $target->ends_on->toDateString() !== $endsOn) {
            // Cutting through an existing week would move its persisted dates.
            throw new DiaryPeriodException(
                'period_boundary_required',
                __('messages.diaries.period_boundary_required'),
            );
        }

        /** @var Collection<int, DiaryWeek> $removed */
        $removed = $weeks->filter(
            static fn (DiaryWeek $week): bool => $week->number > $target->number,
        );

        foreach ($removed as $week) {
            if (DiaryActivity::hasWeekData($week)) {
                throw new DiaryPeriodException(
                    'period_week_has_data',
                    __('messages.diaries.period_week_has_data'),
                );
            }
        }

        foreach ($removed as $week) {
            $this->auditWeekDeleted($week, $actor);
            $week->delete();
        }
    }

    private function auditWeekDeleted(DiaryWeek $week, User $actor): void
    {
        $this->audit->log($actor, 'week.deleted', $week, DiaryWeekSnapshot::for($week), [
            'source' => 'boundary_edit',
        ]);
    }

    private function appendWeeks(Diary $diary, DiaryWeek $last, string $endsOn): void
    {
        $appendFrom = $this->generator->nextMondayStart($last->ends_on->toDateString())->toDateString();
        $count = $this->generator->count($appendFrom, $endsOn);

        for ($offset = 1; $offset <= $count; $offset++) {
            [$weekStart, $weekEnd] = $this->generator->bounds($appendFrom, $endsOn, $offset);

            $diary->weeks()->create([
                'number' => $last->number + $offset,
                'starts_on' => $weekStart->toDateString(),
                'ends_on' => $weekEnd->toDateString(),
                'status' => DiaryWeekStatus::Draft->value,
            ]);
        }
    }

    private function assertPeriod(string $startsOn, string $endsOn): void
    {
        if (CarbonImmutable::parse($endsOn)->lt(CarbonImmutable::parse($startsOn))) {
            throw ValidationException::withMessages([
                'ends_on' => __('messages.validation.order.period_reversed'),
            ]);
        }
    }
}
