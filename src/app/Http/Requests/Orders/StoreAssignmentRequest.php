<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Models\Assignment;
use Illuminate\Foundation\Http\FormRequest;

class StoreAssignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->can('create', Assignment::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'order_id' => ['required', 'integer', 'exists:orders,id'],
            'student_id' => ['required', 'integer', 'exists:users,id'],
            'institution_id' => ['required', 'integer', 'exists:institutions,id'],
            'tutor_id' => ['required', 'integer', 'exists:users,id'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'confirm_overlaps' => ['nullable', 'boolean'],
        ];
    }
}
