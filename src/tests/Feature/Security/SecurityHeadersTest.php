<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Providers\AppServiceProvider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

/**
 * Nginx owns the response headers. The suite checks the running edge when it
 * is reachable from the test runner and always checks the production guard
 * (111, P2-8/P3-3).
 */
class SecurityHeadersTest extends TestCase
{
    public function test_security_headers_are_present_on_spa_and_api_routes(): void
    {
        $base = rtrim((string) env('SECURITY_HEADERS_BASE_URL', 'http://nginx'), '/');

        try {
            $responses = [
                'root' => Http::timeout(3)->get($base.'/'),
                'index' => Http::timeout(3)->get($base.'/index.html'),
                'health' => Http::timeout(3)->get($base.'/api/v1/health'),
            ];
        } catch (ConnectionException) {
            $this->markTestSkipped('nginx is not reachable from the test runner');
        }

        foreach ($responses as $route => $response) {
            $this->assertInstanceOf(Response::class, $response);
            $this->assertSame('nosniff', $response->header('X-Content-Type-Options'), $route);
            $this->assertSame('DENY', $response->header('X-Frame-Options'), $route);
            $this->assertSame(
                'strict-origin-when-cross-origin',
                $response->header('Referrer-Policy'),
                $route,
            );
            $this->assertStringContainsString(
                "default-src 'self'",
                $response->header('Content-Security-Policy'),
                $route,
            );
        }
    }

    public function test_production_refuses_debug_mode(): void
    {
        $this->app['env'] = 'production';
        config(['app.debug' => true, 'session.secure' => true]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('APP_DEBUG');

        (new AppServiceProvider($this->app))->boot();
    }

    public function test_production_refuses_an_insecure_session_cookie(): void
    {
        $this->app['env'] = 'production';
        config(['app.debug' => false, 'session.secure' => false]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('SESSION_SECURE_COOKIE');

        (new AppServiceProvider($this->app))->boot();
    }
}
