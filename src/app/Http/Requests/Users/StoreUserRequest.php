<?php

declare(strict_types=1);

namespace App\Http\Requests\Users;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', User::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $isExternal = in_array($this->input('role'), ['subject_teacher', 'class_teacher'], true);

        return [
            'iin' => ['required', 'digits:12', Rule::unique('users', 'iin')],
            'last_name' => ['required', 'string', 'max:255'],
            'first_name' => ['required', 'string', 'max:255'],
            'middle_name' => ['nullable', 'string', 'max:255'],
            'role' => ['required', 'string', Rule::exists('roles', 'name')],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')],
            'phone' => ['nullable', 'string', 'max:32'],
            'faculty_id' => ['nullable', 'integer', 'exists:faculties,id'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'group_id' => ['nullable', 'integer', 'exists:groups,id'],
            'position' => ['nullable', 'string', 'max:255'],
            'organization_name' => [
                Rule::requiredIf($isExternal),
                'nullable',
                'string',
                'max:255',
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'organization_name.required' => 'Для внешнего преподавателя укажите организацию.',
            'iin.unique' => 'Пользователь с таким ИИН уже существует.',
            'email.unique' => 'Этот email уже занят.',
        ];
    }
}
