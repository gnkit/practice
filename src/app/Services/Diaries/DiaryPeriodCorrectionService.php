<?php

declare(strict_types=1);

namespace App\Services\Diaries;

use App\Enums\DiaryWeekStatus;
use App\Exceptions\DiaryPeriodException;
use App\Models\Diary;
use App\Models\DiaryWeek;
use App\Models\DiaryWeekSchoolConfirmation;
use App\Models\User;
use App\Services\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Staff-scoped correction of wrongly entered week dates.
 *
 * The correction moves dates, may explicitly delete a trailing suffix and
 * append new draft weeks. Statuses, files and school confirmations of
 * remaining weeks are preserved.
 */
final class DiaryPeriodCorrectionService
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
        private readonly AuditLogger $audit,
        private readonly WeekGenerator $generator,
    ) {}

    /**
     * Read-only preview of the week set produced by a new period.
     *
     * The date-only path keeps the current count. Optional trailing
     * delete_week_ids and add_weeks mirror the final 096 correction contract:
     * deleted weeks are removed from the previewed set, existing weeks are
     * regenerated from starts_on and appended weeks must match the generated
     * contiguous bounds.
     *
     * @param  list<int>  $deleteIds
     * @param  list<array{starts_on: string, ends_on: string}>  $addWeeks
     * @return list<array{id: int|null, number: int, starts_on: string, ends_on: string}>
     */
    public function preview(
        Diary $diary,
        string $startsOn,
        ?string $endsOn,
        array $deleteIds = [],
        array $addWeeks = [],
    ): array {
        if ($diary->final_grade !== null) {
            throw new DiaryPeriodException(
                'published_period_locked',
                __('messages.diaries.published_period_locked'),
            );
        }

        /** @var Collection<int, DiaryWeek> $weeks */
        $weeks = $diary->weeks()->orderBy('number')->get()->keyBy('id');

        if ($weeks->isEmpty()) {
            throw ValidationException::withMessages([
                'weeks' => __('messages.diaries.correction_weeks_mismatch'),
            ]);
        }

        $deleted = $this->trailingWeeksForDeletion(
            $weeks,
            array_values(array_map('intval', $deleteIds)),
        );
        /** @var Collection<int, DiaryWeek> $remaining */
        $remaining = $weeks
            ->filter(static fn (DiaryWeek $week): bool => ! $deleted->has($week->id))
            ->sortBy('number')
            ->values();

        if ($remaining->isEmpty()) {
            throw ValidationException::withMessages([
                'delete_week_ids' => __('messages.diaries.last_week_required'),
            ]);
        }

        $added = array_values($addWeeks);
        $total = $remaining->count() + count($added);
        $start = CarbonImmutable::parse($startsOn)->startOfDay();
        $end = $endsOn === null
            ? $start->addDays(7 * $total - 1)
            : CarbonImmutable::parse($endsOn)->startOfDay();

        if ($this->generator->count($start->toDateString(), $end->toDateString()) !== $total) {
            throw new DiaryPeriodException(
                'week_count_mismatch',
                __('messages.diaries.correction_week_count_mismatch'),
            );
        }

        $result = [];
        $nextNumber = (int) $remaining->max('number');

        foreach ($remaining as $index => $week) {
            [$weekStart, $weekEnd] = $this->generator->bounds(
                $start->toDateString(),
                $end->toDateString(),
                $index + 1,
            );

            $result[] = [
                'id' => $week->id,
                'number' => $week->number,
                'starts_on' => $weekStart->toDateString(),
                'ends_on' => $weekEnd->toDateString(),
            ];
        }

        foreach ($added as $index => $row) {
            [$weekStart, $weekEnd] = $this->generator->bounds(
                $start->toDateString(),
                $end->toDateString(),
                $remaining->count() + $index + 1,
            );

            if (
                $row['starts_on'] !== $weekStart->toDateString()
                || $row['ends_on'] !== $weekEnd->toDateString()
            ) {
                throw ValidationException::withMessages([
                    'add_weeks' => __('messages.diaries.correction_dates_invalid'),
                ]);
            }

            $result[] = [
                'id' => null,
                'number' => $nextNumber + $index + 1,
                'starts_on' => $weekStart->toDateString(),
                'ends_on' => $weekEnd->toDateString(),
            ];
        }

        return $result;
    }

    /**
     * @param  array{
     *     weeks: list<array{id: int|string, starts_on: string, ends_on: string}>,
     *     delete_week_ids?: list<int|string>,
     *     add_weeks?: list<array{starts_on: string, ends_on: string}>
     * }  $data
     */
    public function correct(Diary $diary, array $data, User $actor): Diary
    {
        /** @var list<string> $reportPaths */
        $reportPaths = [];

        // The service owns the outermost transaction: callers must not wrap
        // it, otherwise a later rollback could restore the week while the
        // report file has already been removed below.
        $corrected = DB::transaction(function () use ($diary, $data, $actor, &$reportPaths): Diary {
            /** @var Diary $locked */
            $locked = Diary::query()->whereKey($diary->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->final_grade !== null) {
                throw new DiaryPeriodException(
                    'published_period_locked',
                    __('messages.diaries.published_period_locked'),
                );
            }

            /** @var Collection<int, DiaryWeek> $weeks */
            $weeks = $locked->weeks()
                ->with('schoolConfirmations')
                ->orderBy('number')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $deletedWeeks = $this->trailingWeeksForDeletion(
                $weeks,
                array_values(array_map('intval', $data['delete_week_ids'] ?? [])),
            );
            $remaining = $weeks->filter(
                static fn (DiaryWeek $week): bool => ! $deletedWeeks->has($week->id),
            );

            if ($remaining->isEmpty()) {
                throw ValidationException::withMessages([
                    'delete_week_ids' => __('messages.diaries.last_week_required'),
                ]);
            }

            $rows = $this->sortedRows($remaining, $data['weeks']);

            $this->assertContiguous($rows);
            $addRows = $this->addedRows($rows, $data['add_weeks'] ?? []);

            $beforeDiary = [
                'starts_on' => $locked->starts_on->toDateString(),
                'ends_on' => $locked->ends_on->toDateString(),
            ];

            $before = $weeks
                ->map(static fn (DiaryWeek $week): array => [
                    'id' => $week->id,
                    'number' => $week->number,
                    'starts_on' => $week->starts_on->toDateString(),
                    'ends_on' => $week->ends_on->toDateString(),
                ])
                ->values()
                ->all();

            $after = array_map(
                static fn (array $row): array => [
                    'id' => (int) $row['id'],
                    'number' => $remaining->get((int) $row['id'])?->number,
                    'starts_on' => $row['starts_on'],
                    'ends_on' => $row['ends_on'],
                ],
                $rows,
            );

            $deleted = $deletedWeeks
                ->map(fn (DiaryWeek $week): array => $this->weekSnapshot($week))
                ->values()
                ->all();

            $changed = $before !== $after
                || $deletedWeeks->isNotEmpty()
                || $addRows !== [];

            if ($changed) {
                foreach ($deletedWeeks as $week) {
                    $this->audit->log($actor, 'week.deleted', $week, $this->weekSnapshot($week), [
                        'source' => 'period_correction',
                    ]);

                    if ($week->report_path !== null) {
                        $reportPaths[] = $week->report_path;
                    }

                    // The private file is removed only after this transaction
                    // commits, so a rollback never loses a report that the row
                    // still points to. School confirmations are removed by
                    // the FK cascade.
                    $week->deleteWithoutReportFile();
                }

                foreach ($rows as $row) {
                    /** @var DiaryWeek $week */
                    $week = $remaining->get((int) $row['id']);
                    $week->update([
                        'starts_on' => $row['starts_on'],
                        'ends_on' => $row['ends_on'],
                    ]);
                }

                $first = $rows[0];
                $last = $addRows === [] ? $rows[count($rows) - 1] : $addRows[count($addRows) - 1];
                $nextNumber = (int) $remaining->max('number');
                $created = [];

                foreach ($addRows as $index => $row) {
                    /** @var DiaryWeek $week */
                    $week = $locked->weeks()->create([
                        'number' => $nextNumber + $index + 1,
                        'starts_on' => $row['starts_on'],
                        'ends_on' => $row['ends_on'],
                        'status' => DiaryWeekStatus::Draft->value,
                    ]);

                    $this->audit->log($actor, 'week.created', $week, [], [
                        'number' => $week->number,
                        'starts_on' => $row['starts_on'],
                        'ends_on' => $row['ends_on'],
                        'source' => 'period_correction',
                    ]);

                    $created[] = [
                        'id' => $week->id,
                        'number' => $week->number,
                        'starts_on' => $row['starts_on'],
                        'ends_on' => $row['ends_on'],
                    ];
                }

                $locked->update([
                    'starts_on' => $first['starts_on'],
                    'ends_on' => $last['ends_on'],
                ]);

                $this->audit->log($actor, 'diary.period_corrected', $locked, [
                    'starts_on' => $beforeDiary['starts_on'],
                    'ends_on' => $beforeDiary['ends_on'],
                    'weeks' => $before,
                ], [
                    'starts_on' => $first['starts_on'],
                    'ends_on' => $last['ends_on'],
                    'weeks' => [...$after, ...$created],
                    'added_week_ids' => array_map(
                        static fn (array $week): int => (int) $week['id'],
                        $created,
                    ),
                    'deleted_week_ids' => $deletedWeeks->keys()->map(static fn (mixed $id): int => (int) $id)->values()->all(),
                    'deleted_weeks' => $deleted,
                ]);
            }

            return $locked->refresh()->load(self::RELATIONS);
        });

        foreach ($reportPaths as $path) {
            Storage::disk('local')->delete($path);
        }

        return $corrected;
    }

    /**
     * @param  Collection<int, DiaryWeek>  $weeks
     * @param  list<int>  $ids
     * @return Collection<int, DiaryWeek>
     */
    private function trailingWeeksForDeletion(Collection $weeks, array $ids): Collection
    {
        if ($ids === []) {
            return $weeks->filter(static fn (): bool => false);
        }

        $deleted = $weeks->filter(
            static fn (DiaryWeek $week): bool => in_array((int) $week->id, $ids, true),
        );

        if ($deleted->count() === $weeks->count()) {
            throw ValidationException::withMessages([
                'delete_week_ids' => __('messages.diaries.last_week_required'),
            ]);
        }

        $numbers = $weeks->pluck('number')->sort()->values();
        $deletedNumbers = $deleted->pluck('number')->sort()->values();
        $suffix = $numbers
            ->slice($numbers->count() - $deletedNumbers->count())
            ->values();

        if ($deleted->count() !== count($ids) || $deletedNumbers->all() !== $suffix->all()) {
            throw ValidationException::withMessages([
                'delete_week_ids' => __('messages.diaries.only_trailing_weeks_deletable'),
            ]);
        }

        return $deleted->sortBy('number');
    }

    /**
     * @param  list<array{id: int|string, starts_on: string, ends_on: string}>  $rows
     * @param  list<array{starts_on: string, ends_on: string}>  $addRows
     * @return list<array{starts_on: string, ends_on: string}>
     */
    private function addedRows(array $rows, array $addRows): array
    {
        if ($addRows === []) {
            return [];
        }

        $previousEnd = CarbonImmutable::parse($rows[count($rows) - 1]['ends_on'])->startOfDay();
        $result = [];

        foreach (array_values($addRows) as $row) {
            $start = CarbonImmutable::parse($row['starts_on'])->startOfDay();
            $end = CarbonImmutable::parse($row['ends_on'])->startOfDay();

            if ($end->lt($start) || ! $start->equalTo($previousEnd->addDay())) {
                throw ValidationException::withMessages([
                    'add_weeks' => __('messages.diaries.correction_dates_invalid'),
                ]);
            }

            $result[] = $row;
            $previousEnd = $end;
        }

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    private function weekSnapshot(DiaryWeek $week): array
    {
        return [
            'number' => $week->number,
            'starts_on' => $week->starts_on->toDateString(),
            'ends_on' => $week->ends_on->toDateString(),
            'status' => $week->status->value,
            'report_path' => $week->report_path,
            'student_comment' => $week->student_comment,
            'reviewer_comment' => $week->reviewer_comment,
            'submission_open_until' => $week->submission_open_until?->toDateString(),
            'submitted_at' => $week->submitted_at?->toIso8601String(),
            'checked_at' => $week->checked_at?->toIso8601String(),
            'school_confirmations' => $week->schoolConfirmations
                ->map(static fn (DiaryWeekSchoolConfirmation $confirmation): array => [
                    'user_id' => $confirmation->user_id,
                    'comment' => $confirmation->comment,
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * @param  Collection<int, DiaryWeek>  $weeks
     * @param  list<array{id: int|string, starts_on: string, ends_on: string}>  $rows
     * @return list<array{id: int|string, starts_on: string, ends_on: string}>
     */
    private function sortedRows(Collection $weeks, array $rows): array
    {
        $provided = array_map(static fn (array $row): int => (int) $row['id'], $rows);
        $existing = $weeks->keys()->map(static fn (mixed $id): int => (int) $id)->all();

        sort($provided);
        sort($existing);

        if ($provided !== $existing) {
            throw ValidationException::withMessages([
                'weeks' => __('messages.diaries.correction_weeks_mismatch'),
            ]);
        }

        usort($rows, static function (array $left, array $right) use ($weeks): int {
            /** @var DiaryWeek $leftWeek */
            $leftWeek = $weeks->get((int) $left['id']);
            /** @var DiaryWeek $rightWeek */
            $rightWeek = $weeks->get((int) $right['id']);

            return $leftWeek->number <=> $rightWeek->number;
        });

        return $rows;
    }

    /**
     * @param  list<array{id: int|string, starts_on: string, ends_on: string}>  $rows
     */
    private function assertContiguous(array $rows): void
    {
        $previousEnd = null;

        foreach ($rows as $row) {
            $start = CarbonImmutable::parse($row['starts_on'])->startOfDay();
            $end = CarbonImmutable::parse($row['ends_on'])->startOfDay();

            if ($end->lt($start)) {
                throw ValidationException::withMessages([
                    'weeks' => __('messages.diaries.correction_dates_invalid'),
                ]);
            }

            if ($previousEnd !== null && ! $start->equalTo($previousEnd->addDay())) {
                throw ValidationException::withMessages([
                    'weeks' => __('messages.diaries.correction_dates_invalid'),
                ]);
            }

            $previousEnd = $end;
        }
    }
}
