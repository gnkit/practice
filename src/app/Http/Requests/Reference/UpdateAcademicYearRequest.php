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

        $storedStart = $year instanceof AcademicYear ? $year->starts_on?->toDateString() : null;
        $storedEnd = $year instanceof AcademicYear ? $year->ends_on?->toDateString() : null;

        $startProvided = $this->has('starts_on') && is_string($this->input('starts_on'));
        $endProvided = $this->has('ends_on') && is_string($this->input('ends_on'));

        $start = $startProvided ? $this->input('starts_on') : $storedStart;

        $startRules = ['sometimes', 'date'];
        if ($startProvided && ! $endProvided && $storedEnd !== null) {
            $startRules[] = Rule::date()->before($storedEnd);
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
            'starts_on' => $startRules,
            'ends_on' => $endRules,
        ];
    }
}
