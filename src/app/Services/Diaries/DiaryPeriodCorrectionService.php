<?php

declare(strict_types=1);

namespace App\Services\Diaries;

use App\Exceptions\DiaryPeriodException;
use App\Models\Diary;
use App\Models\DiaryWeek;
use App\Models\User;
use App\Services\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Staff-scoped correction of wrongly entered week dates.
 *
 * The week set is fixed: the correction moves dates only and never changes
 * statuses, files, comments or school confirmations.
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

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array{
     *     weeks: list<array{id: int|string, starts_on: string, ends_on: string}>,
     *     reason: string,
     *     confirm: bool
     * }  $data
     */
    public function correct(Diary $diary, array $data, User $actor): Diary
    {
        return DB::transaction(function () use ($diary, $data, $actor): Diary {
            /** @var Diary $locked */
            $locked = Diary::query()->whereKey($diary->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->final_grade !== null) {
                throw new DiaryPeriodException(
                    'published_period_locked',
                    __('messages.diaries.published_period_locked'),
                );
            }

            /** @var Collection<int, DiaryWeek> $weeks */
            $weeks = $locked->weeks()->orderBy('number')->get()->keyBy('id');

            $rows = $this->sortedRows($weeks, $data['weeks']);

            $this->assertContiguous($rows);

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
                    'number' => $weeks->get((int) $row['id'])?->number,
                    'starts_on' => $row['starts_on'],
                    'ends_on' => $row['ends_on'],
                ],
                $rows,
            );

            $changed = $before !== $after;

            if ($changed) {
                foreach ($rows as $row) {
                    /** @var DiaryWeek $week */
                    $week = $weeks->get((int) $row['id']);
                    $week->update([
                        'starts_on' => $row['starts_on'],
                        'ends_on' => $row['ends_on'],
                    ]);
                }

                $first = $rows[0];
                $last = $rows[count($rows) - 1];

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
                    'weeks' => $after,
                    'reason' => $data['reason'],
                ]);
            }

            return $locked->refresh()->load(self::RELATIONS);
        });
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
