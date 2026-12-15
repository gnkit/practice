<?php

declare(strict_types=1);

namespace App\Services\Assignments;

use App\Enums\UserStatus;
use App\Models\Assignment;
use App\Models\Diary;
use App\Models\Institution;
use App\Models\User;
use App\Services\Diaries\WeekGenerator;
use App\Support\DataScope;
use App\Support\TutorEligibility;
use Illuminate\Support\Collection;

/**
 * One eligibility pass shared by the manual bulk create and the order
 * shortcut. The planner never writes: it loads students, existing assignments,
 * institutions, tutors and overlapping diaries in a bounded number of queries
 * and returns per-row `create|skip|warning` rows.
 *
 * A student that appears twice in the same batch is evaluated once for rows
 * that are both eligible: the later row is `already_assigned`. A skipped row
 * does not reserve the student, so a later complete row can still create the
 * assignment; the DB unique `(order_id, student_id)` can therefore never turn
 * a batch into a rollback.
 */
final class AssignmentPlanner
{
    public function __construct(private readonly WeekGenerator $weeks) {}

    /**
     * @param  list<array{
     *   order_id:int,
     *   student_id:int,
     *   institution_id:int|null,
     *   tutor_id:int|null,
     *   starts_on:string|null,
     *   ends_on:string|null,
     *   place_label?:string|null,
     *   supervisor_label?:string|null
     * }> $plans
     * @return list<array<string, mixed>>
     */
    public function evaluate(array $plans, User $actor): array
    {
        if ($plans === []) {
            return [];
        }

        /** @var list<int> $studentIds */
        $studentIds = array_values(array_unique(array_map(
            static fn (array $plan): int => (int) $plan['student_id'],
            $plans,
        )));

        /** @var list<int> $orderIds */
        $orderIds = array_values(array_unique(array_map(
            static fn (array $plan): int => (int) $plan['order_id'],
            $plans,
        )));

        /** @var list<int> $institutionIds */
        $institutionIds = array_values(array_unique(array_filter(
            array_map(static fn (array $plan): ?int => $plan['institution_id'] === null ? null : (int) $plan['institution_id'], $plans),
            static fn (?int $id): bool => $id !== null,
        )));

        /** @var list<int> $tutorIds */
        $tutorIds = array_values(array_unique(array_filter(
            array_map(static fn (array $plan): ?int => $plan['tutor_id'] === null ? null : (int) $plan['tutor_id'], $plans),
            static fn (?int $id): bool => $id !== null,
        )));

        $students = User::query()->with('roles')->whereIn('id', $studentIds)->get()->keyBy('id');

        // Scope is resolved once for the whole batch: the per-row placement
        // check would otherwise lazy-load group/program/department/faculty for
        // every student on every request.
        $managed = DataScope::managedStudentIds($actor, $studentIds);

        /** @var array<string, true> $assigned */
        $assigned = [];

        Assignment::query()
            ->whereIn('order_id', $orderIds)
            ->whereIn('student_id', $studentIds)
            ->get(['order_id', 'student_id'])
            ->each(static function (Assignment $assignment) use (&$assigned): void {
                $assigned[(int) $assignment->order_id.':'.(int) $assignment->student_id] = true;
            });

        /** @var array<int, true> $existingInstitutions */
        $existingInstitutions = Institution::query()
            ->whereIn('id', $institutionIds)
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->flip()
            ->all();

        /** @var Collection<int, User> $tutors */
        $tutors = User::query()->with('roles')->whereIn('id', $tutorIds)->get()->keyBy('id');

        /** @var array<int, Collection<int, Diary>> $overlaps */
        $overlaps = $this->overlaps($studentIds, $plans);

        /** @var array<string, int> $weekCounts */
        $weekCounts = [];

        /** @var array<string, true> $seen */
        $seen = [];

        $rows = [];

        foreach ($plans as $plan) {
            $studentId = (int) $plan['student_id'];
            $orderId = (int) $plan['order_id'];
            $startsOn = $plan['starts_on'];
            $endsOn = $plan['ends_on'];
            $rangeKey = ($startsOn ?? '').'/'.($endsOn ?? '');
            $weeks = $startsOn === null || $endsOn === null
                ? 0
                : ($weekCounts[$rangeKey] ??= $this->weeks->count($startsOn, $endsOn));

            /** @var User|null $student */
            $student = $students->get($studentId);
            $rowKey = $orderId.':'.$studentId;

            $row = $this->evaluateRow(
                $plan,
                $student,
                isset($assigned[$rowKey]) || isset($seen[$rowKey]),
                $overlaps[$studentId] ?? Collection::make(),
                $existingInstitutions,
                $tutors,
                $weeks,
                $studentId,
                $orderId,
                $startsOn,
                $endsOn,
                isset($managed[$studentId]),
            );

            // Only an eligible row reserves the student for later duplicates.
            // A skipped row (e.g. missing institution) must not shadow a later
            // row for the same student that has complete data.
            if ($row['status'] !== 'skip') {
                $seen[$rowKey] = true;
            }

            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Overlapping diaries are loaded once for the whole batch using the outer
     * date bounds; the exact per-row overlap is filtered in memory.
     *
     * @param  list<int>  $studentIds
     * @param  list<array<string, mixed>>  $plans
     * @return array<int, Collection<int, Diary>>
     */
    private function overlaps(array $studentIds, array $plans): array
    {
        $starts = [];
        $ends = [];

        foreach ($plans as $plan) {
            if ($plan['starts_on'] === null || $plan['ends_on'] === null) {
                continue;
            }

            $starts[] = (string) $plan['starts_on'];
            $ends[] = (string) $plan['ends_on'];
        }

        if ($starts === []) {
            return [];
        }

        $minStart = $starts[0];
        $maxEnd = $ends[0];

        foreach ($starts as $index => $start) {
            $minStart = min($minStart, $start);
            $maxEnd = max($maxEnd, $ends[$index]);
        }

        return Diary::query()
            ->whereHas('assignment', fn ($query) => $query->whereIn('student_id', $studentIds))
            ->whereDate('starts_on', '<=', $maxEnd)
            ->whereDate('ends_on', '>=', $minStart)
            ->with('assignment:id,student_id,institution_id')
            ->get()
            ->groupBy(static fn (Diary $diary): int => (int) $diary->assignment->student_id)
            ->all();
    }

    /**
     * @param  array<string, mixed>  $plan
     * @param  Collection<int, Diary>  $overlaps
     * @param  array<int, true>  $existingInstitutions
     * @param  Collection<int, User>  $tutors
     * @return array<string, mixed>
     */
    private function evaluateRow(
        array $plan,
        ?User $student,
        bool $alreadyAssigned,
        Collection $overlaps,
        array $existingInstitutions,
        Collection $tutors,
        int $weeks,
        int $studentId,
        int $orderId,
        ?string $startsOn,
        ?string $endsOn,
        bool $inScope,
    ): array {
        $base = [
            'student_id' => $studentId,
            'student' => null,
            'status' => 'skip',
            'weeks' => $weeks,
            'reason' => null,
            'institution_id' => $plan['institution_id'],
            'tutor_id' => $plan['tutor_id'],
            'starts_on' => $startsOn,
            'ends_on' => $endsOn,
            'place_label' => $plan['place_label'] ?? null,
            'supervisor_label' => $plan['supervisor_label'] ?? null,
        ];

        if ($student === null || ! $student->hasRole('student')) {
            return ['reason' => 'not_a_student', 'place_label' => null, 'supervisor_label' => null] + $base;
        }

        if ($student->status !== UserStatus::Active) {
            return ['reason' => 'inactive_student', 'place_label' => null, 'supervisor_label' => null] + $base;
        }

        if (! $inScope) {
            return ['reason' => 'out_of_scope', 'place_label' => null, 'supervisor_label' => null] + $base;
        }

        $base['student'] = [
            'id' => $student->id,
            'full_name' => $student->full_name,
            'iin' => $student->iin,
        ];

        if ($alreadyAssigned) {
            return ['reason' => 'already_assigned'] + $base;
        }

        if ($startsOn === null || $endsOn === null || $startsOn === '' || $endsOn === ''
            || $startsOn > $endsOn) {
            return ['reason' => 'section_dates_missing'] + $base;
        }

        $institutionId = $plan['institution_id'] === null ? null : (int) $plan['institution_id'];

        if ($institutionId === null || ! isset($existingInstitutions[$institutionId])) {
            return ['reason' => 'institution_missing'] + $base;
        }

        $tutorId = $plan['tutor_id'] === null ? null : (int) $plan['tutor_id'];

        if ($tutorId === null) {
            return ['reason' => 'tutor_missing'] + $base;
        }

        /** @var User|null $tutor */
        $tutor = $tutors->get($tutorId);

        if ($tutor === null || TutorEligibility::reason($tutor) !== null) {
            return ['reason' => 'tutor_not_active'] + $base;
        }

        $matching = $overlaps->filter(static function (Diary $diary) use ($startsOn, $endsOn): bool {
            return $diary->starts_on->toDateString() <= $endsOn
                && $diary->ends_on->toDateString() >= $startsOn;
        });

        if ($matching->isNotEmpty()) {
            // Any same-institution overlap wins the reason; the legacy bulk
            // create behaved the same way, and the status is a warning either
            // way.
            $sameInstitution = $matching->contains(
                static fn (Diary $diary): bool => (int) $diary->assignment->institution_id === $institutionId,
            );

            return [
                'reason' => $sameInstitution
                    ? 'overlap_same_institution'
                    : 'overlap_other_institution',
                'status' => 'warning',
            ] + $base;
        }

        return ['status' => 'create'] + $base;
    }
}
