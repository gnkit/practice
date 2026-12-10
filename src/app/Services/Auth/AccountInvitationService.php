<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Enums\UserStatus;
use App\Mail\SetPasswordMail;
use App\Models\User;
use App\Models\UserInvitation;
use App\Services\AuditLogger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class AccountInvitationService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @return array{invitation: UserInvitation, code: string|null, delivery: string}
     */
    public function issue(
        User $user,
        ?User $actor,
        int $days = 14,
        string $action = 'invitation.issued',
        bool $forceCode = false,
    ): array {
        /** @var array{invitation: UserInvitation, token: string, expires_at: Carbon}|null $emailPayload */
        $emailPayload = null;

        $issued = DB::transaction(function () use ($user, $actor, $days, $action, $forceCode, &$emailPayload): array {
            $this->revokeActive($user, $actor, 'reissued');

            $purpose = $user->status === UserStatus::Pending
                ? UserInvitation::PURPOSE_ACTIVATION
                : UserInvitation::PURPOSE_PASSWORD_RESET;

            // An external-only account is invited for 72 hours. A staff member
            // or a student keeps the ordinary 14-day (or explicit) lifetime.
            $externalOnly = $user->roles->count() === 1
                && $user->hasRole('external_reviewer');

            /** @var Carbon $expiresAt */
            $expiresAt = $externalOnly
                ? now()->addHours(72)
                : now()->addDays($days);

            // Active users need a password reset; the email link is only for
            // pending activation, so they always receive a staff code.
            $forceCode = $forceCode || $user->status !== UserStatus::Pending;

            if (! $forceCode && $user->email !== null) {
                $token = Str::random(64);

                /** @var UserInvitation $invitation */
                $invitation = UserInvitation::query()->create([
                    'user_id' => $user->id,
                    'purpose' => $purpose,
                    'token_hash' => hash('sha256', $token),
                    'expires_at' => $expiresAt,
                ]);

                $this->audit->log($actor, $action, $invitation, [], [
                    'user_id' => $user->id,
                    'channel' => 'email',
                    'expires_at' => $expiresAt->toIso8601String(),
                ]);

                $emailPayload = [
                    'invitation' => $invitation,
                    'token' => $token,
                    'expires_at' => $expiresAt,
                ];

                return [
                    'invitation' => $invitation,
                    'code' => null,
                    'delivery' => 'email',
                ];
            }

            $code = (string) random_int(100000, 999999);

            /** @var UserInvitation $invitation */
            $invitation = UserInvitation::query()->create([
                'user_id' => $user->id,
                'purpose' => $purpose,
                'token_hash' => hash('sha256', $code),
                'expires_at' => $expiresAt,
            ]);

            $this->audit->log($actor, $action, $invitation, [], [
                'user_id' => $user->id,
                'channel' => 'staff_code',
                'expires_at' => $expiresAt->toIso8601String(),
            ]);

            return [
                'invitation' => $invitation,
                'code' => $code,
                'delivery' => 'staff_code',
            ];
        });

        if ($emailPayload !== null) {
            try {
                Mail::to($user->email)->send(new SetPasswordMail(
                    $user,
                    rtrim((string) config('app.url'), '/').'/set-password#'.$emailPayload['token'],
                    $emailPayload['expires_at'],
                ));
            } catch (Throwable) {
                $this->audit->log($actor, 'invitation.revoked', $emailPayload['invitation'], [
                    'reason' => 'email_failed',
                ]);
                $emailPayload['invitation']->delete();

                throw ValidationException::withMessages([
                    'email' => __('messages.invitations.email_failed'),
                ]);
            }
        }

        return $issued;
    }

    public function consumeToken(
        string $token,
        string $purpose = UserInvitation::PURPOSE_ACTIVATION,
    ): ?UserInvitation {
        return UserInvitation::query()
            ->where('token_hash', hash('sha256', $token))
            ->where('purpose', $purpose)
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->latest('id')
            ->first();
    }

    public function revokeAll(User $user, ?User $actor = null, string $reason = 'blocked'): void
    {
        DB::transaction(function () use ($user, $actor, $reason): void {
            $this->revokeActive($user, $actor, $reason);
        });
    }

    private function revokeActive(User $user, ?User $actor, string $reason): void
    {
        $active = $user->invitations()->whereNull('used_at')->get();

        foreach ($active as $invitation) {
            $this->audit->log($actor, 'invitation.revoked', $invitation, [
                'reason' => $reason,
            ]);

            $invitation->delete();
        }
    }
}
