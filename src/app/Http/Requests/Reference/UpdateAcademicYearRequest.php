<?php

declare(strict_types=1);

namespace App\Http\Requests\Reference;

use App\Models\AcademicYear;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAcademicYearRequest extends FormRequest
{
    public function authorize(): bool
    {
        $year = $this->route('academicYear');

        return $year instanceof AcademicYear
            && ($this->user()?->can('update', $year) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $year = $this->route('academicYear');
        $ignore = $year instanceof AcademicYear ? (int) $year->getKey() : 0;

        $start = $year instanceof AcademicYear ? $year->starts_on?->toDateString() : null;
        if ($this->has('starts_on') && is_string($this->input('starts_on'))) {
            $start = $this->input('starts_on');
        }

        $endRules = ['sometimes', 'required', 'date'];
        if ($start !== null) {
            $endRules[] = Rule::date()->after($start);
        }

        return [
            'year' => [
                'sometimes',
                'required',
                'string',
                'max:9',
                'regex:/^\d{4}-\d{4}$/',
                Rule::unique('academic_years', 'year')->ignore($ignore),
            ],
            'starts_on' => ['sometimes', 'date'],
            'ends_on' => $endRules,
        ];
    }
}
