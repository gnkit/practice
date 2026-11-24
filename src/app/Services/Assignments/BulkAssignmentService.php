<?php

declare(strict_types=1);

namespace App\Services\Assignments;

use App\Models\Assignment;
use App\Models\Diary;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Diaries\DiaryService;
use App\Services\Diaries\WeekGenerator;
use Illuminate\Support\Facades\DB;

/**
 * Creates assignments and their diaries for a whole group in one pass.
 * `preview()` answers what would happen; `create()` does it inside a
 * transaction and re-checks every student.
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
    public function preview(array $data): array
    {
        /** @var list<int> $studentIds */
        $studentIds = array_values(array_unique(array_map('intval', $data['student_ids'] ?? [])));

        $students = User::query()->whereIn('id', $studentIds)->get()->keyBy('id');

        $rows = [];

        foreach ($studentIds as $studentId) {
            $rows[] = $this->evaluate($students->get($studentId), $data);
        }

        return [
            'students' => $rows,
            'summary' => $this->summary($rows, $data),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{created: list<array<string, mixed>>, skipped: list<array<string, mixed>>, summary: array<string, int>}
     */
    public function create(array $data, User $actor): array
    {
        /** @var list<int> $studentIds */
        $studentIds = array_values(array_unique(array_map('intval', $data['student_ids'] ?? [])));

        $created = [];
        $skipped = [];

        DB::transaction(function () use ($studentIds, $data, $actor, &$created, &$skipped): void {
            foreach ($studentIds as $studentId) {
                /** @var User|null $student */
                $student = User::query()->find($studentId);
                $row = $this->evaluate($student, $data);

                if ($row['status'] === 'skip') {
                    $skipped[] = $row;

                    continue;
                }

                /** @var Assignment $assignment */
                $assignment = Assignment::query()->create([
                    'order_id' => $data['order_id'],
                    'student_id' => $studentId,
                    'institution_id' => $data['institution_id'],
                    'tutor_id' => $data['tutor_id'],
                ]);

                $this->audit->log($actor, 'assignment.created', $assignment, [], [
                    'order_id' => $assignment->order_id,
                    'student_id' => $assignment->student_id,
                    'institution_id' => $assignment->institution_id,
                    'tutor_id' => $assignment->tutor_id,
                ]);

                $diary = $this->diaries->createForAssignment(
                    $assignment,
                    (string) $data['starts_on'],
                    (string) $data['ends_on'],
                    $actor,
                );

                $created[] = [
                    'assignment_id' => $assignment->id,
                    'diary_id' => $diary->id,
                    'student' => $row['student'],
                ];
            }
        });

        return [
            'created' => $created,
            'skipped' => $skipped,
            'summary' => [
                'create' => count($created),
                'skip' => count($skipped),
                'warning' => 0,
                'weeks' => $this->weeks->count((string) $data['starts_on'], (string) $data['ends_on']),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function evaluate(?User $student, array $data): array
    {
        $weeks = $this->weeks->count((string) $data['starts_on'], (string) $data['ends_on']);

        if ($student === null || ! $student->hasRole('student')) {
            return $this->row($student, 'skip', $weeks, 'not_a_student');
        }

        if ($student->status !== 'active') {
            return $this->row($student, 'skip', $weeks, 'inactive_student');
        }

        $row = [
            'student' => [
                'id' => $student->id,
                'full_name' => $student->fullName() !== '' ? $student->fullName() : (string) $student->name,
                'iin' => $student->iin,
            ],
            'weeks' => $weeks,
        ];

        $alreadyAssigned = Assignment::query()
            ->where('order_id', $data['order_id'])
            ->where('student_id', $student->id)
            ->exists();

        if ($alreadyAssigned) {
            return [...$row, 'status' => 'skip', 'reason' => 'already_assigned'];
        }

        $overlaps = Diary::query()
            ->whereHas('assignment', fn ($query) => $query->where('student_id', $student->id))
            ->whereDate('starts_on', '<=', $data['ends_on'])
            ->whereDate('ends_on', '>=', $data['starts_on'])
            ->with('assignment:id,institution_id')
            ->get();

        $sameInstitution = $overlaps->contains(
            fn (Diary $diary): bool => $diary->assignment->institution_id === (int) $data['institution_id'],
        );

        if ($sameInstitution) {
            return [...$row, 'status' => 'skip', 'reason' => 'overlap_same_institution'];
        }

        if ($overlaps->isNotEmpty()) {
            return [...$row, 'status' => 'warning', 'reason' => 'overlap_other_institution'];
        }

        return [...$row, 'status' => 'create', 'reason' => null];
    }

    /**
     * @return array<string, mixed>
     */
    private function row(?User $student, string $status, int $weeks, string $reason): array
    {
        return [
            'student' => $student === null ? null : [
                'id' => $student->id,
                'full_name' => $student->fullName() !== '' ? $student->fullName() : (string) $student->name,
                'iin' => $student->iin,
            ],
            'status' => $status,
            'weeks' => $weeks,
            'reason' => $reason,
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
}
