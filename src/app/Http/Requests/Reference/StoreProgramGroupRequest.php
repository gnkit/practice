<?php

declare(strict_types=1);

namespace App\Http\Requests\Reference;

use App\Models\ProgramGroup;
use App\Support\AcademicCode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProgramGroupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', ProgramGroup::class) ?? false;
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
            'code' => ['required', 'string', 'max:32', Rule::unique('program_groups', 'code')],
            'name_ru' => ['required', 'string', 'max:255'],
            'name_kk' => ['nullable', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
        ];
    }
}
