<?php

declare(strict_types=1);

namespace App\Http\Requests\Reference;

use App\Models\Group;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateGroupRequest extends FormRequest
{
    public function authorize(): bool
    {
        $group = $this->route('group');

        return $group instanceof Group
            && ($this->user()?->can('update', $group) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $group = $this->route('group');
        $ignore = $group instanceof Group ? (int) $group->getKey() : 0;

        return [
            'program_id' => ['sometimes', 'required', 'integer', 'exists:programs,id'],
            'code' => [
                'sometimes',
                'required',
                'string',
                'max:32',
                Rule::unique('groups', 'code')->ignore($ignore),
            ],
            'name_ru' => ['sometimes', 'required', 'string', 'max:255'],
            'name_kk' => ['nullable', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
            'course' => ['sometimes', 'required', 'integer', 'min:1', 'max:6'],
            'language' => ['sometimes', 'required', 'string', Rule::in(['kk', 'ru', 'en'])],
        ];
    }
}
