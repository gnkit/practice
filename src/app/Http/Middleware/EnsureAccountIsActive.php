<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\UserStatus;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks pending and blocked accounts from reaching protected data.
 */
class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User) {
            if ($user->status === UserStatus::Pending) {
                return response()->json([
                    'message' => __('messages.auth.activation_required'),
                    'code' => 'activation_required',
                ], Response::HTTP_FORBIDDEN);
            }

            if ($user->status === UserStatus::Blocked) {
                return response()->json([
                    'message' => __('messages.auth.account_blocked'),
                    'code' => 'account_blocked',
                ], Response::HTTP_FORBIDDEN);
            }
        }

        return $next($request);
    }
}
