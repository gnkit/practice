<?php

declare(strict_types=1);

namespace Tests\Unit\Http\Middleware;

use App\Http\Middleware\EnsureAccountIsActive;
use App\Models\User;
use Illuminate\Http\Request;
use Tests\TestCase;

class EnsureAccountIsActiveTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    private function userWith(array $attributes): User
    {
        $user = new User;
        $user->forceFill($attributes);

        return $user;
    }

    private function invokeMiddleware(User $user)
    {
        $request = Request::create('/api/v1/protected');
        $request->setUserResolver(fn () => $user);

        return (new EnsureAccountIsActive)->handle(
            $request,
            fn () => response()->json(['ok' => true]),
        );
    }

    public function test_active_user_passes_through(): void
    {
        $response = $this->invokeMiddleware($this->userWith(['status' => 'active']));

        $this->assertSame(200, $response->getStatusCode());
    }

    public function test_pending_user_is_blocked(): void
    {
        $response = $this->invokeMiddleware($this->userWith(['status' => 'pending']));

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame('activation_required', json_decode((string) $response->getContent(), true)['code']);
    }

    public function test_blocked_user_is_blocked(): void
    {
        $response = $this->invokeMiddleware($this->userWith(['status' => 'blocked']));

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame('account_blocked', json_decode((string) $response->getContent(), true)['code']);
    }

    public function test_guest_passes_through_the_middleware(): void
    {
        $request = Request::create('/api/v1/protected');
        $request->setUserResolver(fn () => null);

        $response = (new EnsureAccountIsActive)->handle(
            $request,
            fn () => response()->json(['ok' => true]),
        );

        $this->assertSame(200, $response->getStatusCode());
    }
}
