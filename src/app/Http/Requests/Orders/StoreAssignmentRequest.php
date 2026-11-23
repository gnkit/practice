<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Support\OrdersAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAssignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && OrdersAccess::canManageAssignments($this->user());
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'order_id' => ['required', 'integer', 'exists:orders,id'],
            'section_label' => ['nullable', 'string', 'max:32'],
            'student_id' => ['required', 'integer', 'exists:users,id'],
            'practice_type_id' => ['required', 'integer', 'exists:practice_types,id'],
            'program_id' => ['nullable', 'integer', 'exists:programs,id'],
            'group_id' => ['nullable', 'integer', 'exists:groups,id'],
            'course' => ['required', 'integer', 'min:1', 'max:6'],
            'language' => ['required', 'string', Rule::in(['kz', 'ru', 'en'])],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
            'submission_deadline' => ['nullable', 'date', 'after_or_equal:ends_on'],
            'place_name' => ['required', 'string', 'max:255'],
            'institution_id' => ['nullable', 'integer', 'exists:institutions,id'],
            'note' => ['nullable', 'string', 'max:2000'],
            'confirm_overlap' => ['sometimes', 'boolean'],
            'reviewers' => ['nullable', 'array', 'max:10'],
            'reviewers.*.user_id' => ['required', 'integer', 'exists:users,id'],
            'reviewers.*.label' => ['required', 'string', Rule::in(['supervisor', 'subject_teacher', 'class_teacher', 'other'])],
        ];
    }
}
