<?php

declare(strict_types=1);

namespace App\Services\Sla;

use App\Enums\DiaryWeekStatus;
use App\Models\DiaryWeek;
use App\Models\User;
use App\Support\SchoolRepresentative;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Basic SLA for the first three rows of ТЗ §10.1. Statuses are derived, never
 * stored, and no action is blocked by them. Working days are Mon–Fri in
 * Asia/Almaty; Kazakhstan holidays are deliberately not modelled (088).
 */
final class SlaService
{
    public const TIMEZONE = 'Asia/Almaty';

    public const DONE = 'done';

    public const ON_TIME = 'on_time';

    public const DUE_SOON = 'due_soon';

    public const OVERDUE = 'overdue';

    /** @var list<string> */
    public const RESPONSIBILITIES = ['student', 'school', 'pps'];

    public function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::TIMEZONE);
    }

    /**
     * @return array{student: string, school: string, pps: string}
     */
    public function statuses(DiaryWeek $week, ?CarbonImmutable $now = null): array
    {
        $now = ($now ?? $this->now())->setTimezone(self::TIMEZONE);

        $week->loadMissing([
            'diary.assignment.student',
            'diary.assignment.tutor',
            'diary.reviewers.user',
            'schoolConfirmations',
        ]);

        // A published diary is closed for SLA purposes (088 business rule 7):
        // done wins over a missing school confirmation or an old deadline.
        if ($week->diary?->final_grade !== null) {
            return [
                'student' => self::DONE,
                'school' => self::DONE,
                'pps' => self::DONE,
            ];
        }

        return [
            'student' => $this->studentStatus($week, $now),
            'school' => $this->schoolStatus($week, $now),
            'pps' => $this->ppsStatus($week, $now),
        ];
    }

    public function deadline(DiaryWeek $week, string $responsibility): ?CarbonImmutable
    {
        $week->loadMissing('diary');

        // Published diaries and returned draft weeks are not actionable for
        // school/PPS; exposing their old deadlines would mislead 089.
        if ($week->diary?->final_grade !== null) {
            return null;
        }

        if ($responsibility !== 'student' && $week->status === DiaryWeekStatus::Draft) {
            return null;
        }

        return match ($responsibility) {
            'student' => $this->studentDeadline($week),
            'school' => $week->submitted_at === null
                ? null
                : $this->addWorkdays($week->submitted_at->setTimezone(self::TIMEZONE), 3),
            'pps' => $this->ppsDeadline($week),
            default => null,
        };
    }

    /**
     * @return Collection<int, User>
     */
    public function responsibleUsers(DiaryWeek $week, string $responsibility): Collection
    {
        $week->loadMissing(['diary.assignment.student', 'diary.assignment.tutor', 'diary.reviewers.user']);

        $diary = $week->diary;

        if ($diary === null) {
            return new Collection;
        }

        return match ($responsibility) {
            'student' => $diary->assignment?->student !== null
                ? new Collection([$diary->assignment->student])
                : new Collection,
            'pps' => $diary->assignment?->tutor !== null
                ? new Collection([$diary->assignment->tutor])
                : new Collection,
            'school' => SchoolRepresentative::reviewersFor($diary),
            default => new Collection,
        };
    }

    /**
     * @param  Collection<int, DiaryWeek>  $weeks
     * @return array{student: array{due_soon: int, overdue: int}, school: array{due_soon: int, overdue: int}, pps: array{due_soon: int, overdue: int}}
     */
    public function summary(Collection $weeks, ?CarbonImmutable $now = null): array
    {
        $student = ['due_soon' => 0, 'overdue' => 0];
        $school = ['due_soon' => 0, 'overdue' => 0];
        $pps = ['due_soon' => 0, 'overdue' => 0];

        foreach ($weeks as $week) {
            $statuses = $this->statuses($week, $now);

            if ($statuses['student'] === self::DUE_SOON) {
                $student['due_soon']++;
            } elseif ($statuses['student'] === self::OVERDUE) {
                $student['overdue']++;
            }

            if ($statuses['school'] === self::DUE_SOON) {
                $school['due_soon']++;
            } elseif ($statuses['school'] === self::OVERDUE) {
                $school['overdue']++;
            }

            if ($statuses['pps'] === self::DUE_SOON) {
                $pps['due_soon']++;
            } elseif ($statuses['pps'] === self::OVERDUE) {
                $pps['overdue']++;
            }
        }

        return ['student' => $student, 'school' => $school, 'pps' => $pps];
    }

    /**
     * Only weeks that can still produce due_soon/overdue counters. This keeps
     * SLA consumers bounded by active work instead of all history. The same
     * closure is used by `with()` (receives a relation) and `whereHas()`
     * (receives a query builder), so the parameter is untyped.
     *
     * @return \Closure(mixed): void
     */
    public function candidateWeeks(CarbonImmutable $horizon): \Closure
    {
        return static function ($query) use ($horizon): void {
            $query->where(function (Builder $query) use ($horizon): void {
                $query->where('status', DiaryWeekStatus::Draft->value)
                    ->whereRaw(
                        'GREATEST(ends_on, COALESCE(submission_open_until, ends_on)) <= ?',
                        [$horizon->toDateString()],
                    );
            })->orWhere(function (Builder $query): void {
                $query->where('status', DiaryWeekStatus::Submitted->value)
                    ->whereNotNull('submitted_at');
            })->orWhere(function (Builder $query): void {
                $query->where('status', DiaryWeekStatus::Checked->value)
                    ->whereNotNull('submitted_at')
                    ->whereDoesntHave('schoolConfirmations');
            });
        };
    }

    private function studentStatus(DiaryWeek $week, CarbonImmutable $now): string
    {
        if ($week->status !== DiaryWeekStatus::Draft) {
            return self::DONE;
        }

        return $this->statusByDeadline($now, $this->studentDeadline($week));
    }

    private function schoolStatus(DiaryWeek $week, CarbonImmutable $now): string
    {
        if ($week->schoolConfirmations->isNotEmpty()) {
            return self::DONE;
        }

        // A returned week is with the student: the school cannot confirm it
        // until it is submitted again, so it must not count as overdue.
        if ($week->status === DiaryWeekStatus::Draft) {
            return self::ON_TIME;
        }

        // A legacy week without a real submission timestamp gets no SLA, and
        // neither does a diary without an eligible school representative.
        if ($week->submitted_at === null || $week->diary === null) {
            return self::ON_TIME;
        }

        if (SchoolRepresentative::reviewersFor($week->diary)->isEmpty()) {
            return self::ON_TIME;
        }

        $deadline = $this->deadline($week, 'school');

        return $deadline === null ? self::ON_TIME : $this->statusByDeadline($now, $deadline);
    }

    private function ppsStatus(DiaryWeek $week, CarbonImmutable $now): string
    {
        if ($week->status === DiaryWeekStatus::Checked) {
            return self::DONE;
        }

        // A returned draft is with the student; PPS is not responsible until
        // the next submission refreshes submitted_at.
        if ($week->status === DiaryWeekStatus::Draft) {
            return self::ON_TIME;
        }

        if ($week->submitted_at === null || $week->diary?->assignment?->tutor_id === null) {
            return self::ON_TIME;
        }

        $deadline = $this->deadline($week, 'pps');

        return $deadline === null ? self::ON_TIME : $this->statusByDeadline($now, $deadline);
    }

    private function studentDeadline(DiaryWeek $week): CarbonImmutable
    {
        $natural = $week->ends_on->addDay();
        $openUntil = $week->submission_open_until;
        $date = $openUntil !== null && $openUntil->gt($natural)
            ? $openUntil
            : $natural;

        return CarbonImmutable::parse($date->toDateString().' 23:59:59', self::TIMEZONE);
    }

    private function ppsDeadline(DiaryWeek $week): ?CarbonImmutable
    {
        $firstConfirmation = $week->schoolConfirmations->first();

        if ($firstConfirmation !== null && $firstConfirmation->created_at !== null) {
            return $this->addWorkdays(
                CarbonImmutable::instance($firstConfirmation->created_at)->setTimezone(self::TIMEZONE),
                3,
            );
        }

        if ($week->submitted_at === null) {
            return null;
        }

        return $this->addWorkdays($week->submitted_at->setTimezone(self::TIMEZONE), 3);
    }

    private function statusByDeadline(CarbonImmutable $now, CarbonImmutable $deadline): string
    {
        if ($now->gt($deadline)) {
            return self::OVERDUE;
        }

        if ($now->gte($this->subWorkday($deadline))) {
            return self::DUE_SOON;
        }

        return self::ON_TIME;
    }

    /**
     * Add N working days (Mon–Fri) without a production calendar.
     */
    private function addWorkdays(CarbonImmutable $from, int $days): CarbonImmutable
    {
        $result = $from;

        while ($days > 0) {
            $result = $result->addDay();

            if (! $result->isWeekend()) {
                $days--;
            }
        }

        return $result;
    }

    /**
     * The previous working day, used as the `due_soon` threshold.
     */
    private function subWorkday(CarbonImmutable $from): CarbonImmutable
    {
        $result = $from->subDay();

        while ($result->isWeekend()) {
            $result = $result->subDay();
        }

        return $result;
    }
}
