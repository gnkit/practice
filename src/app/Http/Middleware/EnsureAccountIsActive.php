<?php

declare(strict_types=1);

namespace App\Http\Middleware;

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
            if ($user->status === 'pending') {
                return response()->json([
                    'message' => 'Аккаунт не активирован. Введите одноразовый код.',
                    'code' => 'activation_required',
                ], Response::HTTP_FORBIDDEN);
            }

            if ($user->status === 'blocked') {
                return response()->json([
                    'message' => 'Аккаунт заблокирован.',
                    'code' => 'account_blocked',
                ], Response::HTTP_FORBIDDEN);
            }
        }

        return $next($request);
    }
}
