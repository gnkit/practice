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
    private const RELATIONS = ['order', 'student', 'institution', 'tutor'];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Assignment
    {
        $this->guardStudent($data['student_id']);
        $this->guardTutor($data['tutor_id']);

        /** @var Assignment $assignment */
        $assignment = Assignment::query()->create([
            'order_id' => $data['order_id'],
            'student_id' => $data['student_id'],
            'institution_id' => $data['institution_id'],
            'tutor_id' => $data['tutor_id'],
        ]);

        $this->audit->log($actor, 'assignment.created', $assignment, [], [
            'order_id' => $assignment->order_id,
            'student_id' => $assignment->student_id,
            'institution_id' => $assignment->institution_id,
            'tutor_id' => $assignment->tutor_id,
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

        if (array_key_exists('tutor_id', $data)) {
            $this->guardTutor($data['tutor_id']);
        }

        $assignment->update(array_intersect_key($data, array_flip([
            'order_id',
            'student_id',
            'institution_id',
            'tutor_id',
        ])));

        $this->audit->log($actor, 'assignment.updated', $assignment);

        return $assignment->refresh()->load(self::RELATIONS);
    }

    public function delete(Assignment $assignment, User $actor): void
    {
        $this->audit->log($actor, 'assignment.deleted', $assignment, [
            'order_id' => $assignment->order_id,
            'student_id' => $assignment->student_id,
            'institution_id' => $assignment->institution_id,
            'tutor_id' => $assignment->tutor_id,
        ]);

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

    private function guardTutor(mixed $tutorId): void
    {
        /** @var User|null $tutor */
        $tutor = User::query()->find($tutorId);

        if ($tutor === null || ! $tutor->hasRole('teacher')) {
            throw ValidationException::withMessages([
                'tutor_id' => 'Пользователь не является преподавателем.',
            ]);
        }
    }
}
