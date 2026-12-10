<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Enums\UserStatus;
use App\Exceptions\AuthFlowException;
use App\Models\User;
use App\Models\UserInvitation;
use App\Services\AuditLogger;
use App\Support\UserSessions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Active-user password reset by a staff-issued one-time code.
 *
 * The controller keeps the IP/code rate limiting and the localized responses.
 */
final class PasswordResetService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @return array{user: User, invitation_id: int|null}
     */
    public function reset(string $iin, string $code, string $password): array
    {
        $result = DB::transaction(function () use ($iin, $code, $password): array {
            /** @var User|null $user */
            $user = User::query()->where('iin', $iin)->lockForUpdate()->first();

            if ($user === null) {
                return ['error' => 'user_not_found'];
            }

            if ($user->status === UserStatus::Blocked) {
                return ['error' => 'account_blocked', 'user' => $user];
            }

            if ($user->status !== UserStatus::Active) {
                return ['error' => 'not_activated', 'user' => $user];
            }

            /** @var UserInvitation|null $invitation */
            $invitation = UserInvitation::query()
                ->where('user_id', $user->id)
                ->where('purpose', UserInvitation::PURPOSE_PASSWORD_RESET)
                ->where('token_hash', hash('sha256', $code))
                ->whereNull('used_at')
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->first();

            if ($invitation === null) {
                return ['error' => 'invalid_reset_code', 'user' => $user];
            }

            $updated = UserInvitation::query()
                ->whereKey($invitation->id)
                ->whereNull('used_at')
                ->update(['used_at' => now()]);

            if ($updated !== 1) {
                return ['error' => 'invalid_reset_code', 'user' => $user];
            }

            $user->forceFill([
                'password' => Hash::make($password),
                'must_change_password' => false,
            ])->save();

            UserSessions::revoke($user);

            return ['user' => $user, 'invitation' => $invitation];
        });

        $error = $result['error'] ?? null;

        if ($error === 'user_not_found') {
            $this->audit->record(null, 'auth.password_reset_failed', User::class, null, [], [
                'iin' => $iin,
                'reason' => 'user_not_found',
            ]);

            throw new AuthFlowException(
                'invalid_reset_code',
                __('messages.auth.invalid_activation_code'),
            );
        }

        /** @var User $user */
        $user = $result['user'] ?? throw new AuthFlowException(
            'invalid_reset_code',
            __('messages.auth.invalid_activation_code'),
        );

        if ($error === 'account_blocked') {
            $this->audit->log($user, 'auth.password_reset_failed', $user, [], [
                'reason' => 'account_blocked',
            ]);

            throw new AuthFlowException(
                'account_blocked',
                __('messages.auth.account_blocked'),
                403,
            );
        }

        if ($error === 'not_activated') {
            throw new AuthFlowException(
                'invalid_reset_code',
                __('messages.auth.invalid_activation_code'),
            );
        }

        if ($error === 'invalid_reset_code') {
            $this->audit->log($user, 'auth.password_reset_failed', $user);

            throw new AuthFlowException(
                'invalid_reset_code',
                __('messages.auth.invalid_activation_code'),
            );
        }

        return [
            'user' => $user,
            'invitation_id' => $result['invitation']->id ?? null,
        ];
    }
}
