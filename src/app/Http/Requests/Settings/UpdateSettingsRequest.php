<?php

declare(strict_types=1);

namespace App\Http\Requests\Settings;

use App\Support\Settings\Settings;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('settings.manage') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = [
            'settings' => ['required', 'array', 'min:1'],
        ];

        foreach (Settings::definitions() as $key => $definition) {
            // Setting keys contain dots, so they must be escaped in the
            // validation path: settings."auth.password_min_length".
            $path = 'settings.'.str_replace('.', '\\.', $key);
            $rules[$path] = ['sometimes', ...$definition['rules']];
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'settings.required' => 'Нет значений для сохранения.',
        ];
    }
}
