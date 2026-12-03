<?php

declare(strict_types=1);

namespace App\Http\Requests\Reference;

use App\Models\ProgramGroup;
use App\Support\AcademicCode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProgramGroupRequest extends FormRequest
{
    public function authorize(): bool
    {
        $programGroup = $this->route('program_group');

        return $programGroup instanceof ProgramGroup
            && ($this->user()?->can('update', $programGroup) ?? false);
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('code')) {
            $this->merge(['code' => AcademicCode::normalize((string) $this->input('code'))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $programGroup = $this->route('program_group');
        $ignore = $programGroup instanceof ProgramGroup ? (int) $programGroup->getKey() : 0;

        return [
            'code' => [
                'sometimes',
                'required',
                'string',
                'max:32',
                Rule::unique('program_groups', 'code')->ignore($ignore),
            ],
            'name_ru' => ['sometimes', 'required', 'string', 'max:255'],
            'name_kk' => ['nullable', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
        ];
    }
}
