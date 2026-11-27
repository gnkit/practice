<?php

declare(strict_types=1);

namespace App\Http\Requests\Reference;

use App\Models\Faculty;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFacultyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Faculty::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name_ru' => ['required', 'string', 'max:255', Rule::unique('faculties', 'name_ru')],
            'name_kk' => ['nullable', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
        ];
    }
}
