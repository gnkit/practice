<?php

declare(strict_types=1);

namespace App\Http\Requests\Reference;

use App\Models\Faculty;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateFacultyRequest extends FormRequest
{
    public function authorize(): bool
    {
        $faculty = $this->route('faculty');

        return $faculty instanceof Faculty
            && ($this->user()?->can('update', $faculty) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $faculty = $this->route('faculty');
        $ignore = $faculty instanceof Faculty ? (int) $faculty->getKey() : 0;

        return [
            'name_ru' => [
                'sometimes',
                'required',
                'string',
                'max:255',
                Rule::unique('faculties', 'name_ru')->ignore($ignore),
            ],
            'name_kz' => ['nullable', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
        ];
    }
}
