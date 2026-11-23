<?php

declare(strict_types=1);

namespace App\Rules;

use App\Models\User;
use App\Support\Settings\Settings;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Password rules from the tech doc §3.3: at least 10 characters (checked by
 * the request), not equal to the IIN, email or name, and not a known weak one.
 */
final class PasswordPolicy implements ValidationRule
{
    /** @var list<string> */
    private const WEAK = [
        '1234567890',
        '123456789',
        '12345678910',
        '0123456789',
        'qwertyuiop',
        'qwerty123',
        'qwerty1234',
        'password12',
        'password123',
        'password1234',
        'adminadmin',
        'administrator',
        'qazwsxedc',
        '1q2w3e4r5t',
        'student123',
        'teacher123',
        'practice123',
        'almaty2024',
        'almaty2025',
        'almaty2026',
    ];

    public function __construct(private readonly ?User $user = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $password = mb_strtolower((string) $value);

        if ($this->matchesIdentity($password)) {
            $fail('Пароль не должен совпадать с ИИН, email или ФИО.');

            return;
        }

        if (Settings::bool('auth.weak_password_check', true) && in_array($password, self::WEAK, true)) {
            $fail('Пароль слишком простой. Выберите другой.');
        }
    }

    private function matchesIdentity(string $password): bool
    {
        if ($this->user === null) {
            return false;
        }

        $candidates = [
            $this->user->iin,
            $this->user->email,
            $this->user->last_name,
            $this->user->first_name,
            $this->user->middle_name,
            trim(implode(' ', array_filter([
                $this->user->last_name,
                $this->user->first_name,
                $this->user->middle_name,
            ]))),
        ];

        foreach ($candidates as $candidate) {
            if ($candidate === null || trim((string) $candidate) === '') {
                continue;
            }

            if (mb_strtolower(trim((string) $candidate)) === $password) {
                return true;
            }
        }

        return false;
    }
}
