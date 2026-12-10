<?php

namespace App\Providers;

use App\Policies\ReportPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (app()->environment('production')) {
            if ((bool) config('app.debug')) {
                throw new RuntimeException('APP_DEBUG must be false in production.');
            }

            if (! (bool) config('session.secure')) {
                throw new RuntimeException('SESSION_SECURE_COOKIE must be true in production.');
            }
        }

        Gate::define('viewReports', [ReportPolicy::class, 'view']);
        Gate::define('exportReports', [ReportPolicy::class, 'export']);

        // Public auth endpoints: one IP budget shared by all four routes, plus
        // a per-IIN budget for the six-digit codes that survives IP changes.
        RateLimiter::for('auth-ip', static fn (Request $request): Limit => Limit::perMinute(
            (int) explode(',', (string) config('auth.throttle'))[0],
        )->by('auth-ip:'.$request->ip()));

        // The controller owns the strict per-account window (5 per 15 min);
        // this middleware only caps a rapid burst and lets the sixth request
        // reach the controller's localized 429 payload.
        RateLimiter::for('auth-code', static fn (Request $request): Limit => Limit::perMinute(
            max(1, (int) config('auth.code_attempts') * 2),
        )->by('auth-code:'.sha1((string) $request->input('iin'))));
    }
}
