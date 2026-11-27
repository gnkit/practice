<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Forces a password change before any data route can be used.
 *
 * Password change, logout and "me" must stay reachable, otherwise the
 * user would be locked out of the only screen that can unblock them.
 */
class EnsurePasswordIsChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && (bool) $user->must_change_password) {
            return response()->json([
                'message' => __('messages.auth.password_change_required'),
                'code' => 'password_change_required',
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
