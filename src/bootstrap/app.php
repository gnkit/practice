<?php

declare(strict_types=1);

use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsurePasswordIsChanged;
use App\Http\Middleware\ResolveActiveRole;
use App\Http\Middleware\SetLocale;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();

        // The API has no named `login` route. Without this, Laravel resolves
        // the default guest redirect before the exception renderer runs and
        // a request without an Accept header fails with RouteNotFound (500).
        $middleware->redirectGuestsTo(
            static fn (Request $request): ?string => $request->is('api/*') ? null : route('login'),
        );

        // The request id must exist before the first log line and audit row,
        // so it runs before locale resolution and route middleware.
        $middleware->api(prepend: [AssignRequestId::class]);

        // Empty by default: nginx is the edge. A future load balancer sets
        // TRUSTED_PROXIES to its addresses; X-Forwarded-For is ignored until then.
        $trustedProxies = env('TRUSTED_PROXIES');

        if (is_string($trustedProxies) && trim($trustedProxies) !== '') {
            $middleware->trustProxies(at: array_values(array_filter(array_map(
                'trim',
                explode(',', $trustedProxies),
            ))));
        } elseif (is_array($trustedProxies)) {
            $middleware->trustProxies(at: $trustedProxies);
        }

        // Runs for every /api request before route middleware and controllers,
        // so validation and business messages use the requested locale.
        $middleware->api(append: [SetLocale::class]);

        $middleware->alias([
            'account.active' => EnsureAccountIsActive::class,
            'password.changed' => EnsurePasswordIsChanged::class,
            'active.role' => ResolveActiveRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // The API is SPA/JSON-only and has no named `login` web route. Keep
        // guests without an Accept header on the JSON 401 contract instead of
        // letting Laravel redirect to a missing route (500).
        $exceptions->render(function (AuthenticationException $exception, Request $request): ?JsonResponse {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'message' => __('Unauthenticated.'),
            ], 401);
        });
    })->create();
