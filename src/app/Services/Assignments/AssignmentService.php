<?php

declare(strict_types=1);

namespace App\Services\Assignments;

use App\Models\Assignment;
use App\Models\Order;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Diaries\DiaryService;
use App\Support\DataScope;
use App\Support\DiaryActivity;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

final class AssignmentService
{
    /** @var list<string> */
    private const RELATIONS = [
        'order',
        'student',
        'institution',
        'tutor',
        'diary.weeks.schoolConfirmations',
        'diary.reviewers',
    ];

    public function __construct(
        private readonly DiaryService $diaries,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Assignment
    {
        return DB::transaction(function () use ($data, $actor): Assignment {
            // Serialise concurrent creates for the same order: the duplicate
            // guard and the insert must not interleave.
            Order::query()->whereKey($data['order_id'])->lockForUpdate()->first();

            $this->guardStudent($actor, $data['student_id']);
            DataScope::assertCanViewOrder($actor, (int) $data['order_id']);
            $this->guardTutor($data['tutor_id']);
            $this->guardDuplicate((int) $data['order_id'], (int) $data['student_id']);

            /** @var Assignment $assignment */
            $assignment = Assignment::query()->create([
                'order_id' => $data['order_id'],
                'student_id' => $data['student_id'],
                'institution_id' => $data['institution_id'],
                'tutor_id' => $data['tutor_id'],
            ]);

            $this->diaries->createForAssignment(
                $assignment,
                (string) $data['starts_on'],
                (string) $data['ends_on'],
                $actor,
            );

            $this->audit->log($actor, 'assignment.created', $assignment, [], [
                'order_id' => $assignment->order_id,
                'student_id' => $assignment->student_id,
                'institution_id' => $assignment->institution_id,
                'tutor_id' => $assignment->tutor_id,
            ]);

            return $assignment->load(self::RELATIONS);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Assignment $assignment, array $data, User $actor): Assignment
    {
        $this->guardManageScope($assignment, $actor);
        $this->guardCorrections($assignment, $actor, Response::HTTP_UNPROCESSABLE_ENTITY);

        if (array_key_exists('student_id', $data)) {
            $this->guardStudent($actor, $data['student_id']);
        }

        if (array_key_exists('order_id', $data)) {
            DataScope::assertCanViewOrder($actor, (int) $data['order_id']);
        }

        if (array_key_exists('tutor_id', $data)) {
            $this->guardTutor($data['tutor_id']);
        }

        if (array_key_exists('order_id', $data) || array_key_exists('student_id', $data)) {
            $this->guardDuplicate(
                (int) ($data['order_id'] ?? $assignment->order_id),
                (int) ($data['student_id'] ?? $assignment->student_id),
                $assignment->id,
            );
        }

        $startsOn = isset($data['starts_on']) ? (string) $data['starts_on'] : null;
        $endsOn = isset($data['ends_on']) ? (string) $data['ends_on'] : null;

        if (($startsOn === null) !== ($endsOn === null)) {
            throw ValidationException::withMessages([
                'starts_on' => __('validation.required', ['attribute' => 'starts_on']),
            ]);
        }

        $hasDates = $startsOn !== null && $endsOn !== null;
        $oldTutorId = $assignment->tutor_id;

        DB::transaction(function () use ($assignment, $data, $actor, $oldTutorId, $hasDates, $startsOn, $endsOn): void {
            $assignment->update(array_intersect_key($data, array_flip([
                'order_id',
                'student_id',
                'institution_id',
                'tutor_id',
            ])));

            $newTutorId = (int) $assignment->tutor_id;

            if ($newTutorId !== (int) $oldTutorId) {
                $this->syncTutorReviewer($assignment, (int) $oldTutorId, $newTutorId);
            }

            if ($hasDates) {
                $this->updateDiaryDates($assignment, (string) $startsOn, (string) $endsOn, $actor);
            }

            $this->audit->log($actor, 'assignment.updated', $assignment);
        });

        return $assignment->refresh()->load(self::RELATIONS);
    }

    private function syncTutorReviewer(Assignment $assignment, int $oldTutorId, int $newTutorId): void
    {
        $diary = $assignment->diary()->first();

        if ($diary === null) {
            return;
        }

        if (DiaryActivity::hasActivity($diary)) {
            throw ValidationException::withMessages([
                'tutor_id' => __('messages.assignments.tutor_change_locked'),
            ]);
        }

        $diary->reviewers()->where('user_id', $oldTutorId)->delete();
        $diary->reviewers()->firstOrCreate(['user_id' => $newTutorId]);
    }

    private function updateDiaryDates(
        Assignment $assignment,
        string $startsOn,
        string $endsOn,
        User $actor,
    ): void {
        $diary = $assignment->diary()->lockForUpdate()->first();

        if ($diary === null) {
            throw ValidationException::withMessages([
                'starts_on' => __('messages.diaries.missing'),
            ]);
        }

        if ($diary->starts_on->toDateString() === $startsOn
            && $diary->ends_on->toDateString() === $endsOn) {
            return;
        }

        $this->diaries->updateDates($diary, $startsOn, $endsOn, $actor);
    }

    public function delete(Assignment $assignment, User $actor): void
    {
        $this->guardManageScope($assignment, $actor);
        $this->guardCorrections($assignment, $actor, Response::HTTP_FORBIDDEN);

        DB::transaction(function () use ($assignment, $actor): void {
            $this->audit->log($actor, 'assignment.deleted', $assignment, [
                'order_id' => $assignment->order_id,
                'student_id' => $assignment->student_id,
                'institution_id' => $assignment->institution_id,
                'tutor_id' => $assignment->tutor_id,
            ]);

            $diary = $assignment->diary()->first();

            if ($diary !== null) {
                $this->audit->log($actor, 'diary.deleted', $diary, [
                    'assignment_id' => $diary->assignment_id,
                    'starts_on' => $diary->starts_on->toDateString(),
                    'ends_on' => $diary->ends_on->toDateString(),
                ]);

                $diary->delete();
            }

            $assignment->delete();
        });
    }

    private function guardManageScope(Assignment $assignment, User $actor): void
    {
        if (! DataScope::canManageAssignment($actor, $assignment)) {
            throw new AuthorizationException(__('messages.assignments.out_of_scope'));
        }
    }

    private function guardCorrections(Assignment $assignment, User $actor, int $status): void
    {
        if (DataScope::isGlobalAdmin($actor)) {
            return;
        }

        $diary = $assignment->diary()->first();

        if ($diary !== null && DiaryActivity::hasActivity($diary)) {
            throw new HttpResponseException(response()->json([
                'message' => __('messages.assignments.assignment_locked'),
                'code' => 'assignment_locked',
            ], $status));
        }
    }

    private function guardStudent(User $actor, mixed $studentId): void
    {
        /** @var User|null $student */
        $student = User::query()->find($studentId);

        if ($student !== null && ! DataScope::canManageStudent($actor, $student)) {
            throw new AuthorizationException(__('messages.assignments.out_of_scope'));
        }

        if ($student === null || ! $student->hasRole('student') || $student->status !== 'active') {
            throw ValidationException::withMessages([
                'student_id' => __('messages.assignments.student_not_active'),
            ]);
        }
    }

    private function guardDuplicate(int $orderId, int $studentId, ?int $ignoreId = null): void
    {
        $exists = Assignment::query()
            ->where('order_id', $orderId)
            ->where('student_id', $studentId)
            ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'student_id' => __('messages.assignments.duplicate'),
            ]);
        }
    }

    private function guardTutor(mixed $tutorId): void
    {
        /** @var User|null $tutor */
        $tutor = User::query()->find($tutorId);

        if ($tutor === null || ! $tutor->hasRole('teacher')) {
            throw ValidationException::withMessages([
                'tutor_id' => __('messages.assignments.tutor_not_teacher'),
            ]);
        }
    }
}
