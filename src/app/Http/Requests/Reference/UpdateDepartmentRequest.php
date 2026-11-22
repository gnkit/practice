<?php

declare(strict_types=1);

namespace App\Http\Requests\Reference;

use App\Models\Department;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDepartmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $department = $this->route('department');

        return $department instanceof Department
            && ($this->user()?->can('update', $department) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $department = $this->route('department');
        $ignore = $department instanceof Department ? (int) $department->getKey() : 0;
        $facultyId = $this->integer('faculty_id');
        $currentFacultyId = $department instanceof Department ? $department->faculty_id : 0;
        $scopeFacultyId = $facultyId > 0 ? $facultyId : $currentFacultyId;

        return [
            'faculty_id' => ['sometimes', 'required', 'integer', 'exists:faculties,id'],
            'name_ru' => [
                'sometimes',
                'required',
                'string',
                'max:255',
                Rule::unique('departments', 'name_ru')
                    ->where(fn (Builder $query) => $query->where('faculty_id', $scopeFacultyId))
                    ->ignore($ignore),
            ],
            'name_kz' => ['nullable', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
        ];
    }
}
