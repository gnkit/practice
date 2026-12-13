<?php

declare(strict_types=1);

namespace App\Services\Orders;

use App\Enums\OrderStatus;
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

                    if ($this->studentIsBusy($student, $order, $section)) {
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

        if ($order->title === null || trim($order->title) === ''
            || $order->preamble === null || trim($order->preamble) === ''
            || $order->signatory_label === null || trim($order->signatory_label) === '') {
            throw ValidationException::withMessages([
                'title' => __('messages.orders.document_header_required'),
            ]);
        }

        foreach ($order->sections as $section) {
            if ($section->groups->isEmpty()) {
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
     * @return list<array{code: string, message: string, student_id?: int, section_id?: int, institution_id?: int}>
     */
    private function quotaWarnings(Order $order): array
    {
        /** @var Collection<int, Institution> $institutions */
        $institutions = $order->sections
            ->flatMap(fn (OrderSection $section) => $section->groups)
            ->flatMap(fn ($group) => $group->students)
            ->pluck('institution')
            ->filter()
            ->unique('id');

        $warnings = [];

        foreach ($institutions as $institution) {
            if ($institution->quota === null || $institution->quota < 1) {
                continue;
            }

            $current = $order->sections
                ->flatMap(fn (OrderSection $section) => $section->groups)
                ->flatMap(fn ($group) => $group->students)
                ->where('institution_id', $institution->id)
                ->count();

            $signed = OrderGroupStudent::query()
                ->where('institution_id', $institution->id)
                ->whereHas('group.section.order', fn ($query) => $query
                    ->where('status', OrderStatus::Signed)
                    ->where('academic_year', $order->academic_year)
                    ->when($order->status === OrderStatus::Signed, fn ($q) => $q->where('id', '!=', $order->id)))
                ->distinct()
                ->count('student_id');

            if ($order->status === OrderStatus::Signed) {
                $current = 0;
            }

            if ($signed + $current > $institution->quota) {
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

    private function studentIsBusy(
        OrderGroupStudent $student,
        Order $order,
        OrderSection $section,
    ): bool {
        if ($section->starts_on === null || $section->ends_on === null) {
            return false;
        }

        return OrderGroupStudent::query()
            ->where('student_id', $student->student_id)
            ->where('order_group_id', '!=', $student->order_group_id)
            ->whereHas('group.section', fn ($query) => $query
                ->where('order_id', '!=', $order->id)
                ->where('starts_on', '<=', $section->ends_on)
                ->where('ends_on', '>=', $section->starts_on))
            ->whereHas('group.section.order', fn ($query) => $query
                ->where('status', OrderStatus::Signed))
            ->exists();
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
