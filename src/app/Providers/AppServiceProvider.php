<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Diary;
use App\Observers\DiaryObserver;
use App\Policies\ReportPolicy;
use App\Services\Ops\Heartbeat;
use App\Services\Ops\PhpConfigGuard;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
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

            if (trim((string) config('app.key')) === '') {
                throw new RuntimeException('APP_KEY must be set in production.');
            }

            if (trim((string) config('database.connections.mysql.password')) === '') {
                throw new RuntimeException('DB_PASSWORD must be set in production.');
            }

            $initialPassword = (string) config('auth.initial_password');

            if ($initialPassword === ''
                || mb_strlen($initialPassword) < 12
                || $initialPassword === 'Practice2026') {
                throw new RuntimeException(
                    'INITIAL_PASSWORD must be set to at least 12 characters and must not be the local placeholder.',
                );
            }

            if ((bool) config('auth.mail_invites_enabled')
                && ((string) config('mail.default') === 'log'
                    || (string) config('mail.mailers.smtp.host') === 'mailpit')) {
                Log::warning('MAIL_INVITES_ENABLED is on but the mail transport is local-only.', [
                    'mailer' => config('mail.default'),
                    'host' => config('mail.mailers.smtp.host'),
                ]);
            }
        }

        app(PhpConfigGuard::class)->assertSafeForFpm();

        Gate::define('viewReports', [ReportPolicy::class, 'view']);
        Gate::define('exportReports', [ReportPolicy::class, 'export']);

        Diary::observe(DiaryObserver::class);

        // Every queue worker (notifications, default, exports, imports) marks
        // itself while it loops. The container healthcheck reads this mark.
        Event::listen(Looping::class, static function (Looping $event): void {
            app(Heartbeat::class)->worker((string) $event->queue);
        });

        // Public auth endpoints: one IP budget shared by login and set-password.
        RateLimiter::for('auth-ip', static fn (Request $request): Limit => Limit::perMinute(
            (int) explode(',', (string) config('auth.throttle'))[0],
        )->by('auth-ip:'.$request->ip()));

        // Per-IIN budget: five attempts a minute and twenty an hour. The key
        // is a hash, so the cache never stores a raw IIN.
        RateLimiter::for('auth-account', static function (Request $request): array {
            $key = 'auth-account:'.sha1((string) $request->input('iin'));

            return [
                Limit::perMinute(max(1, (int) config('auth.account_attempts_per_minute')))->by($key),
                Limit::perHour(max(1, (int) config('auth.account_attempts_per_hour')))->by($key),
            ];
        });

        // One budget for every authenticated data route. The key is the user,
        // so a shared office IP cannot exhaust another user's budget.
        RateLimiter::for('api', static fn (Request $request): Limit => Limit::perMinute(
            (int) config('auth.api_throttle_per_minute', 120),
        )->by('api:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        // Bulk assignment is expensive: ten requests a minute per user.
        RateLimiter::for('bulk', static fn (Request $request): Limit => Limit::perMinute(10)
            ->by('bulk:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        // Full exports are a 512M job; allow five creations an hour.
        RateLimiter::for('report-export-create', static fn (Request $request): Limit => Limit::perHour(5)
            ->by('report-export-create:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        // Ten invitations per student per diary, not per student: a student
        // with one practice can look up at most ten IINs a day, while a fresh
        // diary (and every E2E run) starts with its own budget.
        RateLimiter::for('reviewer-invite-iin', static function (Request $request): Limit {
            // The limiter runs before route model binding in some stacks, so
            // accept both the bound model and the raw `{diary}` id.
            $diary = $request->route('diary');
            $diaryId = $diary instanceof Model
                ? (string) $diary->getKey()
                : (is_scalar($diary) ? (string) $diary : 'none');

            return Limit::perDay(10)->by(sprintf(
                'reviewer-invite-iin:%s:%s',
                (string) ($request->user()?->getAuthIdentifier() ?? $request->ip()),
                $diaryId,
            ));
        });
    }
}
