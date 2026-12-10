<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginThrottleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_sixth_attempt_for_one_iin_returns_429_with_retry_after(): void
    {
        $user = User::factory()->create(['password' => bcrypt('secret-password')]);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/v1/auth/login', [
                'iin' => $user->iin,
                'password' => 'wrong-password',
            ])->assertStatus(422);
        }

        $response = $this->postJson('/api/v1/auth/login', [
            'iin' => $user->iin,
            'password' => 'wrong-password',
        ])->assertStatus(429);

        $this->assertNotNull($response->headers->get('Retry-After'));

        // A different IIN still reaches the credential check on the same IP.
        $other = User::factory()->create(['password' => bcrypt('secret-password')]);

        $this->postJson('/api/v1/auth/login', [
            'iin' => $other->iin,
            'password' => 'wrong-password',
        ])->assertStatus(422);
    }

    public function test_successful_login_still_counts_towards_the_window(): void
    {
        $user = User::factory()->create([
            'password' => bcrypt('secret-password'),
            'must_change_password' => false,
        ]);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/v1/auth/login', [
                'iin' => $user->iin,
                'password' => 'wrong-password',
            ])->assertStatus(422);
        }

        $this->postJson('/api/v1/auth/login', [
            'iin' => $user->iin,
            'password' => 'secret-password',
        ])->assertStatus(429);
    }
}
