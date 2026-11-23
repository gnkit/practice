<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Users\IssueInvitationRequest;
use App\Models\User;
use App\Models\UserInvitation;
use App\Services\AuditLogger;
use App\Support\Settings\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class UserInvitationController extends Controller
{
    public function store(
        IssueInvitationRequest $request,
        User $user,
        AuditLogger $audit,
    ): JsonResponse {
        [$invitation, $code] = $this->issue($request, $user, $audit);

        return $this->issued($invitation, $code);
    }

    public function resend(
        IssueInvitationRequest $request,
        User $user,
        AuditLogger $audit,
    ): JsonResponse {
        [$invitation, $code] = $this->issue($request, $user, $audit, resent: true);

        return $this->issued($invitation, $code);
    }

    public function destroy(UserInvitation $invitation, AuditLogger $audit): Response|JsonResponse
    {
        $this->authorize('invite', $invitation->user);

        if ($invitation->used_at !== null) {
            return response()->json([
                'message' => 'Код уже использован.',
                'code' => 'invitation_used',
            ], Response::HTTP_CONFLICT);
        }

        if ($invitation->revoked_at === null) {
            $invitation->forceFill(['revoked_at' => now()])->save();
            $audit->log(request()->user(), 'invitation.revoked', $invitation);
        }

        return response()->noContent();
    }

    private function issued(UserInvitation $invitation, string $code): JsonResponse
    {
        return response()->json([
            'data' => [
                'id' => $invitation->id,
                'code' => $code,
                'channel' => $invitation->channel,
                'expires_at' => $invitation->expires_at?->toIso8601String(),
            ],
        ], Response::HTTP_CREATED);
    }

    /**
     * Issues a new code and revokes every still-active code of the user.
     * The plain code lives only in memory: it is returned once and never stored.
     *
     * @return array{0: UserInvitation, 1: string}
     */
    private function issue(
        IssueInvitationRequest $request,
        User $user,
        AuditLogger $audit,
        bool $resent = false,
    ): array {
        $data = $request->validated();
        $code = (string) random_int(100000, 999999);
        $days = (int) ($data['days'] ?? Settings::int('auth.activation_code_ttl_days', 14));

        UserInvitation::query()
            ->where('user_id', $user->id)
            ->whereNull('used_at')
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);

        $invitation = UserInvitation::query()->create([
            'user_id' => $user->id,
            'channel' => (string) ($data['channel'] ?? 'staff_code'),
            'destination' => $data['destination'] ?? null,
            'token_hash' => hash('sha256', $code),
            'expires_at' => now()->addDays($days),
            'sent_by' => $request->user()?->id,
            'sent_at' => now(),
        ]);

        $audit->log(
            $request->user(),
            $resent ? 'invitation.resent' : 'invitation.issued',
            $invitation,
            [],
            ['user_id' => $user->id, 'expires_at' => $invitation->expires_at?->toIso8601String()],
        );

        return [$invitation, $code];
    }
}
