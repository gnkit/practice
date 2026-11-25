<?php

declare(strict_types=1);

namespace App\Http\Requests\Reports;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

abstract class ReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function commonRules(): array
    {
        return [
            'order_id' => ['nullable', 'integer', 'min:1', 'exists:orders,id'],
            'institution_id' => ['nullable', 'integer', 'min:1', 'exists:institutions,id'],
            'tutor_id' => ['nullable', 'integer', 'min:1', 'exists:users,id'],
            'faculty_id' => ['nullable', 'integer', 'min:1', 'exists:faculties,id'],
            'department_id' => ['nullable', 'integer', 'min:1', 'exists:departments,id'],
            'program_id' => ['nullable', 'integer', 'min:1', 'exists:programs,id'],
            'group_id' => ['nullable', 'integer', 'min:1', 'exists:groups,id'],
            'status' => ['nullable', 'string', Rule::in(['draft', 'in_progress', 'submitted', 'checked', 'graded'])],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function filters(): array
    {
        /** @var array<string, mixed> $filters */
        $filters = $this->validated();

        return $filters;
    }
}
