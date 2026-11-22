<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class ActivateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'iin' => ['required', 'digits:12'],
            'code' => ['required', 'string', 'max:64'],
            'password' => ['required', 'string', 'min:10', 'confirmed'],
        ];
    }
}
