<?php

declare(strict_types=1);

namespace App\Http\Requests\Reference;

use App\Models\Program;
use App\Support\AcademicCode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProgramRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Program::class) ?? false;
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
        return [
            'department_id' => ['required', 'integer', 'exists:departments,id'],
            'program_group_id' => ['nullable', 'integer', 'exists:program_groups,id'],
            'code' => ['required', 'string', 'max:32', Rule::unique('programs', 'code')],
            'name_ru' => ['required', 'string', 'max:255'],
            'name_kk' => ['nullable', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
            'level' => ['nullable', 'string', Rule::in(['bachelor', 'master', 'phd'])],
        ];
    }
}
