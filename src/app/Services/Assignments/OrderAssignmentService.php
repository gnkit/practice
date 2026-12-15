<?php

declare(strict_types=1);

namespace App\Services\Assignments;

use App\Enums\OrderStatus;
use App\Exceptions\ApiConflictException;
use App\Models\Assignment;
use App\Models\Order;
use App\Models\OrderGroup;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Diaries\DiaryService;
use App\Support\DataScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Turns a signed order's group rows into assignments and diaries. The order
 * document already carries the student, place, tutor and section range per
 * row; this service maps those rows to the shared assignment planner and
 * writes at most 100 ready rows per transaction.
 *
 * The SPA calls create() repeatedly until `remaining` is zero. Re-running is
 * idempotent: rows created by the previous batch are `already_assigned`.
 */
final class OrderAssignmentService
{
    /** Server-side batch size for one transaction/lock. */
    public const BATCH_SIZE = 100;

    public function __construct(
        private readonly AssignmentPlanner $planner,
        private readonly DiaryService $diaries,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $options
     * @return array{students: list<array<string, mixed>>, summary: array<string, int>}
     */
    public function plan(Order $order, array $options, User $actor): array
    {
        // Scope first: an out-of-scope actor must get 403 for both draft and
        // signed orders instead of learning the signing state from a 409.
        DataScope::assertCanViewOrder($actor, (int) $order->id);
        $this->assertSigned($order);

        $rows = $this->evaluate($order, $options, $actor);

        return [
            'students' => $rows,
            'summary' => $this->summary($rows),
        ];
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{created: list<array<string, mixed>>, skipped: list<array<string, mixed>>, warnings: list<array<string, mixed>>, remaining: int, summary: array<string, int>}
     */
    public function create(Order $order, array $options, User $actor): array
    {
        $created = [];
        $skipped = [];
        $warnings = [];
        $remaining = 0;
        $weeks = 0;

        DB::transaction(function () use (
            $order,
            $options,
            $actor,
            &$created,
            &$skipped,
            &$warnings,
            &$remaining,
            &$weeks,
        ): void {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            // The request/preview already checked this, but signing state can
            // change between requests. Repeat the guard under the lock, scope
            // before signing so a foreign draft does not answer 409.
            DataScope::assertCanViewOrder($actor, (int) $locked->id);
            $this->assertSigned($locked);

            $rows = $this->evaluate($locked, $options, $actor);

            $ready = array_values(array_filter(
                $rows,
                static fn (array $row): bool => $row['status'] === 'create' || $row['status'] === 'warning',
            ));

            $batch = array_slice($ready, 0, self::BATCH_SIZE);
            $remaining = max(0, count($ready) - count($batch));

            // Same meaning in preview and apply: the practice-period length
            // over all ready rows, independent of which rows fit this batch.
            foreach ($ready as $readyRow) {
                $weeks = max($weeks, (int) $readyRow['weeks']);
            }

            /** @var list<array{actor: User|null, action: string, entity: Model, after: array<string, mixed>}> $events */
            $events = [];

            foreach ($rows as $row) {
                if ($row['status'] === 'skip') {
                    $skipped[] = $row;
                }
            }

            foreach ($batch as $row) {
                /** @var array{id: int, full_name: string, iin: string|null} $student */
                $student = $row['student'];

                /** @var Assignment $assignment */
                $assignment = Assignment::query()->create([
                    'order_id' => $locked->id,
                    'student_id' => $student['id'],
                    'institution_id' => $row['institution_id'],
                    'tutor_id' => $row['tutor_id'],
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
                    (string) $row['starts_on'],
                    (string) $row['ends_on'],
                    $actor,
                    false,
                );

                $events[] = [
                    'actor' => $actor,
                    'action' => 'diary.created',
                    'entity' => $diary,
                    'after' => [
                        'assignment_id' => $assignment->id,
                        'starts_on' => $row['starts_on'],
                        'ends_on' => $row['ends_on'],
                    ],
                ];

                $createdRow = [
                    'assignment_id' => $assignment->id,
                    'diary_id' => $diary->id,
                    'student' => $student,
                    'institution_id' => $assignment->institution_id,
                    'tutor_id' => $assignment->tutor_id,
                    'starts_on' => $row['starts_on'],
                    'ends_on' => $row['ends_on'],
                ];

                $created[] = $createdRow;

                if ($row['status'] === 'warning') {
                    $warnings[] = $row;
                }
            }

            $this->audit->logMany($events);

            if ($created !== []) {
                $this->audit->record($actor, 'order.assignments_created', Order::class, $locked->id, [], [
                    'created' => count($created),
                    'skipped' => count($skipped),
                    'warnings' => count($warnings),
                    'remaining' => $remaining,
                ]);
            }
        });

        return [
            'created' => $created,
            'skipped' => $skipped,
            'warnings' => $warnings,
            'remaining' => $remaining,
            'summary' => [
                'create' => count($created),
                'skip' => count($skipped),
                'warning' => count($warnings),
                'weeks' => $weeks,
                'remaining' => $remaining,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $options
     * @return list<array<string, mixed>>
     */
    private function evaluate(Order $order, array $options, User $actor): array
    {
        $sectionId = isset($options['section_id']) ? (int) $options['section_id'] : null;
        $groupId = isset($options['group_id']) ? (int) $options['group_id'] : null;

        if ($sectionId !== null) {
            $belongs = $order->sections()->whereKey($sectionId)->exists();

            if (! $belongs) {
                throw ValidationException::withMessages([
                    'section_id' => __('messages.orders.invalid_section'),
                ]);
            }
        }

        if ($groupId !== null) {
            /** @var OrderGroup|null $group */
            $group = OrderGroup::query()
                ->whereKey($groupId)
                ->whereHas('section', fn ($query) => $query->where('order_id', $order->id))
                ->first();

            if ($group === null || ($sectionId !== null && (int) $group->order_section_id !== $sectionId)) {
                throw ValidationException::withMessages([
                    'group_id' => __('messages.orders.invalid_group'),
                ]);
            }
        }

        $sections = $order->sections()
            ->when($sectionId !== null, fn ($query) => $query->whereKey($sectionId))
            ->when($groupId !== null, fn ($query) => $query->whereHas(
                'groups',
                fn ($groupQuery) => $groupQuery->whereKey($groupId),
            ))
            ->with(['groups.students.student'])
            ->get();

        $plans = [];

        foreach ($sections as $section) {
            $startsOn = $section->starts_on?->toDateString();
            $endsOn = $section->ends_on?->toDateString();
            $validDates = $startsOn !== null && $endsOn !== null && $startsOn <= $endsOn;

            foreach ($section->groups as $group) {
                if ($groupId !== null && (int) $group->id !== $groupId) {
                    continue;
                }

                foreach ($group->students as $row) {
                    $plans[] = [
                        'order_id' => (int) $order->id,
                        'student_id' => (int) $row->student_id,
                        // Spec 123: rows always carry a main place and a
                        // tutor; there is no dialog fallback any more.
                        'institution_id' => (int) $row->institution_id,
                        'tutor_id' => (int) $row->tutor_id,
                        'starts_on' => $validDates ? $startsOn : null,
                        'ends_on' => $validDates ? $endsOn : null,
                        'place_label' => $row->place_label,
                        'supervisor_label' => $row->supervisor_label,
                    ];
                }
            }
        }

        return $this->planner->evaluate($plans, $actor);
    }

    private function assertSigned(Order $order): void
    {
        if ($order->status !== OrderStatus::Signed) {
            throw new ApiConflictException('order_not_signed', __('messages.orders.not_signed'));
        }
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, int>
     */
    private function summary(array $rows): array
    {
        $summary = ['create' => 0, 'skip' => 0, 'warning' => 0, 'weeks' => 0];

        foreach ($rows as $row) {
            $summary[$row['status']] = ($summary[$row['status']] ?? 0) + 1;

            if ($row['status'] !== 'skip') {
                $summary['weeks'] = max($summary['weeks'], (int) $row['weeks']);
            }
        }

        return $summary;
    }
}
