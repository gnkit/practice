<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ActivateRequest;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Models\UserInvitation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function login(LoginRequest $request): JsonResponse
    {
        $credentials = $request->validated();

        if (! Auth::guard('web')->attempt($credentials)) {
            // A pending account has no password yet, so the credentials can
            // never match. Tell the user to activate instead of "wrong password".
            $isPending = User::query()
                ->where('iin', $credentials['iin'])
                ->where('status', 'pending')
                ->exists();

            if ($isPending) {
                return response()->json([
                    'message' => 'Аккаунт не активирован. Введите одноразовый код.',
                    'code' => 'activation_required',
                ], 403);
            }

            return response()->json([
                'message' => 'Неверный ИИН или пароль.',
                'code' => 'invalid_credentials',
            ], 422);
        }

        /** @var User $user */
        $user = Auth::guard('web')->user();

        if ($user->status === 'pending') {
            Auth::guard('web')->logout();

            return response()->json([
                'message' => 'Аккаунт не активирован. Введите одноразовый код.',
                'code' => 'activation_required',
            ], 403);
        }

        if ($user->status === 'blocked') {
            Auth::guard('web')->logout();

            return response()->json([
                'message' => 'Аккаунт заблокирован.',
                'code' => 'account_blocked',
            ], 403);
        }

        if ($user->must_change_password) {
            return response()->json([
                'message' => 'Необходимо сменить пароль.',
                'code' => 'password_change_required',
                'user' => new UserResource($user->load('roles.permissions')),
            ], 403);
        }

        return response()->json([
            'data' => [
                'user' => new UserResource($user->load('roles.permissions')),
            ],
        ]);
    }

    public function activate(ActivateRequest $request): JsonResponse
    {
        $data = $request->validated();

        /** @var User|null $user */
        $user = User::query()->where('iin', $data['iin'])->first();

        if ($user === null) {
            return response()->json([
                'message' => 'Пользователь не найден.',
                'code' => 'user_not_found',
            ], 404);
        }

        $invitation = UserInvitation::query()
            ->where('user_id', $user->id)
            ->where('token_hash', hash('sha256', $data['code']))
            ->whereNull('used_at')
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->latest('id')
            ->first();

        if ($invitation === null) {
            return response()->json([
                'message' => 'Код недействителен или истёк.',
                'code' => 'invalid_activation_code',
            ], 422);
        }

        $user->forceFill([
            'password' => Hash::make($data['password']),
            'status' => 'active',
            'must_change_password' => false,
            'password_set_at' => now(),
        ])->save();

        $invitation->forceFill([
            'used_at' => now(),
        ])->save();

        Auth::guard('web')->login($user);

        return response()->json([
            'data' => [
                'user' => new UserResource($user->load('roles.permissions')),
            ],
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'data' => [
                'user' => new UserResource($user->load('roles.permissions')),
            ],
        ]);
    }

    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validated();

        if (! Hash::check($data['current_password'], (string) $user->password)) {
            return response()->json([
                'message' => 'Текущий пароль неверен.',
                'code' => 'invalid_current_password',
            ], 422);
        }

        $user->forceFill([
            'password' => Hash::make($data['password']),
            'must_change_password' => false,
            'password_set_at' => now(),
        ])->save();

        return response()->json([
            'message' => 'Пароль изменён.',
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json([
            'message' => 'Выход выполнен.',
        ]);
    }
}
