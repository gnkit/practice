<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Users\IssueInvitationRequest;
use App\Models\User;
use App\Models\UserInvitation;
use App\Services\AuditLogger;
use App\Services\Auth\AccountInvitationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class UserInvitationController extends Controller
{
    public function store(
        IssueInvitationRequest $request,
        User $user,
        AccountInvitationService $service,
    ): JsonResponse {
        return $this->issued($service->issue(
            $user,
            $request->user(),
            (int) ($request->validated('days') ?? 14),
            'invitation.issued',
            $request->validated('delivery') === 'code',
        ));
    }

    public function resend(
        IssueInvitationRequest $request,
        User $user,
        AccountInvitationService $service,
    ): JsonResponse {
        return $this->issued($service->issue(
            $user,
            $request->user(),
            (int) ($request->validated('days') ?? 14),
            'invitation.resent',
            $request->validated('delivery') === 'code',
        ));
    }

    public function destroy(UserInvitation $invitation, AuditLogger $audit): Response|JsonResponse
    {
        $this->authorize('invite', $invitation->user);

        if ($invitation->used_at !== null) {
            return response()->json([
                'message' => __('messages.users.invitation_used'),
                'code' => 'invitation_used',
            ], Response::HTTP_CONFLICT);
        }

        $audit->log(request()->user(), 'invitation.revoked', $invitation);
        $invitation->delete();

        return response()->noContent();
    }

    /**
     * @param  array{invitation: UserInvitation, code: string|null, delivery: string}  $issued
     */
    private function issued(array $issued): JsonResponse
    {
        $invitation = $issued['invitation'];

        return response()->json([
            'data' => [
                'id' => $invitation->id,
                'code' => $issued['code'],
                'delivery' => $issued['delivery'],
                'expires_at' => $invitation->expires_at?->toIso8601String(),
            ],
        ], Response::HTTP_CREATED);
    }
}
