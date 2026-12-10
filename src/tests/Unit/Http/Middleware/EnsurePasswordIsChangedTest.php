<?php

declare(strict_types=1);

namespace Tests\Unit\Http\Middleware;

use App\Http\Middleware\EnsurePasswordIsChanged;
use App\Models\User;
use Illuminate\Http\Request;
use Tests\TestCase;

class EnsurePasswordIsChangedTest extends TestCase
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

        return (new EnsurePasswordIsChanged)->handle(
            $request,
            fn () => response()->json(['ok' => true]),
        );
    }

    public function test_user_with_changed_password_passes_through(): void
    {
        $response = $this->invokeMiddleware($this->userWith(['must_change_password' => false]));

        $this->assertSame(200, $response->getStatusCode());
    }

    public function test_user_with_temporary_password_is_blocked(): void
    {
        $response = $this->invokeMiddleware($this->userWith(['must_change_password' => true]));

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame('password_change_required', json_decode((string) $response->getContent(), true)['code']);
    }
}
