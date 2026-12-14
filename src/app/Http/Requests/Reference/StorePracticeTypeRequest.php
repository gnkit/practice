<?php

declare(strict_types=1);

namespace App\Http\Requests\Reference;

use App\Models\PracticeType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePracticeTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', PracticeType::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'code' => [
                'required',
                'string',
                'max:32',
                'regex:/^[a-z0-9_]+$/',
                Rule::unique('practice_types', 'code'),
            ],
            'name_ru' => ['required', 'string', 'max:255', Rule::unique('practice_types', 'name_ru')],
            'name_kk' => ['nullable', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
        ];
    }
}
