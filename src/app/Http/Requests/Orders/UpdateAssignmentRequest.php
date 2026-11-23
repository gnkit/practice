<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Models\Assignment;
use App\Support\OrdersAccess;
use Illuminate\Foundation\Http\FormRequest;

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
            'student_id' => ['sometimes', 'required', 'integer', 'exists:users,id'],
            'institution_id' => ['sometimes', 'required', 'integer', 'exists:institutions,id'],
            'reviewers' => ['nullable', 'array', 'max:10'],
            'reviewers.*' => ['integer', 'exists:users,id'],
        ];
    }
}
