<?php

declare(strict_types=1);

namespace App\Services\Assignments;

use App\Models\Assignment;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Validation\ValidationException;

final class AssignmentService
{
    /** @var list<string> */
    private const RELATIONS = ['order', 'student', 'institution', 'reviewers.user'];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Assignment
    {
        $this->guardStudent($data['student_id']);

        /** @var Assignment $assignment */
        $assignment = Assignment::query()->create([
            'order_id' => $data['order_id'],
            'student_id' => $data['student_id'],
            'institution_id' => $data['institution_id'],
        ]);

        $this->syncReviewers($assignment, $data['reviewers'] ?? []);

        $this->audit->log($actor, 'assignment.created', $assignment, [], [
            'order_id' => $assignment->order_id,
            'student_id' => $assignment->student_id,
            'institution_id' => $assignment->institution_id,
        ]);

        return $assignment->load(self::RELATIONS);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Assignment $assignment, array $data, User $actor): Assignment
    {
        if (array_key_exists('student_id', $data)) {
            $this->guardStudent($data['student_id']);
        }

        $assignment->update(array_intersect_key($data, array_flip([
            'order_id',
            'student_id',
            'institution_id',
        ])));

        if (array_key_exists('reviewers', $data)) {
            $this->syncReviewers($assignment, $data['reviewers'] ?? []);
        }

        $this->audit->log($actor, 'assignment.updated', $assignment);

        return $assignment->refresh()->load(self::RELATIONS);
    }

    public function cancel(Assignment $assignment, string $reason, User $actor): void
    {
        $this->audit->log($actor, 'assignment.cancelled', $assignment, [], ['reason' => $reason]);

        $assignment->delete();
    }

    private function guardStudent(mixed $studentId): void
    {
        /** @var User|null $student */
        $student = User::query()->find($studentId);

        if ($student === null || ! $student->hasRole('student')) {
            throw ValidationException::withMessages([
                'student_id' => 'Пользователь не является студентом.',
            ]);
        }
    }

    /**
     * @param  list<int>  $reviewers
     */
    private function syncReviewers(Assignment $assignment, array $reviewers): void
    {
        $ids = array_values(array_unique(array_map('intval', $reviewers)));

        $assignment->reviewers()->whereNotIn('user_id', $ids)->delete();

        foreach ($ids as $userId) {
            $assignment->reviewers()->firstOrCreate(['user_id' => $userId]);
        }
    }
}
