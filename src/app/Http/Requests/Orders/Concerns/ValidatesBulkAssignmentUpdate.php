<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders\Concerns;

trait ValidatesBulkAssignmentUpdate
{
    /**
     * `ids.*` deliberately has no `exists` rule: a deleted/foreign id becomes a
     * per-row `not_found` skip instead of failing the whole batch (122 D7).
     *
     * @return array<string, mixed>
     */
    protected function bulkUpdateRules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer', 'distinct'],
            'institution_id' => [
                'nullable',
                'required_without:tutor_id',
                'integer',
                'exists:institutions,id',
            ],
            'tutor_id' => [
                'nullable',
                'required_without:institution_id',
                'integer',
                'exists:users,id',
            ],
            'reason' => ['nullable', 'string', 'min:5', 'max:500'],
            'confirm' => ['sometimes', 'boolean'],
            'student_id' => ['prohibited'],
            'order_id' => ['prohibited'],
            'starts_on' => ['prohibited'],
            'ends_on' => ['prohibited'],
        ];
    }

    /** @return array<string, string> */
    protected function bulkUpdateMessages(): array
    {
        return [
            'student_id.prohibited' => __('messages.assignments.bulk_update.student_locked'),
            'order_id.prohibited' => __('messages.assignments.bulk_update.order_locked'),
            'starts_on.prohibited' => __('messages.assignments.dates_in_diary'),
            'ends_on.prohibited' => __('messages.assignments.dates_in_diary'),
            'institution_id.required_without' => __('messages.assignments.bulk_update.target_required'),
            'tutor_id.required_without' => __('messages.assignments.bulk_update.target_required'),
        ];
    }
}
