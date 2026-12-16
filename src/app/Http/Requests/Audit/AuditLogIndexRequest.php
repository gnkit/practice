<?php

declare(strict_types=1);

namespace App\Http\Requests\Audit;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AuditLogIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $filter = $this->input('filter');

        if (! is_array($filter)) {
            return;
        }

        foreach ($filter as $key => $value) {
            if (! is_string($value)) {
                continue;
            }

            $trimmed = trim($value);
            $filter[$key] = $trimmed === '' ? null : $trimmed;
        }

        $this->merge(['filter' => $filter]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1'],
            'filter' => ['nullable', 'array'],
            'filter.action' => ['nullable', 'string', 'min:2', 'max:255'],
            'filter.entity_type' => ['nullable', 'string', 'max:255'],
            'filter.entity_id' => ['nullable', 'integer', 'min:1'],
            'filter.user_id' => ['nullable', 'integer', 'min:1'],
            'filter.request_id' => ['nullable', 'string', 'max:64'],
            'filter.date_from' => ['nullable', 'date_format:Y-m-d'],
            'filter.date_to' => [
                'nullable',
                'date_format:Y-m-d',
                Rule::when(
                    $this->filled('filter.date_from'),
                    ['after_or_equal:filter.date_from'],
                ),
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function filters(): array
    {
        $filters = $this->validated('filter');

        return is_array($filters) ? $filters : [];
    }
}
