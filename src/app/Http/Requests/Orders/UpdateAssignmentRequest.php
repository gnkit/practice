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

        return $assignment instanceof Assignment
            && $this->user() !== null
            && $this->user()->can('update', $assignment);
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
            'starts_on' => ['sometimes', 'required', 'date_format:Y-m-d', 'required_with:ends_on'],
            'ends_on' => [
                'sometimes',
                'required',
                'date_format:Y-m-d',
                'required_with:starts_on',
                'after_or_equal:starts_on',
            ],
            'reason' => ['sometimes', 'nullable', 'string', 'min:5', 'max:500'],
            'confirm' => ['sometimes', 'boolean'],
        ];
    }
}
