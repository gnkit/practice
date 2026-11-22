<?php

declare(strict_types=1);

namespace App\Http\Requests\Users;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        $target = $this->route('user');

        return $target instanceof User
            && ($this->user()?->can('update', $target) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $target = $this->route('user');
        $ignore = $target instanceof User ? (int) $target->getKey() : 0;

        return [
            'last_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'first_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'middle_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'email' => [
                'sometimes',
                'nullable',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($ignore),
            ],
            'phone' => ['sometimes', 'nullable', 'string', 'max:32'],
            'faculty_id' => ['sometimes', 'nullable', 'integer', 'exists:faculties,id'],
            'department_id' => ['sometimes', 'nullable', 'integer', 'exists:departments,id'],
            'group_id' => ['sometimes', 'nullable', 'integer', 'exists:groups,id'],
            'position' => ['sometimes', 'nullable', 'string', 'max:255'],
            'organization_name' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
