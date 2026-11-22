<?php

declare(strict_types=1);

namespace App\Http\Requests\Reference;

use App\Models\Department;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDepartmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Department::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $facultyId = $this->integer('faculty_id');

        return [
            'faculty_id' => ['required', 'integer', 'exists:faculties,id'],
            'name_ru' => [
                'required',
                'string',
                'max:255',
                Rule::unique('departments', 'name_ru')
                    ->where(fn (Builder $query) => $query->where('faculty_id', $facultyId)),
            ],
            'name_kz' => ['nullable', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
        ];
    }
}
