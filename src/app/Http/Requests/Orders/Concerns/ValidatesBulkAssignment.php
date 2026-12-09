<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders\Concerns;

use App\Models\User;
use App\Support\TutorEligibility;
use Closure;

trait ValidatesBulkAssignment
{
    /**
     * @return array<string, mixed>
     */
    protected function bulkRules(): array
    {
        return [
            'order_id' => ['required', 'integer', 'exists:orders,id'],
            'institution_id' => ['required', 'integer', 'exists:institutions,id'],
            'tutor_id' => [
                'required',
                'integer',
                'exists:users,id',
                function (string $attribute, mixed $value, Closure $fail): void {
                    /** @var User|null $tutor */
                    $tutor = User::query()->find($value);

                    $reason = $tutor === null
                        ? TutorEligibility::NOT_TEACHER
                        : TutorEligibility::reason($tutor);

                    if ($reason === TutorEligibility::NOT_TEACHER) {
                        $fail(__('messages.validation.assignment.tutor_role'));

                        return;
                    }

                    if ($reason === TutorEligibility::NOT_ACTIVE) {
                        $fail(__('messages.validation.assignment.tutor_active'));
                    }
                },
            ],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'student_ids' => ['required', 'array', 'min:1', 'max:500'],
            'student_ids.*' => ['integer', 'distinct', 'exists:users,id'],
        ];
    }
}
