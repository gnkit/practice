<?php

declare(strict_types=1);

namespace App\Services\Orders;

use App\Enums\OrderStatus;
use App\Enums\UserStatus;
use App\Exceptions\ApiConflictException;
use App\Models\Group;
use App\Models\Institution;
use App\Models\Order;
use App\Models\OrderGroup;
use App\Models\OrderGroupStudent;
use App\Models\OrderSection;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Owns order sections, group tables and student rows.
 *
 * Every public write locks the order row, re-checks the draft state and
 * writes the audit entry in the same transaction.
 */
final class OrderCompositionService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data */
    public function addSection(Order $order, array $data, User $actor): OrderSection
    {
        return DB::transaction(function () use ($order, $data, $actor): OrderSection {
            $locked = $this->lockDraft($order);
            $data['sort_order'] = (int) $locked->sections()->max('sort_order') + 1;

            $section = $locked->sections()->create($data);

            $this->audit->log($actor, 'order.section.created', $section, [], [
                'order_id' => $locked->id,
                'number_label' => $section->number_label,
            ]);

            return $section->refresh();
        });
    }

    /** @param array<string, mixed> $data */
    public function updateSection(Order $order, OrderSection $section, array $data, User $actor): OrderSection
    {
        return DB::transaction(function () use ($order, $section, $data, $actor): OrderSection {
            $locked = $this->lockDraft($order);
            $current = $this->sectionOf($locked, $section);

            $before = $current->only(['number_label', 'body', 'starts_on', 'ends_on']);
            $current->update($data);
            $current->refresh();

            $this->assertSectionDates($current);

            $this->audit->log($actor, 'order.section.updated', $current, $before, $current->only([
                'number_label', 'body', 'starts_on', 'ends_on',
            ]));

            return $current;
        });
    }

    public function deleteSection(Order $order, OrderSection $section, User $actor): void
    {
        DB::transaction(function () use ($order, $section, $actor): void {
            $locked = $this->lockDraft($order);
            $current = $this->sectionOf($locked, $section);

            $before = $current->only(['number_label']);
            $current->delete();

            $this->audit->log($actor, 'order.section.deleted', $current, $before, [
                'order_id' => $locked->id,
            ]);
        });
    }

    /** @param list<int> $ids */
    public function reorderSections(Order $order, array $ids, User $actor): void
    {
        DB::transaction(function () use ($order, $ids, $actor): void {
            $locked = $this->lockDraft($order);
            $existing = array_values($locked->sections()->pluck('id')->map(fn ($id): int => (int) $id)->all());
            $this->applyOrder($existing, $ids);

            foreach (array_values($ids) as $index => $id) {
                OrderSection::query()->whereKey($id)->update(['sort_order' => $index + 1]);
            }

            $this->audit->log($actor, 'order.section.reordered', $locked, [], ['ids' => $ids]);
        });
    }

    /** @param array<string, mixed> $data */
    public function addGroup(Order $order, OrderSection $section, array $data, User $actor): OrderGroup
    {
        return DB::transaction(function () use ($order, $section, $data, $actor): OrderGroup {
            $locked = $this->lockDraft($order);
            $current = $this->sectionOf($locked, $section);

            // A group may only live in a dated section (spec 121): check the
            // prospective state, so the first group is rejected too — not
            // just later ones via assertSectionDates' groups()->exists().
            if ($current->starts_on === null || $current->ends_on === null) {
                throw ValidationException::withMessages([
                    'starts_on' => __('messages.orders.section_dates_required'),
                ]);
            }

            /** @var list<array<string, mixed>> $blocks */
            $blocks = isset($data['blocks']) && is_array($data['blocks']) ? $data['blocks'] : [];
            $this->assertBlocksAreDisjoint($blocks);

            // Spec 124: the whole order, not just the new group, must not
            // already contain these students.
            /** @var list<int> $blockStudentIds */
            $blockStudentIds = [];

            foreach ($blocks as $block) {
                foreach ((array) ($block['student_ids'] ?? []) as $studentId) {
                    $blockStudentIds[] = (int) $studentId;
                }
            }

            $this->assertStudentsNotInOrder($locked, $blockStudentIds, 'blocks');

            /** @var Group $group */
            $group = Group::query()->with('program')->findOrFail((int) $data['group_id']);
            $data['sort_order'] = (int) $current->groups()->max('sort_order') + 1;
            $data['group_label'] = $this->groupLabel($group, $data['group_label'] ?? null);
            $data['program_label_kk'] = $this->programLabel($group, 'kk');
            $data['program_label_ru'] = $this->programLabel($group, 'ru');

            unset($data['blocks']);

            $row = $current->groups()->create($data);

            $this->audit->log($actor, 'order.group.created', $row, [], [
                'order_id' => $locked->id,
                'group_id' => $row->group_id,
            ]);

            foreach ($blocks as $block) {
                /** @var list<int> $blockStudentIds */
                $blockStudentIds = array_values(array_map('intval', (array) ($block['student_ids'] ?? [])));
                $this->attachStudents($locked, $row, $blockStudentIds, [
                    'institution_id' => (int) ($block['institution_id'] ?? 0),
                    'place_label' => (string) ($block['place_label'] ?? ''),
                    'tutor_id' => (int) ($block['tutor_id'] ?? 0),
                    'supervisor_label' => (string) ($block['supervisor_label'] ?? ''),
                ], $actor);
            }

            return $row->refresh();
        });
    }

    /** @param array<string, mixed> $data */
    public function updateGroup(
        Order $order,
        OrderSection $section,
        OrderGroup $group,
        array $data,
        User $actor,
    ): OrderGroup {
        return DB::transaction(function () use ($order, $section, $group, $data, $actor): OrderGroup {
            $locked = $this->lockDraft($order);
            $currentSection = $this->sectionOf($locked, $section);
            $current = $this->groupOf($currentSection, $group);

            $before = $current->only(['group_label']);
            $current->update($data);
            $current->refresh();

            $this->audit->log($actor, 'order.group.updated', $current, $before, $current->only(['group_label']));

            return $current;
        });
    }

    public function deleteGroup(Order $order, OrderSection $section, OrderGroup $group, User $actor): void
    {
        DB::transaction(function () use ($order, $section, $group, $actor): void {
            $locked = $this->lockDraft($order);
            $currentSection = $this->sectionOf($locked, $section);
            $current = $this->groupOf($currentSection, $group);

            $before = $current->only(['group_label', 'group_id']);
            $current->delete();

            $this->audit->log($actor, 'order.group.deleted', $current, $before, [
                'order_id' => $locked->id,
            ]);
        });
    }

    /** @param list<int> $ids */
    public function reorderGroups(Order $order, OrderSection $section, array $ids, User $actor): void
    {
        DB::transaction(function () use ($order, $section, $ids, $actor): void {
            $locked = $this->lockDraft($order);
            $current = $this->sectionOf($locked, $section);
            $existing = array_values($current->groups()->pluck('id')->map(fn ($id): int => (int) $id)->all());
            $this->applyOrder($existing, $ids);

            foreach (array_values($ids) as $index => $id) {
                OrderGroup::query()->whereKey($id)->update(['sort_order' => $index + 1]);
            }

            $this->audit->log($actor, 'order.group.reordered', $current, [], ['ids' => $ids]);
        });
    }

    /** @param array<string, mixed> $data */
    public function addStudent(
        Order $order,
        OrderGroup $group,
        array $data,
        User $actor,
    ): OrderGroupStudent {
        return DB::transaction(function () use ($order, $group, $data, $actor): OrderGroupStudent {
            $locked = $this->lockDraft($order);
            $current = $this->groupOfOrder($locked, $group);

            $this->assertStudent($data);
            $this->assertInstitution($data);
            $this->assertTutor($data);

            if ($current->students()->where('student_id', $data['student_id'])->exists()) {
                throw ValidationException::withMessages([
                    'student_id' => __('messages.orders.students_already_in_group'),
                ]);
            }

            $this->assertStudentsNotInOrder(
                $locked,
                [(int) $data['student_id']],
                'student_id',
                $current,
            );

            $data['row_no'] = $this->nextRowNo($current);

            /** @var OrderGroupStudent $row */
            $row = $current->students()->create($data);

            $this->audit->log($actor, 'order.student.added', $row, [], [
                'order_id' => $locked->id,
                'group_id' => $current->id,
                'student_id' => $row->student_id,
            ]);

            return $row->refresh();
        });
    }

    /**
     * @param  array{student_ids: list<int>, institution_id: int, place_label: string, tutor_id: int, supervisor_label: string}  $data
     * @return Collection<int, OrderGroupStudent>
     */
    public function bulkAddStudents(Order $order, OrderGroup $group, array $data, User $actor): Collection
    {
        return DB::transaction(function () use ($order, $group, $data, $actor): Collection {
            $locked = $this->lockDraft($order);
            $current = $this->groupOfOrder($locked, $group);

            /** @var list<int> $studentIds */
            $studentIds = array_values(array_unique(array_map('intval', $data['student_ids'])));

            $this->attachStudents($locked, $current, $studentIds, $data, $actor);

            return $current->students()
                ->whereIn('student_id', $studentIds)
                ->with(['student', 'tutor'])
                ->get();
        });
    }

    /**
     * Appends one or more blocks to an existing group in one transaction.
     * Used by the group card when only part of the roster was entered
     * initially: the remaining students can be added later without creating
     * a second order group.
     *
     * @param  list<array<string, mixed>>  $blocks
     * @return Collection<int, OrderGroupStudent>
     */
    public function bulkAddStudentBlocks(
        Order $order,
        OrderGroup $group,
        array $blocks,
        User $actor,
    ): Collection {
        return DB::transaction(function () use ($order, $group, $blocks, $actor): Collection {
            $locked = $this->lockDraft($order);
            $current = $this->groupOfOrder($locked, $group);

            $this->assertBlocksAreDisjoint($blocks);

            /** @var list<int> $allStudentIds */
            $allStudentIds = [];

            foreach ($blocks as $block) {
                foreach ((array) ($block['student_ids'] ?? []) as $studentId) {
                    $allStudentIds[] = (int) $studentId;
                }
            }

            $allStudentIds = array_values(array_unique($allStudentIds));
            $this->assertStudentsNotInOrder($locked, $allStudentIds, 'blocks', $current);

            foreach ($blocks as $block) {
                $this->attachStudents($locked, $current, array_values(array_map(
                    'intval',
                    (array) ($block['student_ids'] ?? []),
                )), [
                    'institution_id' => (int) ($block['institution_id'] ?? 0),
                    'place_label' => (string) ($block['place_label'] ?? ''),
                    'tutor_id' => (int) ($block['tutor_id'] ?? 0),
                    'supervisor_label' => (string) ($block['supervisor_label'] ?? ''),
                ], $actor);
            }

            return $current->students()
                ->whereIn('student_id', $allStudentIds)
                ->with(['student', 'tutor'])
                ->get();
        });
    }

    /**
     * @param  list<int>  $studentIds
     * @param  array{institution_id: int, place_label: string, tutor_id: int, supervisor_label: string}  $data
     */
    private function attachStudents(
        Order $order,
        OrderGroup $group,
        array $studentIds,
        array $data,
        User $actor,
    ): void {
        $studentIds = array_values(array_unique($studentIds));
        $existing = $group->students()->whereIn('student_id', $studentIds)->pluck('student_id')->all();

        if ($existing !== []) {
            throw ValidationException::withMessages([
                'student_ids' => __('messages.orders.students_already_in_group'),
            ]);
        }

        $this->assertStudentsNotInOrder($order, $studentIds, 'student_ids', $group);

        $students = User::query()
            ->whereIn('id', $studentIds)
            ->where('status', UserStatus::Active)
            ->whereHas('roles', fn ($query) => $query->where('name', 'student'))
            ->count();

        if ($students !== count($studentIds)) {
            throw ValidationException::withMessages([
                'student_ids' => __('messages.orders.invalid_students'),
            ]);
        }

        $this->assertInstitution($data);
        $this->assertTutor($data);

        $next = $this->nextRowNo($group);
        $now = now();
        $rows = [];

        foreach ($studentIds as $index => $studentId) {
            $rows[] = [
                'order_group_id' => $group->id,
                'row_no' => $next + $index,
                'student_id' => $studentId,
                'institution_id' => (int) $data['institution_id'],
                'place_label' => $data['place_label'],
                'tutor_id' => (int) $data['tutor_id'],
                'supervisor_label' => $data['supervisor_label'],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            OrderGroupStudent::query()->insert($chunk);
        }

        $this->audit->log($actor, 'order.students.bulked', $group, [], [
            'order_id' => $order->id,
            'group_id' => $group->id,
            'count' => count($rows),
        ]);
    }

    /** @param array<string, mixed> $data */
    public function updateStudent(
        Order $order,
        OrderGroup $group,
        OrderGroupStudent $student,
        array $data,
        User $actor,
    ): OrderGroupStudent {
        return DB::transaction(function () use ($order, $group, $student, $data, $actor): OrderGroupStudent {
            $locked = $this->lockDraft($order);
            $current = $this->groupOfOrder($locked, $group);
            $row = $this->studentOf($current, $student);

            if (array_key_exists('institution_id', $data)) {
                $this->assertInstitution($data);
            }

            if (array_key_exists('tutor_id', $data)) {
                $this->assertTutor($data);
            }

            $before = $row->only(['institution_id', 'place_label', 'tutor_id', 'supervisor_label']);
            $row->update($data);
            $row->refresh();

            $this->audit->log($actor, 'order.student.updated', $row, $before, $row->only([
                'institution_id', 'place_label', 'tutor_id', 'supervisor_label',
            ]));

            return $row;
        });
    }

    public function deleteStudent(
        Order $order,
        OrderGroup $group,
        OrderGroupStudent $student,
        User $actor,
    ): void {
        DB::transaction(function () use ($order, $group, $student, $actor): void {
            $locked = $this->lockDraft($order);
            $current = $this->groupOfOrder($locked, $group);
            $row = $this->studentOf($current, $student);

            $before = $row->only(['student_id', 'place_label', 'supervisor_label']);
            $row->delete();

            foreach ($current->students()->get() as $index => $remaining) {
                $target = $index + 1;

                if ($remaining->row_no !== $target) {
                    $remaining->update(['row_no' => $target]);
                }
            }

            $this->audit->log($actor, 'order.student.removed', $row, $before, [
                'order_id' => $locked->id,
                'group_id' => $current->id,
            ]);
        });
    }

    private function lockDraft(Order $order): Order
    {
        /** @var Order $locked */
        $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

        if ($locked->status !== OrderStatus::Draft) {
            throw new ApiConflictException('order_not_draft', __('messages.orders.not_draft'));
        }

        return $locked;
    }

    private function sectionOf(Order $order, OrderSection $section): OrderSection
    {
        if ((int) $section->order_id !== (int) $order->id) {
            throw new ApiConflictException('order_section_mismatch', __('messages.orders.invalid_section'));
        }

        return $section->refresh();
    }

    private function groupOf(OrderSection $section, OrderGroup $group): OrderGroup
    {
        if ((int) $group->order_section_id !== (int) $section->id) {
            throw new ApiConflictException('order_group_mismatch', __('messages.orders.invalid_group'));
        }

        return $group->refresh();
    }

    private function groupOfOrder(Order $order, OrderGroup $group): OrderGroup
    {
        $group->loadMissing('section');

        if ((int) $group->section->order_id !== (int) $order->id) {
            throw new ApiConflictException('order_group_mismatch', __('messages.orders.invalid_group'));
        }

        return $group->refresh();
    }

    private function studentOf(OrderGroup $group, OrderGroupStudent $student): OrderGroupStudent
    {
        if ((int) $student->order_group_id !== (int) $group->id) {
            throw new ApiConflictException('order_student_mismatch', __('messages.orders.invalid_student'));
        }

        return $student->refresh();
    }

    private function assertSectionDates(OrderSection $section): void
    {
        if ($section->starts_on !== null && $section->ends_on !== null
            && $section->ends_on->lt($section->starts_on)) {
            throw ValidationException::withMessages([
                'ends_on' => __('messages.validation.order.period_reversed'),
            ]);
        }

        if ($section->groups()->exists() && ($section->starts_on === null || $section->ends_on === null)) {
            throw ValidationException::withMessages([
                'starts_on' => __('messages.orders.section_dates_required'),
            ]);
        }

        if ($section->body === null && ! $section->groups()->exists()) {
            throw ValidationException::withMessages([
                'body' => __('messages.orders.section_body_required'),
            ]);
        }
    }

    /** @param array<string, mixed> $data */
    private function assertStudent(array $data): void
    {
        $student = User::query()->find($data['student_id'] ?? 0);

        if (! $student instanceof User
            || $student->status !== UserStatus::Active
            || ! $student->hasRole('student')) {
            throw ValidationException::withMessages([
                'student_id' => __('messages.orders.invalid_student'),
            ]);
        }
    }

    /**
     * Blocks of one group creation must distribute disjoint students:
     * a student is placed by exactly one block (place + tutor pair).
     *
     * @param  list<array<string, mixed>>  $blocks
     */
    private function assertBlocksAreDisjoint(array $blocks): void
    {
        $seen = [];

        foreach ($blocks as $index => $block) {
            $studentIds = isset($block['student_ids']) && is_array($block['student_ids'])
                ? array_map('intval', $block['student_ids'])
                : [];

            foreach ($studentIds as $studentId) {
                if (isset($seen[$studentId])) {
                    throw ValidationException::withMessages([
                        'blocks' => __('messages.orders.blocks_overlap'),
                    ]);
                }

                $seen[$studentId] = true;
            }

            $extras = isset($block['extra_institution_ids']) && is_array($block['extra_institution_ids'])
                ? array_map('intval', $block['extra_institution_ids'])
                : [];

            if (isset($block['institution_id']) && in_array((int) $block['institution_id'], $extras, true)) {
                throw ValidationException::withMessages([
                    "blocks.{$index}.extra_institution_ids" => __('messages.orders.extra_place_duplicate'),
                ]);
            }
        }
    }

    /**
     * Spec 124: a student appears at most once in an order — in any
     * section or group. The current group is excluded because same-group
     * duplicates are reported by a more specific message before this
     * check. Cross-order overlaps are not blocked here (ADR-079): they
     * stay `student_busy` warnings.
     *
     * @param  list<int>  $studentIds
     */
    private function assertStudentsNotInOrder(
        Order $order,
        array $studentIds,
        string $field,
        ?OrderGroup $ignoreGroup = null,
    ): void {
        if ($studentIds === []) {
            return;
        }

        $query = OrderGroupStudent::query()
            ->whereIn('student_id', $studentIds)
            ->whereHas('group.section', fn ($query) => $query->where('order_id', $order->id));

        if ($ignoreGroup !== null) {
            $query->where('order_group_id', '!=', $ignoreGroup->id);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                $field => __('messages.orders.students_already_in_order'),
            ]);
        }
    }

    /** @param array<string, mixed> $data */
    private function assertInstitution(array $data): void
    {
        $institution = isset($data['institution_id'])
            ? Institution::query()->find($data['institution_id'])
            : null;

        if (! $institution instanceof Institution) {
            throw ValidationException::withMessages([
                'institution_id' => __('messages.orders.invalid_institution'),
            ]);
        }
    }

    /** @param array<string, mixed> $data */
    private function assertTutor(array $data): void
    {
        $tutor = isset($data['tutor_id'])
            ? User::query()->find($data['tutor_id'])
            : null;

        if (! $tutor instanceof User
            || $tutor->status !== UserStatus::Active
            || ! $tutor->hasRole('teacher')) {
            throw ValidationException::withMessages([
                'tutor_id' => __('messages.orders.invalid_tutor'),
            ]);
        }
    }

    private function groupLabel(Group $group, ?string $label): string
    {
        if ($label !== null && trim($label) !== '') {
            return trim($label);
        }

        return (string) ($group->name_kk ?: $group->name_ru ?: $group->code);
    }

    private function programLabel(Group $group, string $locale): ?string
    {
        $program = $group->program;

        if ($program === null || $program->code === null || $program->code === '') {
            return null;
        }

        $name = $locale === 'kk'
            ? ($program->name_kk ?: $program->name_ru ?: $program->name_en)
            : ($program->name_ru ?: $program->name_kk ?: $program->name_en);

        return $program->code.' – '.($name ?: $program->code);
    }

    private function nextRowNo(OrderGroup $group): int
    {
        return (int) $group->students()->max('row_no') + 1;
    }

    /**
     * @param  list<int>  $existing
     * @param  list<int>  $ids
     */
    private function applyOrder(array $existing, array $ids): void
    {
        sort($existing);
        $sorted = $ids;
        sort($sorted);

        if ($existing !== $sorted) {
            throw ValidationException::withMessages([
                'ids' => __('messages.orders.invalid_order'),
            ]);
        }
    }
}
