<?php

declare(strict_types=1);

namespace App\Http\Requests\Reference;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Shared query parameters for reference data lists.
 * Resource-specific filters are ignored when not applicable.
 */
class ReferenceIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'min:2', 'max:255'],
            'sort' => ['nullable', 'string', 'max:64', 'regex:/^-?[a-z_]+$/'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'filter' => ['nullable', 'array'],
            'filter.faculty_id' => ['nullable', 'integer', 'min:1'],
            'filter.department_id' => ['nullable', 'integer', 'min:1'],
            'filter.program_id' => ['nullable', 'integer', 'min:1'],
            'filter.program_group_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
