<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Support\OrdersAccess;
use Illuminate\Foundation\Http\FormRequest;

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
            'student_id' => ['required', 'integer', 'exists:users,id'],
            'institution_id' => ['required', 'integer', 'exists:institutions,id'],
            'reviewers' => ['nullable', 'array', 'max:10'],
            'reviewers.*' => ['integer', 'exists:users,id'],
        ];
    }
}
