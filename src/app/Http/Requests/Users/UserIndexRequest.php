<?php

declare(strict_types=1);

namespace App\Http\Requests\Users;

use App\Enums\UserStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UserIndexRequest extends FormRequest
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
            'filter.role' => ['nullable', 'string', Rule::exists('roles', 'name')],
            'filter.status' => ['nullable', 'string', Rule::enum(UserStatus::class)],
            'filter.activation' => ['nullable', 'string', 'in:pending'],
            'filter.faculty_id' => ['nullable', 'integer', 'min:1'],
            'filter.department_id' => ['nullable', 'integer', 'min:1'],
            'filter.program_id' => ['nullable', 'integer', 'min:1'],
            'filter.program_group_id' => ['nullable', 'integer', 'min:1'],
            'filter.group_id' => ['nullable', 'integer', 'min:1'],
            'filter.course' => ['nullable', 'integer', 'between:1,6'],
        ];
    }
}
