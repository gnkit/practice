<?php

declare(strict_types=1);

namespace App\Services\Orders;

use App\Exceptions\OrderReadinessException;
use App\Models\Order;
use App\Models\OrderSection;

/**
 * Internal readiness checks run on submit (spec 119, D8).
 *
 * Contract/quota/overlap warnings stay warnings; tutor eligibility is checked
 * at signing, not on submit. All failures are returned together with stable
 * codes so the SPA can map them to fields and show them in one pass.
 */
final class OrderReadinessService
{
    public function assertReadyForSubmit(Order $order): void
    {
        $order->loadMissing([
            'sections.groups.students.student',
        ]);

        /** @var list<array{code: string, field: string, message: string}> $errors */
        $errors = [];

        if ($order->academic_year === null || trim($order->academic_year) === '') {
            $errors[] = [
                'code' => 'academic_year_required',
                'field' => 'academic_year',
                'message' => (string) __('messages.orders.readiness.academic_year_required'),
            ];
        }

        if ($order->title === null || trim($order->title) === ''
            || $order->preamble === null || trim($order->preamble) === ''
            || $order->signatory_label === null || trim($order->signatory_label) === '') {
            $errors[] = [
                'code' => 'header_incomplete',
                'field' => 'title',
                'message' => (string) __('messages.orders.document_header_required'),
            ];
        }

        if ($order->sections->isEmpty()) {
            $errors[] = [
                'code' => 'sections_empty',
                'field' => 'sections',
                'message' => (string) __('messages.orders.document_empty'),
            ];
        }

        /** @var array<int, true> $seenStudents */
        $seenStudents = [];

        foreach ($order->sections as $section) {
            $this->checkSection($section, $errors, $seenStudents);
        }

        if ($errors !== []) {
            throw new OrderReadinessException($errors);
        }
    }

    /**
     * @param  list<array{code: string, field: string, message: string}>  $errors
     * @param  array<int, true>  $seenStudents
     */
    private function checkSection(OrderSection $section, array &$errors, array &$seenStudents): void
    {
        if ($section->groups->isEmpty()) {
            if (trim((string) $section->body) === '') {
                $errors[] = [
                    'code' => 'section_body_required',
                    'field' => 'sections',
                    'message' => (string) __('messages.orders.section_body_required'),
                ];
            }

            return;
        }

        if ($section->starts_on === null || $section->ends_on === null) {
            $errors[] = [
                'code' => 'section_dates_required',
                'field' => 'sections',
                'message' => (string) __('messages.orders.section_dates_required'),
            ];
        }

        foreach ($section->groups as $group) {
            if ($group->students->isEmpty()) {
                $errors[] = [
                    'code' => 'group_without_students',
                    'field' => 'sections',
                    'message' => (string) __('messages.orders.group_without_students'),
                ];

                continue;
            }

            foreach ($group->students as $student) {
                if (trim((string) $student->place_label) === ''
                    || trim((string) $student->supervisor_label) === '') {
                    $errors[] = [
                        'code' => 'student_labels_required',
                        'field' => 'students',
                        'message' => (string) __('messages.orders.student_labels_required'),
                    ];
                }

                $studentId = (int) $student->student_id;

                if (isset($seenStudents[$studentId])) {
                    $errors[] = [
                        'code' => 'student_duplicate',
                        'field' => 'students',
                        'message' => (string) __('messages.orders.student_duplicated', [
                            'name' => $student->student !== null ? $student->student->full_name : '#'.$studentId,
                        ]),
                    ];
                }

                $seenStudents[$studentId] = true;
            }
        }
    }
}
