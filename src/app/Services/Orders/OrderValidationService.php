<?php

declare(strict_types=1);

namespace App\Services\Orders;

use App\Enums\OrderStatus;
use App\Enums\UserStatus;
use App\Models\Institution;
use App\Models\Order;
use App\Models\OrderGroupStudent;
use App\Models\OrderSection;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Soft checks and the hard readiness check for a generated document.
 */
final class OrderValidationService
{
    /**
     * @return list<array<string, mixed>>
     */
    public function warnings(Order $order): array
    {
        $order->loadMissing('sections.groups.students.institution', 'sections.groups.students.student');

        $warnings = [];
        $busyRanges = $this->busyRanges($order);

        foreach ($order->sections as $section) {
            foreach ($section->groups as $group) {
                foreach ($group->students as $student) {
                    $institution = $student->institution;

                    if ($institution instanceof Institution) {
                        if ($institution->contract_number === null
                            || $institution->contract_starts_on === null
                            || $institution->contract_ends_on === null) {
                            $warnings[] = $this->warning('contract_missing', $student, $section, $institution);
                        } elseif ($section->starts_on !== null
                            && $section->ends_on !== null
                            && ($institution->contract_starts_on->gt($section->starts_on)
                                || $institution->contract_ends_on->lt($section->ends_on))) {
                            $warnings[] = $this->warning('contract_not_covering', $student, $section, $institution);
                        }
                    }

                    if ($this->studentIsBusy($student, $section, $busyRanges)) {
                        $warnings[] = $this->warning('student_busy', $student, $section, $institution);
                    }
                }
            }
        }

        $warnings = array_merge($warnings, $this->quotaWarnings($order));

        return $this->uniqueWarnings($warnings);
    }

    public function assertCanGenerate(Order $order): void
    {
        $order->loadMissing('sections.groups.students');

        if ($order->sections->isEmpty()) {
            throw ValidationException::withMessages([
                'sections' => __('messages.orders.document_empty'),
            ]);
        }

        $rows = $order->sections->sum(fn ($section): int => $section->groups->sum(
            static fn ($group): int => $group->students->count(),
        ));

        if ($rows > (int) config('orders.max_rows', 5000)) {
            throw ValidationException::withMessages([
                'order' => __('messages.orders.document_too_large'),
            ]);
        }

        if ($order->title === null || trim($order->title) === ''
            || $order->preamble === null || trim($order->preamble) === ''
            || $order->signatory_label === null || trim($order->signatory_label) === '') {
            throw ValidationException::withMessages([
                'title' => __('messages.orders.document_header_required'),
            ]);
        }

        foreach ($order->sections as $section) {
            if ($section->groups->isEmpty()) {
                if (trim((string) $section->body) === '') {
                    throw ValidationException::withMessages([
                        'sections' => __('messages.orders.section_body_required'),
                    ]);
                }

                continue;
            }

            if ($section->starts_on === null || $section->ends_on === null) {
                throw ValidationException::withMessages([
                    'sections' => __('messages.orders.section_dates_required'),
                ]);
            }

            foreach ($section->groups as $group) {
                if ($group->students->isEmpty()) {
                    throw ValidationException::withMessages([
                        'sections' => __('messages.orders.group_without_students'),
                    ]);
                }

                foreach ($group->students as $student) {
                    if (trim($student->place_label) === '' || trim($student->supervisor_label) === '') {
                        throw ValidationException::withMessages([
                            'students' => __('messages.orders.student_labels_required'),
                        ]);
                    }
                }
            }
        }
    }

    /**
     * Sign gate, on top of the document readiness check:
     * - spec 124: a student appears at most once in the order (any section
     *   or group) — composition guards this, the sign re-check covers rows
     *   written directly;
     * - spec 123: every row must still point at an active teacher (place/
     *   tutor FKs are NOT NULL and institution deletion is restricted, so
     *   only tutor eligibility can decay between composition and signing).
     *
     * Draft document generation deliberately does not use this gate.
     */
    public function assertCanSign(Order $order): void
    {
        $order->loadMissing([
            'sections.groups.students.student',
            'sections.groups.students.tutor',
        ]);

        /** @var array<int, true> $seenStudents */
        $seenStudents = [];

        foreach ($order->sections as $section) {
            foreach ($section->groups as $group) {
                foreach ($group->students as $student) {
                    $studentId = (int) $student->student_id;

                    if (isset($seenStudents[$studentId])) {
                        throw ValidationException::withMessages([
                            'students' => __('messages.orders.student_duplicated', [
                                'name' => $student->student->full_name,
                            ]),
                        ]);
                    }

                    $seenStudents[$studentId] = true;
                }
            }
        }

        foreach ($order->sections as $section) {
            foreach ($section->groups as $group) {
                foreach ($group->students as $student) {
                    $tutor = $student->tutor;

                    if ($tutor === null
                        || $tutor->status !== UserStatus::Active
                        || ! $tutor->hasRole('teacher')) {
                        throw ValidationException::withMessages([
                            'tutor_id' => __('messages.orders.tutor_not_active'),
                        ]);
                    }
                }
            }
        }
    }

