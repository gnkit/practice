<?php

declare(strict_types=1);

namespace App\Services\Assignments;

use App\Exceptions\AssignmentStateException;
use App\Models\Assignment;
use App\Models\Diary;
use App\Models\DiaryReviewer;
use App\Models\Institution;
use App\Models\Order;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\TutorEligibility;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Preview-first bulk edit of an assignment's institution/tutor (122 B).
 *
 * Only real changes are applied. The underlying `AssignmentService::update`
 * treats the presence of `institution_id` on a published diary as a lock
 * violation even when the value is unchanged, so the payload is built from
 * changed fields only.
 */
final class BulkAssignmentUpdateService
{
    public function __construct(
        private readonly AssignmentService $assignments,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array{assignments: list<array<string, mixed>>, summary: array<string, int>}
     */
    public function preview(array $data, User $actor): array
    {
        $rows = $this->evaluate($data, $actor);

        $assignments = array_map(fn (array $row): array => $this->publicRow($row), $rows);

        return [
            'assignments' => $assignments,
            'summary' => $this->summary($rows),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{updated: list<array<string, mixed>>, skipped: list<array<string, mixed>>, summary: array<string, int>}
     */
    public function apply(array $data, User $actor): array
    {
        $updated = [];
        $skipped = [];
        $requestedInstitution = isset($data['institution_id']) ? (int) $data['institution_id'] : null;

        DB::transaction(function () use ($data, $actor, $requestedInstitution, &$updated, &$skipped): void {
            $rows = $this->evaluate($data, $actor);

            $changesInstitution = false;

            foreach ($rows as $row) {
                if ($row['status'] === 'ready' && isset($row['payload']['institution_id'])) {
                    $changesInstitution = true;
                    break;
                }
            }

            // Lock the target institution first, in the same order as
            // InstitutionService::delete (institution → children). Holding the
            // row lock until commit makes a concurrent delete wait instead of
            // letting the FK fail mid-batch. A row that disappeared before this
            // lock becomes a per-row `invalid` skip.
            $lockedInstitution = $changesInstitution && $requestedInstitution !== null
                ? Institution::query()->whereKey($requestedInstitution)->lockForUpdate()->first()
                : null;

            // Rows are already ordered by (order_id, id). Lock the distinct
            // orders in the same ascending order before touching any row, so
            // a concurrent batch cannot hold one order and wait for another.
            /** @var list<int> $orderIds */
            $orderIds = [];

            foreach ($rows as $row) {
                // Lock only orders that are actually going to be written.
                // A foreign/skipped row must not let the actor lock orders
                // outside their scope.
                if ($row['status'] === 'ready' && $row['assignment'] instanceof Assignment) {
                    $orderIds[] = (int) $row['assignment']->order_id;
                }
            }

            $orderIds = array_values(array_unique($orderIds));
            sort($orderIds);

            if ($orderIds !== []) {
                Order::query()->whereIn('id', $orderIds)->orderBy('id')->lockForUpdate()->get();
            }

            if ($changesInstitution && $lockedInstitution === null) {
                foreach ($rows as &$row) {
                    if ($row['status'] === 'ready' && isset($row['payload']['institution_id'])) {
                        $row['status'] = 'skipped';
                        $row['code'] = 'invalid';
                    }
                }
                unset($row);
            }

            foreach ($rows as $row) {
                if ($row['status'] !== 'ready' || ! $row['assignment'] instanceof Assignment) {
                    $skipped[] = $this->publicRow($row);

                    continue;
                }

                try {
                    // The service returns the refreshed row; using the model
                    // loaded by evaluate() would report the old institution/
                    // tutor in `data.updated`.
                    $row['assignment'] = $this->assignments->update(
                        $row['assignment'],
                        $row['payload'],
                        $actor,
                    );
                    $updated[] = ['status' => 'updated'] + $this->publicRow($row);
                } catch (ModelNotFoundException) {
                    $skipped[] = $this->failedRow($row, 'not_found');
                } catch (AssignmentStateException $exception) {
                    $skipped[] = $this->failedRow($row, $this->mapStateCode($exception->errorCode));
                } catch (ValidationException $exception) {
                    $skipped[] = $this->failedRow($row, $this->mapValidationCode($exception));
                } catch (AuthorizationException) {
                    $skipped[] = $this->failedRow($row, 'out_of_scope');
                }
            }

            if ($updated !== []) {
                $this->audit->record($actor, 'assignment.bulk_updated', Assignment::class, null, [], [
                    'updated' => count($updated),
                    'skipped' => count($skipped),
                ]);
            }
        });

        return [
            'updated' => $updated,
            'skipped' => $skipped,
            'summary' => [
                'updated' => count($updated),
                'skipped' => count($skipped),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array<string, mixed>>
     */
    private function evaluate(array $data, User $actor): array
    {
        // Sort ids by (order_id, id) and lock the distinct orders first:
        // AssignmentService::update() locks the order row before the
        // assignment/diary, so a batch spanning several orders must acquire
        // the order locks in the same ascending order.
        /** @var list<int> $ids */
        $ids = array_values(array_map('intval', $data['ids']));

        /** @var array<int, Assignment> $assignments */
        $assignments = Assignment::query()
            ->with([
                'diary.reviewers',
                'student.group.program.department.faculty',
                'student.program.department.faculty',
                'student.department.faculty',
                'student.faculty',
                'order',
                'tutor',
                'institution',
            ])
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id')
            ->all();

        usort($ids, static fn (int $a, int $b): int => [
            isset($assignments[$a]) ? (int) $assignments[$a]->order_id : PHP_INT_MAX,
            $a,
        ] <=> [
            isset($assignments[$b]) ? (int) $assignments[$b]->order_id : PHP_INT_MAX,
            $b,
        ]);

        $requestedInstitution = isset($data['institution_id']) ? (int) $data['institution_id'] : null;
        $requestedTutor = isset($data['tutor_id']) ? (int) $data['tutor_id'] : null;
        $reason = isset($data['reason']) ? trim((string) $data['reason']) : null;
        $confirm = (bool) ($data['confirm'] ?? false);

        // Re-checked per row: the request `exists` rule can go stale between
        // validation and apply, and one deleted institution must not roll back
        // the whole batch with an FK error.
        $institutionExists = $requestedInstitution === null
            || Institution::query()->whereKey($requestedInstitution)->exists();

        /** @var User|null $targetTutor */
        $targetTutor = $requestedTutor === null
            ? null
            : User::query()->find($requestedTutor);

        $rows = [];

        foreach ($ids as $id) {
            $assignment = $assignments[$id] ?? null;

            if ($assignment === null) {
                $rows[] = $this->row($id, null, 'skipped', 'not_found');

                continue;
            }

            if (! $actor->can('update', $assignment)) {
                $rows[] = $this->row($id, $assignment, 'skipped', 'out_of_scope', hideStudent: true);

                continue;
            }

            $diary = $assignment->diary;
            $published = $diary !== null && $diary->final_grade !== null;

            $institutionChanged = $requestedInstitution !== null
                && $requestedInstitution !== (int) $assignment->institution_id;
            $tutorChanged = $requestedTutor !== null
                && $requestedTutor !== (int) $assignment->tutor_id;

            if (! $institutionChanged && ! $tutorChanged) {
                $rows[] = $this->row($id, $assignment, 'skipped', 'noop');

                continue;
            }

            if ($institutionChanged && $published) {
                $rows[] = $this->row($id, $assignment, 'skipped', 'published_locked');

                continue;
            }

            if ($institutionChanged && ! $institutionExists) {
                $rows[] = $this->row($id, $assignment, 'skipped', 'invalid');

                continue;
            }

            if ($tutorChanged) {
                if (! $actor->can('changeTutor', $assignment)) {
                    $code = $published && ! $actor->can('diaries.regrade')
                        ? 'published_locked'
                        : 'out_of_scope';

                    $rows[] = $this->row($id, $assignment, 'skipped', $code);

                    continue;
                }

                if ($targetTutor === null || TutorEligibility::reason($targetTutor) !== null) {
                    $rows[] = $this->row($id, $assignment, 'skipped', 'tutor_not_active');

                    continue;
                }

                if ($diary instanceof Diary
                    && $diary->reviewers->contains(
                        static fn (DiaryReviewer $reviewer): bool => (int) $reviewer->user_id === $requestedTutor,
                    )) {
                    $rows[] = $this->row($id, $assignment, 'skipped', 'tutor_already_reviewer');

                    continue;
                }

                if ($published) {
                    if ($reason === null || mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
                        $rows[] = $this->row($id, $assignment, 'skipped', 'reason_required');

                        continue;
                    }

                    if (! $confirm) {
                        $rows[] = $this->row($id, $assignment, 'skipped', 'confirm_required');

                        continue;
                    }
                }
            }

            $payload = [];

            if ($institutionChanged) {
                $payload['institution_id'] = $requestedInstitution;
            }

            if ($tutorChanged) {
                $payload['tutor_id'] = $requestedTutor;

                if ($reason !== null) {
                    $payload['reason'] = $reason;
                }

                if ($confirm) {
                    $payload['confirm'] = true;
                }
            }

            $rows[] = $this->row($id, $assignment, 'ready', null, payload: $payload);
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function row(
        int $id,
        ?Assignment $assignment,
        string $status,
        ?string $code,
        ?string $studentName = null,
        array $payload = [],
        bool $hideStudent = false,
    ): array {
        return [
            'id' => $id,
            'assignment' => $assignment,
            'payload' => $payload,
            'status' => $status,
            'code' => $code,
            'student_name' => $hideStudent
                ? null
                : ($studentName ?? $assignment?->student?->full_name),
        ];
    }

    /**
     * A row that was `ready` in evaluate() but failed inside the service call.
     * The catch reuses publicRow() so out_of_scope keeps its hidden shape, but
     * the status must become `skipped` — the evaluated row still says `ready`.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function failedRow(array $row, string $code): array
    {
        $failed = $this->publicRow(['code' => $code] + $row);
        $failed['status'] = 'skipped';

        return $failed;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function publicRow(array $row): array
    {
        $hidden = in_array($row['code'], ['not_found', 'out_of_scope'], true);

        if ($hidden) {
            return [
                'id' => $row['id'],
                'student_id' => null,
                'student_name' => null,
                'order_id' => null,
                'order_number' => null,
                'institution_id' => null,
                'tutor_id' => null,
                'starts_on' => null,
                'ends_on' => null,
                'published' => false,
                'status' => $row['status'],
                'code' => $row['code'],
                'message' => $this->message($row['code']),
            ];
        }

        /** @var Assignment|null $assignment */
        $assignment = $row['assignment'];
        $diary = $assignment?->diary;

        return [
            'id' => $row['id'],
            'student_id' => $assignment?->student_id,
            'student_name' => $row['student_name'],
            'order_id' => $assignment?->order_id,
            'order_number' => $assignment?->order?->number,
            'institution_id' => $assignment?->institution_id,
            'tutor_id' => $assignment?->tutor_id,
            'starts_on' => $diary?->starts_on->toDateString(),
            'ends_on' => $diary?->ends_on->toDateString(),
            'published' => $diary !== null && $diary->final_grade !== null,
            'status' => $row['status'],
            'code' => $row['code'],
            'message' => $this->message($row['code']),
        ];
    }

    private function message(?string $code): ?string
    {
        $message = match ($code) {
            'not_found' => __('messages.assignments.bulk_update.not_found'),
            'out_of_scope' => __('messages.assignments.bulk_update.out_of_scope'),
            'published_locked' => __('messages.assignments.bulk_update.published_locked'),
            'tutor_not_active' => __('messages.assignments.bulk_update.tutor_not_active'),
            'tutor_already_reviewer' => __('messages.assignments.bulk_update.tutor_already_reviewer'),
            'reason_required' => __('messages.assignments.bulk_update.reason_required'),
            'confirm_required' => __('messages.assignments.bulk_update.confirm_required'),
            'noop' => __('messages.assignments.bulk_update.noop'),
            'invalid' => __('messages.assignments.bulk_update.invalid'),
            'assignment_locked' => __('messages.assignments.bulk_update.assignment_locked'),
            default => null,
        };

        return is_string($message) ? $message : null;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, int>
     */
    private function summary(array $rows): array
    {
        $summary = ['ready' => 0, 'skipped' => 0];

        foreach ($rows as $row) {
            $summary[$row['status']] = ($summary[$row['status']] ?? 0) + 1;
        }

        return $summary;
    }

    private function mapStateCode(string $code): string
    {
        return $code === 'published_assignment_locked' ? 'published_locked' : $code;
    }

    private function mapValidationCode(ValidationException $exception): string
    {
        $errors = $exception->errors();

        if (isset($errors['reason'])) {
            return 'reason_required';
        }

        if (isset($errors['confirm'])) {
            return 'confirm_required';
        }

        if (isset($errors['tutor_id'])) {
            return in_array(
                __('messages.assignments.tutor_already_reviewer'),
                $errors['tutor_id'],
                true,
            ) ? 'tutor_already_reviewer' : 'tutor_not_active';
        }

        return 'invalid';
    }
}
