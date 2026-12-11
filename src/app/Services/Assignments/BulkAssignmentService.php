<?php

declare(strict_types=1);

namespace App\Services\Assignments;

use App\Enums\UserStatus;
use App\Models\Assignment;
use App\Models\Diary;
use App\Models\Order;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Diaries\DiaryService;
use App\Services\Diaries\WeekGenerator;
use App\Support\DataScope;
use App\Support\TutorEligibility;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates assignments and their diaries for a whole group in one pass.
 * `preview()` answers what would happen; `create()` does it inside a
 * transaction and re-checks every student. Overlaps are created and reported
 * as warnings (110); there is no confirmation flag.
 */
final class BulkAssignmentService
{
    public function __construct(
        private readonly WeekGenerator $weeks,
        private readonly DiaryService $diaries,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array{students: list<array<string, mixed>>, summary: array<string, int>}
     */
    public function preview(array $data, User $actor): array
    {
        DataScope::assertCanViewOrder($actor, (int) $data['order_id']);

        $rows = $this->evaluateMany($data, $actor);

        return [
            'students' => $rows,
            'summary' => $this->summary($rows, $data),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{created: list<array<string, mixed>>, skipped: list<array<string, mixed>>, warnings: list<array<string, mixed>>, summary: array<string, int>}
     */
    public function create(array $data, User $actor): array
    {
        $created = [];
        $skipped = [];
        $warnings = [];

        DB::transaction(function () use ($data, $actor, &$created, &$skipped, &$warnings): void {
            /** @var list<array{actor: User|null, action: string, entity: Model, before?: array<string, mixed>, after?: array<string, mixed>}> $events */
            $events = [];
            // Serialise concurrent creates for the same order.
            Order::query()->whereKey($data['order_id'])->lockForUpdate()->first();

            DataScope::assertCanViewOrder($actor, (int) $data['order_id']);

            // The request validator already checks this, but a teacher can be
            // blocked between validation and the transaction. Re-check the
            // shared rule before any assignment is written.
            $this->guardTutor((int) $data['tutor_id']);

            $rows = $this->evaluateMany($data, $actor);

            $warnings = array_values(array_filter(
                $rows,
                static fn (array $row): bool => $row['status'] === 'warning',
            ));

            foreach ($rows as $row) {
                if ($row['status'] === 'skip') {
                    $skipped[] = $row;

                    continue;
                }

                /** @var array{id: int, full_name: string, iin: string|null} $student */
                $student = $row['student'];

                /** @var Assignment $assignment */
                $assignment = Assignment::query()->create([
                    'order_id' => $data['order_id'],
                    'student_id' => $student['id'],
                    'institution_id' => $data['institution_id'],
                    'tutor_id' => $data['tutor_id'],
                ]);

                $events[] = [
                    'actor' => $actor,
                    'action' => 'assignment.created',
                    'entity' => $assignment,
                    'after' => [
                        'order_id' => $assignment->order_id,
                        'student_id' => $assignment->student_id,
                        'institution_id' => $assignment->institution_id,
                        'tutor_id' => $assignment->tutor_id,
                    ],
                ];

                $diary = $this->diaries->createForAssignment(
                    $assignment,
                    (string) $data['starts_on'],
                    (string) $data['ends_on'],
                    $actor,
                    false,
                );

                $events[] = [
                    'actor' => $actor,
                    'action' => 'diary.created',
                    'entity' => $diary,
                    'after' => [
                        'assignment_id' => $assignment->id,
                        'starts_on' => $data['starts_on'],
                        'ends_on' => $data['ends_on'],
                    ],
                ];

                $created[] = [
                    'assignment_id' => $assignment->id,
                    'diary_id' => $diary->id,
                    'student' => $student,
                ];
            }

            $this->audit->logMany($events);
        });

        return [
            'created' => $created,
            'skipped' => $skipped,
            'warnings' => $warnings,
            'summary' => [
                'create' => count($created),
                'skip' => count($skipped),
                'warning' => count($warnings),
                'weeks' => $this->weeks->count((string) $data['starts_on'], (string) $data['ends_on']),
            ],
        ];
    }

    /**
     * Loads every student, existing assignment and overlapping diary in three
     * queries instead of per-student lookups.
     *
     * @param  array<string, mixed>  $data
     * @return list<array<string, mixed>>
     */
    private function evaluateMany(array $data, User $actor): array
    {
        /** @var list<int> $studentIds */
        $studentIds = array_values(array_unique(array_map('intval', $data['student_ids'] ?? [])));

        $students = User::query()->whereIn('id', $studentIds)->get()->keyBy('id');

        /** @var list<int> $assigned */
        $assigned = Assignment::query()
            ->where('order_id', $data['order_id'])
            ->whereIn('student_id', $studentIds)
            ->pluck('student_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        /** @var Collection<int, Collection<int, Diary>> $overlaps */
        $overlaps = Diary::query()
            ->whereHas('assignment', fn ($query) => $query->whereIn('student_id', $studentIds))
            ->whereDate('starts_on', '<=', $data['ends_on'])
            ->whereDate('ends_on', '>=', $data['starts_on'])
            ->with('assignment:id,student_id,institution_id')
            ->get()
            ->groupBy(static fn (Diary $diary): int => $diary->assignment->student_id);

        $weeks = $this->weeks->count((string) $data['starts_on'], (string) $data['ends_on']);

        $rows = [];

        foreach ($studentIds as $studentId) {
            /** @var User|null $student */
            $student = $students->get($studentId);

            $rows[] = $this->evaluate(
                $studentId,
                $student,
                (int) $data['institution_id'],
                in_array($studentId, $assigned, true),
                $overlaps->get($studentId, Collection::make()),
                $weeks,
                $actor,
            );
        }

        return $rows;
    }

    /**
     * @param  Collection<int, Diary>  $overlaps
     * @return array<string, mixed>
     */
    private function evaluate(
        int $studentId,
        ?User $student,
        int $institutionId,
        bool $alreadyAssigned,
        Collection $overlaps,
        int $weeks,
        User $actor,
    ): array {
        if ($student === null || ! $student->hasRole('student')) {
            return $this->row($studentId, null, 'skip', $weeks, 'not_a_student');
        }

        if ($student->status !== UserStatus::Active) {
            return $this->row($studentId, null, 'skip', $weeks, 'inactive_student');
        }

        if (! DataScope::canManageStudent($actor, $student)) {
            return $this->row($studentId, null, 'skip', $weeks, 'out_of_scope');
        }

        if ($alreadyAssigned) {
            return $this->row($studentId, $student, 'skip', $weeks, 'already_assigned');
        }

        $sameInstitution = $overlaps->contains(
            fn (Diary $diary): bool => $diary->assignment->institution_id === $institutionId,
        );

        if ($sameInstitution) {
            return $this->row($studentId, $student, 'warning', $weeks, 'overlap_same_institution');
        }

        if ($overlaps->isNotEmpty()) {
            return $this->row($studentId, $student, 'warning', $weeks, 'overlap_other_institution');
        }

        return $this->row($studentId, $student, 'create', $weeks, null);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(
        int $studentId,
        ?User $student,
        string $status,
        int $weeks,
        ?string $reason,
    ): array {
        return [
            'student_id' => $studentId,
            // Only an in-scope active student may be exposed. A skip row for a
            // foreign/teacher/inactive id must not leak the name or IIN.
            'student' => $student === null ? null : $this->studentPayload($student),
            'status' => $status,
            'weeks' => $weeks,
            'reason' => $reason,
        ];
    }

    /**
     * @return array{id: int, full_name: string, iin: string|null}
     */
    private function studentPayload(User $student): array
    {
        return [
            'id' => $student->id,
            'full_name' => $student->full_name,
            'iin' => $student->iin,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $data
     * @return array<string, int>
     */
    private function summary(array $rows, array $data): array
    {
        $summary = ['create' => 0, 'skip' => 0, 'warning' => 0];

        foreach ($rows as $row) {
            $summary[$row['status']] = ($summary[$row['status']] ?? 0) + 1;
        }

        $summary['weeks'] = $this->weeks->count((string) $data['starts_on'], (string) $data['ends_on']);

        return $summary;
    }

    private function guardTutor(int $tutorId): void
    {
        /** @var User|null $tutor */
        $tutor = User::query()->find($tutorId);

        $reason = $tutor === null
            ? TutorEligibility::NOT_TEACHER
            : TutorEligibility::reason($tutor);

        if ($reason === null) {
            return;
        }

        throw ValidationException::withMessages([
            'tutor_id' => $reason === TutorEligibility::NOT_TEACHER
                ? __('messages.validation.assignment.tutor_role')
                : __('messages.validation.assignment.tutor_active'),
        ]);
    }
}
