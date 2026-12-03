<?php

declare(strict_types=1);

namespace App\Http\Requests\Reference;

use App\Models\Program;
use App\Support\AcademicCode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProgramRequest extends FormRequest
{
    public function authorize(): bool
    {
        $program = $this->route('program');

        return $program instanceof Program
            && ($this->user()?->can('update', $program) ?? false);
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
        $program = $this->route('program');
        $ignore = $program instanceof Program ? (int) $program->getKey() : 0;

        return [
            'department_id' => ['sometimes', 'required', 'integer', 'exists:departments,id'],
            'program_group_id' => ['nullable', 'integer', 'exists:program_groups,id'],
            'code' => [
                'sometimes',
                'required',
                'string',
                'max:32',
                Rule::unique('programs', 'code')->ignore($ignore),
            ],
            'name_ru' => ['sometimes', 'required', 'string', 'max:255'],
            'name_kk' => ['nullable', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
            'level' => ['nullable', 'string', Rule::in(['bachelor', 'master', 'phd'])],
        ];
    }
}
