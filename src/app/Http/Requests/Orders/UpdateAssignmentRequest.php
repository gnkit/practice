<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Models\Assignment;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class UpdateAssignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $assignment = $this->route('assignment');

        if (! $assignment instanceof Assignment || $this->user() === null) {
            return false;
        }

        $tutorId = $this->input('tutor_id');

        if ($tutorId !== null && (int) $tutorId !== (int) $assignment->tutor_id) {
            return $this->user()->can('changeTutor', $assignment);
        }

        return $this->user()->can('update', $assignment);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $assignment = $this->route('assignment');

        return [
            'order_id' => ['sometimes', 'required', 'integer', 'exists:orders,id'],
            'student_id' => [
                'sometimes',
                'required',
                'integer',
                function (string $attribute, mixed $value, Closure $fail) use ($assignment): void {
                    if (! $assignment instanceof Assignment || (int) $value !== (int) $assignment->student_id) {
                        $fail(__('messages.assignments.student_locked'));
                    }
                },
            ],
            'institution_id' => ['sometimes', 'required', 'integer', 'exists:institutions,id'],
            'tutor_id' => ['sometimes', 'required', 'integer', 'exists:users,id'],
            'starts_on' => ['prohibited'],
            'ends_on' => ['prohibited'],
            'reason' => ['sometimes', 'nullable', 'string', 'min:5', 'max:500'],
            'confirm' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'starts_on.prohibited' => __('messages.assignments.dates_in_diary'),
            'ends_on.prohibited' => __('messages.assignments.dates_in_diary'),
        ];
    }
}
