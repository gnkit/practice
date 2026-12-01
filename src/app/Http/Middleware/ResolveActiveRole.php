<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the session's active role before any policy or controller runs.
 *
 * The role is validated against the assigned set; a missing or stale value
 * falls back to the user's default role. There is no union fallback.
 */
final class ResolveActiveRole
{
    public const SESSION_KEY = 'auth.active_role';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return $next($request);
        }

        $role = $request->session()->get(self::SESSION_KEY);

        if (! is_string($role) || ! $user->hasRole($role)) {
            $role = $user->defaultActiveRole();

            if ($role !== null) {
                $request->session()->put(self::SESSION_KEY, $role);
            }
        }

        $user->setActiveRole($role);

        return $next($request);
    }
}
