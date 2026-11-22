<?php

declare(strict_types=1);

namespace App\Http\Requests\Reference;

use App\Models\Group;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreGroupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Group::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'program_id' => ['required', 'integer', 'exists:programs,id'],
            'code' => ['required', 'string', 'max:32', Rule::unique('groups', 'code')],
            'name_ru' => ['required', 'string', 'max:255'],
            'name_kz' => ['nullable', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
            'course' => ['required', 'integer', 'min:1', 'max:6'],
            'language' => ['required', 'string', Rule::in(['kz', 'ru', 'en'])],
        ];
    }
}
