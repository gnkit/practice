<?php

declare(strict_types=1);

namespace App\Http\Requests\Roles;

use App\Models\Role;
use App\Support\Rbac\RoleCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Role::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'min:2',
                'max:60',
                'regex:/^[\p{L}\p{N}][\p{L}\p{N} _-]*$/u',
                Rule::unique('roles', 'name'),
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (is_string($value) && RoleCatalog::isSystem($value)) {
                        $fail('Такое название уже занято системной ролью.');
                    }
                },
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
