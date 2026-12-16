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
 * Consumes an email token. The token is the only credential: an activation
 * token is pending-only, a password-reset token is active-only, and every
 * rejection returns the same payload. The real reason stays in the audit log.
 */
final class SetPasswordService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @return array{user: User, invitation_id: int, purpose: string}
     */
    public function set(string $token, string $password): array
    {
        $result = DB::transaction(function () use ($token, $password): array {
            /** @var UserInvitation|null $invitation */
            $invitation = UserInvitation::query()
                ->where('token_hash', hash('sha256', $token))
                ->whereIn('purpose', [
                    UserInvitation::PURPOSE_ACTIVATION,
                    UserInvitation::PURPOSE_PASSWORD_RESET,
                ])
                ->whereNull('used_at')
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->first();

            if ($invitation === null) {
                return ['error' => 'invalid_invitation'];
            }

            $user = $invitation->user;

            if (! $user instanceof User) {
                return ['error' => 'invalid_invitation'];
            }

            if ($user->status === UserStatus::Blocked) {
                return [
                    'error' => 'account_blocked',
                    'user' => $user,
                    'invitation' => $invitation,
                    'purpose' => $invitation->purpose,
                ];
            }

            if ($invitation->purpose === UserInvitation::PURPOSE_ACTIVATION
                && $user->status !== UserStatus::Pending) {
                return [
                    'error' => 'already_activated',
                    'user' => $user,
                    'invitation' => $invitation,
                    'purpose' => $invitation->purpose,
                ];
            }

            if ($invitation->purpose === UserInvitation::PURPOSE_PASSWORD_RESET
                && $user->status !== UserStatus::Active) {
                return [
                    'error' => 'not_active',
                    'user' => $user,
                    'invitation' => $invitation,
                    'purpose' => $invitation->purpose,
                ];
            }

            $updated = UserInvitation::query()
                ->whereKey($invitation->id)
                ->whereNull('used_at')
                ->update(['used_at' => now()]);

            if ($updated !== 1) {
                return ['error' => 'invalid_invitation'];
            }

            $user->forceFill([
                'password' => Hash::make($password),
                'status' => UserStatus::Active,
                'must_change_password' => false,
                'password_changed_at' => now(),
            ])->save();

            if ($invitation->purpose === UserInvitation::PURPOSE_PASSWORD_RESET) {
                UserSessions::revoke($user);
            }

            $this->audit->log(
                $user,
                $invitation->purpose === UserInvitation::PURPOSE_ACTIVATION
                    ? 'auth.activated'
                    : 'auth.password_reset',
                $user,
                [],
                [
                    'invitation_id' => $invitation->id,
                    'channel' => 'email',
                ],
            );

            return [
                'user' => $user,
                'invitation' => $invitation,
                'purpose' => $invitation->purpose,
            ];
        });

        $error = $result['error'] ?? null;

        if ($error === 'invalid_invitation' || ! isset($result['user'], $result['invitation'])) {
            $this->audit->record(null, 'auth.password_link_failed', User::class, null, [], [
                'reason' => 'invalid_invitation',
            ]);

            throw $this->invalidInvitation();
        }

        /** @var User $user */
        $user = $result['user'];

        if ($error === 'account_blocked') {
            $this->audit->log($user, 'auth.password_link_failed', $user, [], [
                'reason' => 'account_blocked',
            ]);

            throw $this->invalidInvitation();
        }

        if ($error === 'already_activated') {
            $this->audit->log($user, 'auth.password_link_failed', $user, [], [
                'reason' => 'already_activated',
            ]);

            throw $this->invalidInvitation();
        }

        if ($error === 'not_active') {
            $this->audit->log($user, 'auth.password_link_failed', $user, [], [
                'reason' => 'not_active',
            ]);

            throw $this->invalidInvitation();
        }

        return [
            'user' => $user,
            'invitation_id' => $result['invitation']->id,
            'purpose' => (string) $result['purpose'],
        ];
    }

    private function invalidInvitation(): AuthFlowException
    {
        return new AuthFlowException(
            'invalid_invitation',
            __('messages.auth.invalid_invitation'),
        );
    }
}
