<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders\Concerns;

trait ValidatesOrderAssignments
{
    /**
     * Spec 123: place and tutor always come from the order rows, so the
     * assign-from-order endpoints accept no fallback institution/tutor.
     *
     * @return array<string, mixed>
     */
    protected function orderAssignmentRules(): array
    {
        return [
            'section_id' => ['nullable', 'integer', 'exists:order_sections,id'],
            'group_id' => ['nullable', 'integer', 'exists:order_groups,id'],
            'institution_id' => ['prohibited'],
            'tutor_id' => ['prohibited'],
        ];
    }
}
