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
        return [
            'iin' => ['required', 'digits:12', Rule::unique('users', 'iin')],
            'last_name' => ['required', 'string', 'max:255'],
            'first_name' => ['required', 'string', 'max:255'],
            'middle_name' => ['nullable', 'string', 'max:255'],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', 'distinct', Rule::exists('roles', 'name')],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')],
            'faculty_id' => ['nullable', 'integer', 'exists:faculties,id'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'group_id' => ['nullable', 'integer', Rule::exists('groups', 'id')],
            'course' => ['nullable', 'integer', 'between:1,6'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'iin.unique' => __('messages.validation.user.iin_taken'),
            'email.unique' => __('messages.validation.user.email_taken'),
        ];
    }
}
