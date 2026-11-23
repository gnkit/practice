<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Models\User;
use App\Rules\PasswordPolicy;
use App\Support\Settings\Settings;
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
            'password' => [
                'required',
                'string',
                'min:'.Settings::int('auth.password_min_length', 10),
                'confirmed',
                new PasswordPolicy($this->targetUser()),
            ],
        ];
    }

    private function targetUser(): ?User
    {
        $iin = $this->input('iin');

        if (! is_string($iin) || preg_match('/^\d{12}$/', $iin) !== 1) {
            return null;
        }

        return User::query()->where('iin', $iin)->first();
    }
}
