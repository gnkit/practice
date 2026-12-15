<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Support\DiaryStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates the diary list filters. Without this an unknown `filter[status]`
 * was silently ignored and the whole list was returned.
 */
class DiaryIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'filter' => ['nullable', 'array'],
            'filter.assignment_id' => ['nullable', 'integer', 'min:1'],
            'filter.student_id' => ['nullable', 'integer', 'min:1'],
            'filter.order_id' => ['nullable', 'integer', 'min:1'],
            'filter.institution_id' => ['nullable', 'integer', 'min:1'],
            'filter.tutor_id' => ['nullable', 'integer', 'min:1'],
            'filter.status' => ['nullable', 'string', Rule::in(DiaryStatus::values())],
            'sort' => ['nullable', 'string', 'max:32', 'regex:/^-?[a-z_]+$/'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
