<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Enums\UserStatus;
use App\Exceptions\AuthFlowException;
use App\Models\User;
use App\Models\UserInvitation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Email-link password setup for a pending account. The token travels in the
 * URL fragment and is consumed once; the controller logs the success.
 */
final class SetPasswordService
{
    /**
     * @return array{user: User, invitation_id: int}
     */
    public function set(string $token, string $password): array
    {
        $result = DB::transaction(function () use ($token, $password): array {
            /** @var UserInvitation|null $invitation */
            $invitation = UserInvitation::query()
                ->where('token_hash', hash('sha256', $token))
                ->where('purpose', UserInvitation::PURPOSE_ACTIVATION)
                ->whereNull('used_at')
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->first();

            if ($invitation === null || $invitation->user === null) {
                return ['error' => 'invalid_invitation'];
            }

            $user = $invitation->user;

            if ($user->status !== UserStatus::Pending) {
                return ['error' => 'already_activated', 'user' => $user];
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
            ])->save();

            return ['invitation' => $invitation, 'user' => $user];
        });

        $error = $result['error'] ?? null;

        if ($error === 'invalid_invitation' || ! isset($result['user'], $result['invitation'])) {
            throw new AuthFlowException(
                'invalid_invitation',
                __('messages.auth.invalid_invitation'),
            );
        }

        if ($error === 'already_activated') {
            throw new AuthFlowException(
                'already_activated',
                __('messages.auth.already_activated'),
            );
        }

        return [
            'user' => $result['user'],
            'invitation_id' => $result['invitation']->id,
        ];
    }
}
