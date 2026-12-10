<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * One place that knows the shared initial password. Staff-created accounts
 * and external reviewers use it; the user must change it before any data
 * route works. The production boot guard rejects an unsafe configured value.
 */
final class InitialPasswordService
{
    public function value(): string
    {
        $value = (string) config('auth.initial_password');

        if ($value === '') {
            throw new RuntimeException('INITIAL_PASSWORD is not configured.');
        }

        return $value;
    }

    public function apply(User $user): void
    {
        $user->forceFill([
            'password' => Hash::make($this->value()),
            'must_change_password' => true,
            'password_changed_at' => null,
        ])->save();
    }
}
