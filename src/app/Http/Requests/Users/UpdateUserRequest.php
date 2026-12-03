<?php

declare(strict_types=1);

namespace App\Http\Requests\Users;

use App\Models\Program;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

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
            'faculty_id' => ['sometimes', 'nullable', 'integer', 'exists:faculties,id'],
            'department_id' => ['sometimes', 'nullable', 'integer', 'exists:departments,id'],
            'program_id' => ['sometimes', 'nullable', 'integer', 'exists:programs,id'],
            'program_group_id' => ['sometimes', 'nullable', 'integer', 'exists:program_groups,id'],
            'group_id' => ['sometimes', 'nullable', 'integer', Rule::exists('groups', 'id')],
            'institution_id' => ['sometimes', 'nullable', 'integer', 'exists:institutions,id'],
            'course' => ['sometimes', 'nullable', 'integer', 'between:1,6'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $target = $this->route('user');
            $programId = (int) ($this->exists('program_id')
                ? $this->input('program_id')
                : ($target instanceof User ? $target->program_id : 0));
            $programGroupId = (int) ($this->exists('program_group_id')
                ? $this->input('program_group_id')
                : ($target instanceof User ? $target->program_group_id : 0));

            if ($programId <= 0 || $programGroupId <= 0) {
                return;
            }

            $program = Program::query()->find($programId);

            if (
                $program !== null
                && $program->program_group_id !== null
                && (int) $program->program_group_id !== $programGroupId
            ) {
                $validator->errors()->add(
                    'program_group_id',
                    __('messages.validation.user.program_group_mismatch'),
                );
            }
        });
    }
}