    /**
     * @return list<array{code: string, message: string, student_id?: int, section_id?: int, institution_id?: int}>
     */
    private function quotaWarnings(Order $order): array
    {
        $allStudents = $order->sections
            ->flatMap(fn (OrderSection $section) => $section->groups)
            ->flatMap(fn ($group) => $group->students);

        /** @var Collection<int, Institution> $institutions */
        $institutions = $allStudents
            ->pluck('institution')
            ->filter()
            ->unique('id')
            ->filter(fn (Institution $institution): bool => $institution->quota !== null && $institution->quota >= 1);

        if ($institutions->isEmpty()) {
            return [];
        }

        $signedCounts = OrderGroupStudent::query()
            ->whereIn('institution_id', $institutions->pluck('id')->all())
            ->whereHas('group.section.order', fn ($query) => $query
                ->where('status', OrderStatus::Signed)
                ->where('academic_year', $order->academic_year)
                ->when($order->status === OrderStatus::Signed, fn ($q) => $q->where('id', '!=', $order->id)))
            ->groupBy('institution_id')
            ->selectRaw('institution_id, count(distinct student_id) as aggregate')
            ->pluck('aggregate', 'institution_id');

        $warnings = [];

        foreach ($institutions as $institution) {
            $current = $order->status === OrderStatus::Signed
                ? 0
                : $allStudents->where('institution_id', $institution->id)->count();
            $signed = (int) ($signedCounts[$institution->id] ?? 0);

            if ($signed + $current > (int) $institution->quota) {
                $warnings[] = [
                    'code' => 'quota_exceeded',
                    'message' => __('messages.orders.warning.quota_exceeded'),
                    'institution_id' => $institution->id,
                    'institution_name' => $institution->name,
                ];
            }
        }

        return $warnings;
    }

    /**
     * One query for every signed-order period that could overlap this order.
     *
     * @return array<int, list<array{0: string, 1: string}>>
     */
    private function busyRanges(Order $order): array
    {
        $studentIds = $order->sections
            ->flatMap(fn (OrderSection $section) => $section->groups)
            ->flatMap(fn ($group) => $group->students)
            ->pluck('student_id')
            ->unique()
            ->values()
            ->all();

        if ($studentIds === []) {
            return [];
        }

        $rows = OrderGroupStudent::query()
            ->whereIn('student_id', $studentIds)
            ->whereHas('group.section', fn ($query) => $query->where('order_id', '!=', $order->id))
            ->whereHas('group.section.order', fn ($query) => $query->where('status', OrderStatus::Signed))
            ->with('group.section:id,order_id,starts_on,ends_on')
            ->get(['id', 'order_group_id', 'student_id']);

        $ranges = [];

        foreach ($rows as $row) {
            $section = $row->group?->section;

            if ($section === null || $section->starts_on === null || $section->ends_on === null) {
                continue;
            }

            $ranges[$row->student_id][] = [
                $section->starts_on->toDateString(),
                $section->ends_on->toDateString(),
            ];
        }

        return $ranges;
    }

    /**
     * @param  array<int, list<array{0: string, 1: string}>>  $busyRanges
     */
    private function studentIsBusy(
        OrderGroupStudent $student,
        OrderSection $section,
        array $busyRanges,
    ): bool {
        if ($section->starts_on === null || $section->ends_on === null) {
            return false;
        }

        $starts = $section->starts_on->toDateString();
        $ends = $section->ends_on->toDateString();

        foreach ($busyRanges[$student->student_id] ?? [] as [$otherStart, $otherEnd]) {
            if ($otherStart <= $ends && $otherEnd >= $starts) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array<string, mixed>>  $warnings
     * @return list<array<string, mixed>>
     */
    private function uniqueWarnings(array $warnings): array
    {
        $seen = [];
        $result = [];

        foreach ($warnings as $warning) {
            $key = implode(':', array_filter([
                $warning['code'],
                $warning['student_id'] ?? null,
                $warning['section_id'] ?? null,
                $warning['institution_id'] ?? null,
            ]));

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $result[] = $warning;
        }

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    private function warning(
        string $code,
        OrderGroupStudent $student,
        OrderSection $section,
        ?Institution $institution,
    ): array {
        $warning = [
            'code' => $code,
            'message' => match ($code) {
                'contract_missing' => __('messages.orders.warning.contract_missing'),
                'contract_not_covering' => __('messages.orders.warning.contract_not_covering'),
                'quota_exceeded' => __('messages.orders.warning.quota_exceeded'),
                'student_busy' => __('messages.orders.warning.student_busy'),
                default => $code,
            },
            'student_id' => $student->student_id,
            'student_name' => $student->student?->full_name,
            'section_id' => $section->id,
        ];

        if ($institution !== null) {
            $warning['institution_id'] = $institution->id;
            $warning['institution_name'] = $institution->name;
        }

        return $warning;
    }
}
