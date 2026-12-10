<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolveActiveRole;
use App\Http\Requests\Auth\ActivateRequest;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Http\Requests\Auth\SetPasswordRequest;
use App\Http\Requests\Auth\SwitchActiveRoleRequest;
use App\Http\Resources\AuthUserResource;
use App\Models\User;
use App\Models\UserInvitation;
use App\Services\AuditLogger;
use App\Support\UserSessions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function login(LoginRequest $request, AuditLogger $audit): JsonResponse
    {
        $credentials = $request->validated();
        /** @var string $iin */
        $iin = $credentials['iin'];

        if (! Auth::guard('web')->attempt($credentials)) {
            // A pending account has no password yet, so the credentials can
            // never match. Tell the user to activate instead of "wrong password".
            $candidate = User::query()->where('iin', $iin)->first();

            if ($candidate !== null && $candidate->status === 'pending') {
                $audit->log($candidate, 'auth.login_blocked', $candidate, [], [
                    'reason' => 'activation_required',
                ]);

                return response()->json([
                    'message' => __('messages.auth.activation_required'),
                    'code' => 'activation_required',
                ], 403);
            }

            $audit->record(null, 'auth.login_failed', User::class, null, [], [
                'iin' => $iin,
                'reason' => 'invalid_credentials',
            ]);

            return response()->json([
                'message' => __('messages.auth.invalid_credentials'),
                'code' => 'invalid_credentials',
            ], 422);
        }

        /** @var User $user */
        $user = Auth::guard('web')->user();

        if ($user->status === 'pending') {
            Auth::guard('web')->logout();
            $audit->log($user, 'auth.login_blocked', $user, [], [
                'reason' => 'activation_required',
            ]);

            return response()->json([
                'message' => __('messages.auth.activation_required'),
                'code' => 'activation_required',
            ], 403);
        }

        if ($user->status === 'blocked') {
            Auth::guard('web')->logout();
            $audit->log($user, 'auth.login_blocked', $user, [], [
                'reason' => 'account_blocked',
            ]);

            return response()->json([
                'message' => __('messages.auth.account_blocked'),
                'code' => 'account_blocked',
            ], 403);
        }

        if ($user->must_change_password) {
            $audit->log($user, 'auth.login', $user, [], ['reason' => 'password_change_required']);

            return response()->json([
                'message' => __('messages.auth.password_change_required'),
                'code' => 'password_change_required',
                'user' => new AuthUserResource($user),
            ], 403);
        }

        $audit->log($user, 'auth.login', $user);

        return response()->json([
            'data' => [
                'user' => new AuthUserResource($user),
            ],
        ]);
    }

    public function activate(ActivateRequest $request, AuditLogger $audit): JsonResponse
    {
        $data = $request->validated();

        /** @var array{error?: string, user?: User, invitation?: UserInvitation} $result */
        $result = DB::transaction(function () use ($data): array {
            /** @var User|null $user */
            $user = User::query()->where('iin', $data['iin'])->lockForUpdate()->first();

            if ($user === null) {
                return ['error' => 'user_not_found'];
            }

            if ($user->status === 'blocked') {
                return ['error' => 'account_blocked', 'user' => $user];
            }

            if ($user->status !== 'pending') {
                return ['error' => 'already_activated', 'user' => $user];
            }

            /** @var UserInvitation|null $invitation */
            $invitation = UserInvitation::query()
                ->where('user_id', $user->id)
                ->where('purpose', UserInvitation::PURPOSE_ACTIVATION)
                ->where('token_hash', hash('sha256', $data['code']))
                ->whereNull('used_at')
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->first();

            if ($invitation === null) {
                return ['error' => 'invalid_activation_code', 'user' => $user];
            }

            $updated = UserInvitation::query()
                ->whereKey($invitation->id)
                ->whereNull('used_at')
                ->update(['used_at' => now()]);

            if ($updated !== 1) {
                return ['error' => 'invalid_activation_code', 'user' => $user];
            }

            $user->forceFill([
                'password' => Hash::make($data['password']),
                'status' => 'active',
                'must_change_password' => false,
            ])->save();

            return ['user' => $user, 'invitation' => $invitation];
        });

        $user = $result['user'] ?? null;

        if ($user === null) {
            return response()->json([
                'message' => __('messages.auth.user_not_found'),
                'code' => 'user_not_found',
            ], 404);
        }

        if (($result['error'] ?? null) === 'account_blocked') {
            $audit->log($user, 'auth.login_blocked', $user, [], ['reason' => 'account_blocked']);

            return response()->json([
                'message' => __('messages.auth.account_blocked'),
                'code' => 'account_blocked',
            ], 403);
        }

        if (($result['error'] ?? null) === 'already_activated') {
            return response()->json([
                'message' => __('messages.auth.already_activated'),
                'code' => 'already_activated',
            ], 422);
        }

        if (($result['error'] ?? null) === 'invalid_activation_code') {
            $audit->log($user, 'auth.activation_failed', $user);

            return response()->json([
                'message' => __('messages.auth.invalid_activation_code'),
                'code' => 'invalid_activation_code',
            ], 422);
        }

        Auth::guard('web')->login($user);

        $audit->log($user, 'auth.activated', $user, [], [
            'invitation_id' => $result['invitation']->id ?? null,
        ]);

        return response()->json([
            'data' => [
                'user' => new AuthUserResource($user),
            ],
        ]);
    }

    public function resetPassword(ResetPasswordRequest $request, AuditLogger $audit): JsonResponse
    {
        $data = $request->validated();

        /** @var array{error?: string, user?: User, invitation?: UserInvitation} $result */
        $result = DB::transaction(function () use ($data): array {
            /** @var User|null $user */
            $user = User::query()->where('iin', $data['iin'])->lockForUpdate()->first();

            if ($user === null) {
                return ['error' => 'user_not_found'];
            }

            if ($user->status === 'blocked') {
                return ['error' => 'account_blocked', 'user' => $user];
            }

            if ($user->status !== 'active') {
                return ['error' => 'not_activated', 'user' => $user];
            }

            /** @var UserInvitation|null $invitation */
            $invitation = UserInvitation::query()
                ->where('user_id', $user->id)
                ->where('purpose', UserInvitation::PURPOSE_PASSWORD_RESET)
                ->where('token_hash', hash('sha256', $data['code']))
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
                'password' => Hash::make($data['password']),
                'must_change_password' => false,
            ])->save();

            UserSessions::revoke($user);

            return ['user' => $user, 'invitation' => $invitation];
        });

        $user = $result['user'] ?? null;

        if ($user === null) {
            return response()->json([
                'message' => __('messages.auth.user_not_found'),
                'code' => 'user_not_found',
            ], 404);
        }

        if (($result['error'] ?? null) === 'account_blocked') {
            $audit->log($user, 'auth.password_reset_failed', $user, [], ['reason' => 'account_blocked']);

            return response()->json([
                'message' => __('messages.auth.account_blocked'),
                'code' => 'account_blocked',
            ], 403);
        }

        if (($result['error'] ?? null) === 'not_activated') {
            return response()->json([
                'message' => __('messages.auth.activation_required'),
                'code' => 'activation_required',
            ], 422);
        }

        if (($result['error'] ?? null) === 'invalid_reset_code') {
            $audit->log($user, 'auth.password_reset_failed', $user);

            return response()->json([
                'message' => __('messages.auth.invalid_activation_code'),
                'code' => 'invalid_reset_code',
            ], 422);
        }

        $audit->log($user, 'auth.password_reset', $user, [], [
            'invitation_id' => $result['invitation']->id ?? null,
        ]);

        return response()->json([
            'message' => __('messages.auth.password_changed'),
        ]);
    }

    public function setPassword(SetPasswordRequest $request, AuditLogger $audit): JsonResponse
    {
        $data = $request->validated();

        /** @var array{invitation?: UserInvitation, user?: User, error?: string} $result */
        $result = DB::transaction(function () use ($data): array {
            /** @var UserInvitation|null $invitation */
            $invitation = UserInvitation::query()
                ->where('token_hash', hash('sha256', (string) $data['token']))
                ->where('purpose', UserInvitation::PURPOSE_ACTIVATION)
                ->whereNull('used_at')
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->first();

            if ($invitation === null || $invitation->user === null) {
                return ['error' => 'invalid_invitation'];
            }

            $user = $invitation->user;

            if ($user->status !== 'pending') {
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
                'password' => Hash::make((string) $data['password']),
                'status' => 'active',
                'must_change_password' => false,
            ])->save();

            return ['invitation' => $invitation, 'user' => $user];
        });

        if (($result['error'] ?? null) === 'invalid_invitation'
            || ! isset($result['user'])
            || ! isset($result['invitation'])) {
            return response()->json([
                'message' => __('messages.auth.invalid_invitation'),
                'code' => 'invalid_invitation',
            ], 422);
        }

        if (($result['error'] ?? null) === 'already_activated') {
            return response()->json([
                'message' => __('messages.auth.already_activated'),
                'code' => 'already_activated',
            ], 422);
        }

        $user = $result['user'];
        $invitation = $result['invitation'];

        Auth::guard('web')->login($user);

        $audit->log($user, 'auth.activated', $user, [], [
            'invitation_id' => $invitation->id,
            'channel' => 'email',
        ]);

        return response()->json([
            'data' => [
                'user' => new AuthUserResource($user),
            ],
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'data' => [
                'user' => new AuthUserResource($user),
            ],
        ]);
    }

    public function switchRole(
        SwitchActiveRoleRequest $request,
        AuditLogger $audit,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        $role = (string) $request->validated('role');

        if (! $user->hasRole($role)) {
            return response()->json([
                'message' => __('messages.auth.role_not_assigned'),
                'code' => 'role_not_assigned',
            ], 422);
        }

        $from = $user->activeRole();

        if ($from !== $role) {
            $request->session()->put(ResolveActiveRole::SESSION_KEY, $role);
            $user->setActiveRole($role);

            $audit->log($user, 'user.active_role_changed', $user, [
                'active_role' => $from,
            ], [
                'active_role' => $role,
            ]);
        }

        return response()->json([
            'data' => [
                'user' => new AuthUserResource($user),
            ],
        ]);
    }

    public function changePassword(
        ChangePasswordRequest $request,
        AuditLogger $audit,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validated();

        if (! Hash::check($data['current_password'], (string) $user->password)) {
            $audit->log($user, 'auth.password_change_failed', $user);

            return response()->json([
                'message' => __('messages.auth.invalid_current_password'),
                'code' => 'invalid_current_password',
            ], 422);
        }

        $user->forceFill([
            'password' => Hash::make($data['password']),
            'must_change_password' => false,
        ])->save();

        $currentSession = $request->session()->getId();

        DB::table('sessions')
            ->where('user_id', $user->id)
            ->where('id', '!=', $currentSession)
            ->delete();

        $audit->log($user, 'auth.password_changed', $user);

        return response()->json([
            'message' => __('messages.auth.password_changed'),
        ]);
    }

    public function logout(Request $request, AuditLogger $audit): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user !== null) {
            $audit->log($user, 'auth.logout', $user);
        }

        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json([
            'message' => __('messages.auth.logout'),
        ]);
    }
}
