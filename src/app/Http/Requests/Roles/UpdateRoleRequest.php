<?php

declare(strict_types=1);

namespace App\Http\Requests\Roles;

use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $role = $this->route('role');

        return $role instanceof Role
            && ($this->user()?->can('update', $role) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $role = $this->route('role');
        $ignore = $role instanceof Role ? (int) $role->getKey() : 0;

        return [
            'name' => [
                'required',
                'string',
                'min:2',
                'max:60',
                'regex:/^[\p{L}\p{N}][\p{L}\p{N} _-]*$/u',
                Rule::unique('roles', 'name')->ignore($ignore),
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.regex' => 'Название: буквы, цифры, пробел, дефис или подчёркивание.',
            'name.unique' => 'Роль с таким названием уже существует.',
        ];
    }
}
