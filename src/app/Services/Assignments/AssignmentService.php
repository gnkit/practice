<?php

declare(strict_types=1);

namespace App\Services\Assignments;

use App\Exceptions\AssignmentOverlapException;
use App\Models\Assignment;
use App\Models\Group;
use App\Models\Order;
use App\Models\Program;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

final class AssignmentService
{
    /** @var list<string> */
    private const RELATIONS = [
        'order',
        'student',
        'practiceType',
        'group',
        'institution',
        'reviewers.user',
    ];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Assignment
    {
        $this->guardOverlap($data);
        $this->guardStudent($data['student_id']);

        /** @var Order $order */
        $order = Order::query()->findOrFail($data['order_id']);

        /** @var Assignment $assignment */
        $assignment = Assignment::query()->create($this->payload($data, $order, $actor));
        $this->syncReviewers($assignment, $data['reviewers'] ?? []);

        $this->audit->log($actor, 'assignment.created', $assignment, [], [
            'student_id' => $assignment->student_id,
            'order_id' => $assignment->order_id,
        ]);

        return $assignment->load(self::RELATIONS);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Assignment $assignment, array $data, User $actor): Assignment
    {
        $merged = array_merge($assignment->only([
            'student_id',
            'starts_on',
            'ends_on',
            'institution_id',
        ]), $data);

        $merged['starts_on'] = $data['starts_on'] ?? $assignment->starts_on->toDateString();
        $merged['ends_on'] = $data['ends_on'] ?? $assignment->ends_on->toDateString();

        $this->guardOverlap($merged, $assignment->id);

        if (array_key_exists('student_id', $data)) {
            $this->guardStudent($data['student_id']);
        }

        /** @var Order $order */
        $order = array_key_exists('order_id', $data)
            ? Order::query()->findOrFail($data['order_id'])
            : $assignment->order;

        $assignment->update($this->payload($data, $order, $actor, $assignment));

        if (array_key_exists('reviewers', $data)) {
            $this->syncReviewers($assignment, $data['reviewers'] ?? []);
        }

        $this->audit->log($actor, 'assignment.updated', $assignment);

        return $assignment->refresh()->load(self::RELATIONS);
    }

    public function cancel(Assignment $assignment, User $actor): Assignment
    {
        $assignment->update(['status' => Assignment::STATUS_CANCELLED]);

        $this->audit->log($actor, 'assignment.cancelled', $assignment);

        return $assignment->refresh()->load(self::RELATIONS);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function payload(array $data, Order $order, User $actor, ?Assignment $existing = null): array
    {
        $payload = $data;
        unset($payload['confirm_overlap'], $payload['reviewers']);

        $payload['created_by'] = $existing->created_by ?? $actor->id;

        if (! $existing) {
            $payload['status'] = Assignment::STATUS_ACTIVE;
        }

        $programId = $payload['program_id'] ?? $existing?->program_id;
        if ($programId !== null) {
            /** @var Program|null $program */
            $program = Program::query()->find($programId);
            $payload['program_id'] = $program?->id;
            $payload['program_code'] = $program?->code;
            $payload['program_name'] = $program?->name_ru;
        }

        $groupId = $payload['group_id'] ?? $existing?->group_id;
        if ($groupId !== null) {
            /** @var Group|null $group */
            $group = Group::query()->find($groupId);
            $payload['group_id'] = $group?->id;
            $payload['group_name'] = $group?->code;
        }

        $endsOn = $payload['ends_on'] ?? $existing?->ends_on?->toDateString();
        if (($payload['submission_deadline'] ?? null) === null && $endsOn !== null) {
            $payload['submission_deadline'] = Carbon::parse($endsOn)->addDays(7)->toDateString();
        }

        // Keep the order's default dates as a fallback only.
        unset($payload['order_id']);
        $payload['order_id'] = $order->id;

        return $payload;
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
     * @param  array<string, mixed>  $data
     */
    private function guardOverlap(array $data, ?int $ignoreId = null): void
    {
        $startsOn = Carbon::parse((string) $data['starts_on'])->startOfDay();
        $endsOn = Carbon::parse((string) $data['ends_on'])->startOfDay();
        $institutionId = $data['institution_id'] ?? null;
        $confirmed = (bool) ($data['confirm_overlap'] ?? false);
        $studentId = $data['student_id'] ?? null;

        if ($studentId === null) {
            return;
        }

        $conflicts = Assignment::query()
            ->where('student_id', $studentId)
            ->where('status', '!=', Assignment::STATUS_CANCELLED)
            ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
            ->whereDate('starts_on', '<=', $endsOn)
            ->whereDate('ends_on', '>=', $startsOn)
            ->with(['order', 'institution'])
            ->get();

        $duplicates = [];
        $samePlace = [];
        $otherPlace = [];

        foreach ($conflicts as $conflict) {
            $institution = $conflict->institution;

            $row = [
                'id' => $conflict->id,
                'order_number' => $conflict->order->number,
                'institution' => $institution !== null ? $institution->name : $conflict->place_name,
                'starts_on' => $conflict->starts_on->toDateString(),
                'ends_on' => $conflict->ends_on->toDateString(),
            ];

            $sameInstitution = $conflict->institution_id === $institutionId;

            if ($sameInstitution
                && $conflict->starts_on->isSameDay($startsOn)
                && $conflict->ends_on->isSameDay($endsOn)) {
                $duplicates[] = $row;

                continue;
            }

            if ($sameInstitution) {
                $samePlace[] = $row;

                continue;
            }

            $otherPlace[] = $row;
        }

        if ($duplicates !== []) {
            throw new AssignmentOverlapException(
                $duplicates,
                'duplicate_assignment',
                'Такое назначение уже существует.',
            );
        }

        if ($samePlace !== []) {
            throw new AssignmentOverlapException(
                $samePlace,
                'assignment_overlap',
                'У студента уже есть практика в этой организации на эти даты.',
            );
        }

        if ($otherPlace !== [] && ! $confirmed) {
            throw new AssignmentOverlapException(
                $otherPlace,
                'overlap_warning',
                'У студента есть практика в другой организации на эти даты. Подтвердите назначение.',
            );
        }
    }

    /**
     * @param  list<array{user_id: int, label: string}>  $reviewers
     */
    private function syncReviewers(Assignment $assignment, array $reviewers): void
    {
        $keep = [];

        foreach ($reviewers as $reviewer) {
            $user = User::query()->find($reviewer['user_id']);

            if ($user === null) {
                continue;
            }

            $assignment->reviewers()->updateOrCreate(
                ['user_id' => $user->id],
                [
                    'label' => $reviewer['label'],
                    'reviewer_name' => $user->fullName() !== '' ? $user->fullName() : (string) $user->name,
                    'reviewer_position' => $user->position,
                    'reviewer_degree' => $user->academic_degree,
                    'reviewer_organization' => $user->organization_name,
                    'status' => 'pending',
                ],
            );

            $keep[] = $user->id;
        }

        $assignment->reviewers()->whereNotIn('user_id', $keep)->delete();
    }
}
