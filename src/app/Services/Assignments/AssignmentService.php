<?php

declare(strict_types=1);

namespace App\Services\Assignments;

use App\Models\Assignment;
use App\Models\Diary;
use App\Models\DiaryReviewer;
use App\Models\Order;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Diaries\DiaryService;
use App\Services\Diaries\WeekGenerator;
use App\Services\Grades\FinalGradeService;
use App\Support\DataScope;
use App\Support\DiaryActivity;
use App\Support\TutorEligibility;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

final class AssignmentService
{
    /** @var list<string> */
    private const RELATIONS = [
        'order',
        'student.group.program.department.faculty',
        'student.program.department.faculty',
        'student.department.faculty',
        'student.faculty',
        'institution',
        'tutor',
        'diary.weeks.schoolConfirmations',
        'diary.reviewers',
    ];

    /** @var list<array<string, mixed>> */
    private array $warnings = [];

    public function __construct(
        private readonly DiaryService $diaries,
        private readonly AuditLogger $audit,
        private readonly FinalGradeService $grades,
        private readonly WeekGenerator $weeks,
    ) {}

    /**
     * Non-blocking overlap warnings produced by the last create().
     *
     * @return list<array<string, mixed>>
     */
    public function warnings(): array
    {
        return $this->warnings;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Assignment
    {
        $this->warnings = [];

        return DB::transaction(function () use ($data, $actor): Assignment {
            // Serialise concurrent creates for the same order: the duplicate
            // guard and the insert must not interleave.
            Order::query()->whereKey($data['order_id'])->lockForUpdate()->first();

            $this->guardStudent($actor, $data['student_id']);
            DataScope::assertCanViewOrder($actor, (int) $data['order_id']);
            $this->guardTutor($data['tutor_id']);
            $this->guardDuplicate((int) $data['order_id'], (int) $data['student_id']);
            $this->warnings = $this->overlapWarnings(
                (int) $data['student_id'],
                (int) $data['institution_id'],
                (string) $data['starts_on'],
                (string) $data['ends_on'],
            );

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

        if (array_key_exists('starts_on', $data) || array_key_exists('ends_on', $data)) {
            throw ValidationException::withMessages([
                'starts_on' => __('messages.assignments.dates_in_diary'),
            ]);
        }

        if (array_key_exists('student_id', $data)
            && (int) $data['student_id'] !== (int) $assignment->student_id) {
            throw ValidationException::withMessages([
                'student_id' => __('messages.assignments.student_locked'),
            ]);
        }

        if (array_key_exists('order_id', $data)) {
            DataScope::assertCanViewOrder($actor, (int) $data['order_id']);
        }

        if (array_key_exists('order_id', $data) || array_key_exists('student_id', $data)) {
            $this->guardDuplicate(
                (int) ($data['order_id'] ?? $assignment->order_id),
                (int) ($data['student_id'] ?? $assignment->student_id),
                $assignment->id,
            );
        }

        $requestedTutorId = array_key_exists('tutor_id', $data)
            ? (int) $data['tutor_id']
            : null;
        $reason = isset($data['reason']) ? (string) $data['reason'] : null;
        $confirm = (bool) ($data['confirm'] ?? false);

        $diaryId = $assignment->diary()->value('id');

        DB::transaction(function () use (
            $assignment,
            $diaryId,
            $data,
            $actor,
            $requestedTutorId,
            $reason,
            $confirm,
        ): void {
            // Assignment updates can change the diary owner chain and reviewer
            // composition. Follow the same diary-first order as every other
            // diary write, then lock the assignment row itself.
            /** @var Diary|null $diary */
            $diary = $diaryId === null
                ? null
                : Diary::query()->whereKey($diaryId)->lockForUpdate()->firstOrFail();

            /** @var Assignment $locked */
            $locked = Assignment::query()->whereKey($assignment->getKey())->lockForUpdate()->firstOrFail();

            if ($diary !== null) {
                $locked->setRelation('diary', $diary);
            }

            // Derive the old tutor from the locked assignment: another edit
            // may have changed it between the request and the transaction.
            $oldTutorId = (int) $locked->tutor_id;
            $newTutorId = $requestedTutorId ?? $oldTutorId;
            $tutorChanged = $newTutorId !== $oldTutorId;

            // Only a real tutor change needs an active teacher. An unchanged
            // (possibly blocked) tutor must not block editing other fields.
            if ($tutorChanged) {
                $this->guardTutor($newTutorId);
            }

            // Serialise order moves with create() and other updates: the
            // duplicate guard must run after the target order row is locked,
            // otherwise two concurrent PATCHes can both move a student's
            // assignments into the same order.
            if (array_key_exists('order_id', $data)) {
                $targetOrderId = (int) $data['order_id'];
                Order::query()->whereKey($targetOrderId)->lockForUpdate()->firstOrFail();
                $this->guardDuplicate(
                    $targetOrderId,
                    (int) $locked->student_id,
                    (int) $locked->getKey(),
                );
            }

            $published = $diary?->final_grade !== null;

            if ($published) {
                $otherFields = array_intersect(
                    array_keys($data),
                    ['order_id', 'student_id', 'institution_id'],
                );

                // A published diary accepts only the tutor field. The check is
                // repeated on the locked diary: publication may have committed
                // after the request was validated.
                if ($otherFields !== [] || ! $tutorChanged) {
                    throw $this->publishedAssignmentLocked();
                }
            }

            // A tutor change is a reviewer-composition write, so it uses the
            // same read gate and publication rule as the reviewer endpoints.
            if ($tutorChanged && ! $actor->can('changeTutor', $locked)) {
                throw new AuthorizationException(
                    $published
                        ? __('messages.grades.published_locked')
                        : __('messages.grades.composition_forbidden'),
                );
            }

            if (! $tutorChanged && ! $actor->can('update', $locked)) {
                throw new AuthorizationException(__('messages.assignments.out_of_scope'));
            }

            $locked->update(array_intersect_key($data, array_flip([
                'order_id',
                'institution_id',
                'tutor_id',
            ])));

            if ($tutorChanged && $diary !== null) {
                $this->syncTutorReviewer(
                    $diary,
                    $oldTutorId,
                    $newTutorId,
                    $actor,
                    $reason,
                    $confirm,
                );
            }

            $this->audit->log(
                $actor,
                'assignment.updated',
                $locked,
                [],
                $reason === null ? [] : ['reason' => $reason],
            );
        });

        return $assignment->refresh()->load(self::RELATIONS);
    }

    private function syncTutorReviewer(
        Diary $diary,
        int $oldTutorId,
        int $newTutorId,
        User $actor,
        ?string $reason,
        bool $confirm,
    ): void {
        $published = $diary->final_grade !== null;

        if ($published) {
            // The caller already re-checked the changeTutor policy on the
            // locked rows; keep the service-level guard for direct calls.
            if (! $actor->can('diaries.regrade')) {
                throw new AuthorizationException(__('messages.grades.published_locked'));
            }

            $trimmed = trim((string) $reason);

            if (mb_strlen($trimmed) < 5 || mb_strlen($trimmed) > 500) {
                throw ValidationException::withMessages([
                    'reason' => __('messages.grades.composition_reason_required'),
                ]);
            }

            if (! $confirm) {
                throw ValidationException::withMessages([
                    'confirm' => __('messages.grades.composition_confirm_required'),
                ]);
            }
        }

        /** @var DiaryReviewer|null $oldReviewer */
        $oldReviewer = $diary->reviewers()->where('user_id', $oldTutorId)->lockForUpdate()->first();
        /** @var DiaryReviewer|null $newReviewer */
        $newReviewer = $diary->reviewers()->where('user_id', $newTutorId)->lockForUpdate()->first();

        // The tutor is a derived row, not a second reviewer. If the chosen
        // teacher is already an external reviewer, converting that row would
        // either transfer an old grade or silently drop the external role.
        if ($newReviewer !== null
            && ($oldReviewer === null || (int) $newReviewer->id !== (int) $oldReviewer->id)) {
            throw ValidationException::withMessages([
                'tutor_id' => __('messages.assignments.tutor_already_reviewer'),
            ]);
        }

        if ($oldReviewer !== null) {
            $after = [];

            if ($published) {
                $after = [
                    'reason' => $reason,
                    'published' => true,
                    'source' => 'tutor_change',
                ];
            }

            $this->audit->log($actor, 'reviewer.removed', $oldReviewer, [
                'diary_id' => $diary->id,
                'user_id' => $oldTutorId,
                'role' => 'tutor',
                'grade' => $oldReviewer->grade,
            ], $after);

            $oldReviewer->delete();
        }

        if ($newReviewer === null) {
            /** @var DiaryReviewer $newReviewer */
            $newReviewer = $diary->reviewers()->create([
                'user_id' => $newTutorId,
            ]);

            $after = [
                'diary_id' => $diary->id,
                'user_id' => $newTutorId,
                'role' => 'tutor',
            ];

            if ($published) {
                $after['reason'] = $reason;
                $after['published'] = true;
                $after['source'] = 'tutor_change';
            }

            $this->audit->log($actor, 'reviewer.added', $newReviewer, [], $after);
        }

        if ($published) {
            $diary->refresh()->load('reviewers');

            if ($diary->reviewers->isNotEmpty() && ! FinalGradeService::isPending($diary)) {
                $this->grades->recalculate(
                    $diary,
                    $actor,
                    $reason ?? 'tutor_change',
                    'reviewer_composition',
                );
            }
        }
    }

    private function publishedAssignmentLocked(): HttpResponseException
    {
        return new HttpResponseException(response()->json([
            'message' => __('messages.assignments.published_locked'),
            'code' => 'published_assignment_locked',
        ], Response::HTTP_UNPROCESSABLE_ENTITY));
    }

    public function delete(Assignment $assignment, User $actor): void
    {
        $this->guardManageScope($assignment, $actor);
        $this->guardCorrections($assignment, $actor, Response::HTTP_FORBIDDEN);

        $diaryId = $assignment->diary()->value('id');

        /** @var list<string> $filePaths */
        $filePaths = DB::transaction(function () use ($assignment, $diaryId, $actor): array {
            // Deletion removes the diary with all its rows. Lock it first so a
            // concurrent publish/grade cannot commit between the guards and
            // the delete.
            /** @var Diary|null $diary */
            $diary = $diaryId === null
                ? null
                : Diary::query()->whereKey($diaryId)->lockForUpdate()->firstOrFail();

            /** @var Assignment $locked */
            $locked = Assignment::query()->whereKey($assignment->getKey())->lockForUpdate()->firstOrFail();

            if ($diary !== null) {
                $locked->setRelation('diary', $diary);
            }

            $this->guardCorrections($locked, $actor, Response::HTTP_FORBIDDEN);

            if (! $actor->can('delete', $locked)) {
                throw new AuthorizationException(__('messages.assignments.out_of_scope'));
            }

            $this->audit->log($actor, 'assignment.deleted', $locked, [
                'order_id' => $locked->order_id,
                'student_id' => $locked->student_id,
                'institution_id' => $locked->institution_id,
                'tutor_id' => $locked->tutor_id,
            ]);

            $filePaths = [];

            if ($diary !== null) {
                $diary->loadMissing('weeks');

                foreach ($diary->weeks as $week) {
                    if ($week->report_path !== null) {
                        $filePaths[] = $week->report_path;
                    }
                }

                if ($diary->school_characteristic_path !== null) {
                    $filePaths[] = $diary->school_characteristic_path;
                }

                $this->audit->log($actor, 'diary.deleted', $diary, [
                    'assignment_id' => $diary->assignment_id,
                    'starts_on' => $diary->starts_on->toDateString(),
                    'ends_on' => $diary->ends_on->toDateString(),
                ]);

                // Bypass the model deleting event: private files are removed
                // only after the transaction commits.
                Diary::query()->whereKey($diary->getKey())->delete();
            }

            $locked->delete();

            return array_values(array_unique($filePaths));
        });

        if ($filePaths !== []) {
            DB::afterCommit(static function () use ($filePaths): void {
                foreach ($filePaths as $path) {
                    Storage::disk('local')->delete($path);
                }
            });
        }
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

        $diary = $assignment->relationLoaded('diary')
            ? $assignment->diary
            : $assignment->diary()->first();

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

    /**
     * Overlaps are legal (ADR-060). They are returned as non-blocking warnings
     * so staff can see an unusual double practice without losing the write.
     *
     * @return list<array<string, mixed>>
     */
    private function overlapWarnings(
        int $studentId,
        int $institutionId,
        string $startsOn,
        string $endsOn,
    ): array {
        $overlaps = $this->overlappingDiaries($studentId, $startsOn, $endsOn);

        if ($overlaps->isEmpty()) {
            return [];
        }

        /** @var User $student */
        $student = User::query()->findOrFail($studentId);
        $weeks = $this->weeks->count($startsOn, $endsOn);

        $warnings = [];

        foreach ($overlaps as $diary) {
            $sameInstitution = (int) $diary->assignment->institution_id === $institutionId;

            $warnings[] = [
                'student_id' => $studentId,
                'student' => [
                    'id' => $student->id,
                    'full_name' => $student->full_name,
                    'iin' => $student->iin,
                ],
                'diary_id' => $diary->id,
                'institution_id' => $diary->assignment->institution_id,
                'starts_on' => $diary->starts_on->toDateString(),
                'ends_on' => $diary->ends_on->toDateString(),
                'status' => 'warning',
                'weeks' => $weeks,
                'reason' => $sameInstitution
                    ? 'overlap_same_institution'
                    : 'overlap_other_institution',
            ];
        }

        return $warnings;
    }

    /**
     * @return EloquentCollection<int, Diary>
     */
    private function overlappingDiaries(
        int $studentId,
        string $startsOn,
        string $endsOn,
        ?int $ignoreDiaryId = null,
    ): EloquentCollection {
        return Diary::query()
            ->when(
                $ignoreDiaryId !== null,
                fn ($query) => $query->whereKeyNot($ignoreDiaryId),
            )
            ->whereHas('assignment', fn ($query) => $query->where('student_id', $studentId))
            ->whereDate('starts_on', '<=', $endsOn)
            ->whereDate('ends_on', '>=', $startsOn)
            ->with('assignment:id,student_id,institution_id')
            ->get();
    }

    private function guardTutor(mixed $tutorId): void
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
                ? __('messages.assignments.tutor_not_teacher')
                : __('messages.validation.assignment.tutor_active'),
        ]);
    }
}
