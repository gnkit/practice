<?php

declare(strict_types=1);

namespace App\Services\Auth;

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
        return DB::transaction(function () use ($user, $actor, $days, $action, $forceCode): array {
            $this->revokeActive($user, $actor);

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
            $forceCode = $forceCode || $user->status !== 'pending';

            if (! $forceCode && $user->email !== null) {
                $token = Str::random(64);

                /** @var UserInvitation $invitation */
                $invitation = UserInvitation::query()->create([
                    'user_id' => $user->id,
                    'token_hash' => hash('sha256', $token),
                    'expires_at' => $expiresAt,
                ]);

                try {
                    Mail::to($user->email)->send(new SetPasswordMail(
                        $user,
                        rtrim((string) config('app.url'), '/').'/set-password/'.$token,
                        $expiresAt,
                    ));
                } catch (Throwable) {
                    throw ValidationException::withMessages([
                        'email' => __('messages.invitations.email_failed'),
                    ]);
                }

                $this->audit->log($actor, $action, $invitation, [], [
                    'user_id' => $user->id,
                    'channel' => 'email',
                    'expires_at' => $expiresAt->toIso8601String(),
                ]);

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
    }

    public function consumeToken(string $token): ?UserInvitation
    {
        return UserInvitation::query()
            ->where('token_hash', hash('sha256', $token))
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->latest('id')
            ->first();
    }

    private function revokeActive(User $user, ?User $actor): void
    {
        $active = $user->invitations()->whereNull('used_at')->get();

        foreach ($active as $invitation) {
            $this->audit->log($actor, 'invitation.revoked', $invitation, [
                'reason' => 'reissued',
            ]);

            $invitation->delete();
        }
    }
}
