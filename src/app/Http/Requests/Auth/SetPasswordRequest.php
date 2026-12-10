<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Models\User;
use App\Models\UserInvitation;
use App\Rules\PasswordPolicy;
use Illuminate\Foundation\Http\FormRequest;

class SetPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'max:128'],
            'password' => [
                'required',
                'string',
                'min:10',
                'confirmed',
                new PasswordPolicy($this->targetUser()),
            ],
        ];
    }

    private function targetUser(): ?User
    {
        $token = $this->input('token');

        if (! is_string($token) || $token === '') {
            return null;
        }

        /** @var UserInvitation|null $invitation */
        $invitation = UserInvitation::query()
            ->where('token_hash', hash('sha256', $token))
            ->whereIn('purpose', [
                UserInvitation::PURPOSE_ACTIVATION,
                UserInvitation::PURPOSE_PASSWORD_RESET,
            ])
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->latest('id')
            ->first();

        return $invitation?->user;
    }
}
