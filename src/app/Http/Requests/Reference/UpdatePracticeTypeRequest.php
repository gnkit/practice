<?php

declare(strict_types=1);

namespace App\Http\Requests\Reference;

use App\Models\PracticeType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePracticeTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $type = $this->route('practiceType');

        return $type instanceof PracticeType
            && ($this->user()?->can('update', $type) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $type = $this->route('practiceType');
        $ignore = $type instanceof PracticeType ? (int) $type->getKey() : 0;

        return [
            'code' => [
                'sometimes',
                'required',
                'string',
                'max:32',
                'regex:/^[a-z0-9_]+$/',
                Rule::unique('practice_types', 'code')->ignore($ignore),
            ],
            'name_ru' => [
                'sometimes',
                'required',
                'string',
                'max:255',
                Rule::unique('practice_types', 'name_ru')->ignore($ignore),
            ],
            'name_kk' => ['nullable', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
        ];
    }
}
