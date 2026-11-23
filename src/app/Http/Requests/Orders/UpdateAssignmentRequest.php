<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Models\Assignment;
use App\Support\OrdersAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAssignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $assignment = $this->route('assignment');

        return $assignment instanceof Assignment
            && $this->user() !== null
            && OrdersAccess::canManageAssignments($this->user());
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'order_id' => ['sometimes', 'required', 'integer', 'exists:orders,id'],
            'section_label' => ['nullable', 'string', 'max:32'],
            'student_id' => ['sometimes', 'required', 'integer', 'exists:users,id'],
            'practice_type_id' => ['sometimes', 'required', 'integer', 'exists:practice_types,id'],
            'program_id' => ['nullable', 'integer', 'exists:programs,id'],
            'group_id' => ['nullable', 'integer', 'exists:groups,id'],
            'course' => ['sometimes', 'required', 'integer', 'min:1', 'max:6'],
            'language' => ['sometimes', 'required', 'string', Rule::in(['kz', 'ru', 'en'])],
            'starts_on' => ['sometimes', 'required', 'date'],
            'ends_on' => ['sometimes', 'required', 'date', 'after_or_equal:starts_on'],
            'submission_deadline' => ['nullable', 'date'],
            'place_name' => ['sometimes', 'required', 'string', 'max:255'],
            'institution_id' => ['nullable', 'integer', 'exists:institutions,id'],
            'note' => ['nullable', 'string', 'max:2000'],
            'confirm_overlap' => ['sometimes', 'boolean'],
            'reviewers' => ['nullable', 'array', 'max:10'],
            'reviewers.*.user_id' => ['required', 'integer', 'exists:users,id'],
            'reviewers.*.label' => ['required', 'string', Rule::in(['supervisor', 'subject_teacher', 'class_teacher', 'other'])],
        ];
    }
}
