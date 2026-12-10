<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\UserInvitation;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class ActivateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function invitation(User $user, string $code = '123456', array $overrides = []): UserInvitation
    {
        return UserInvitation::query()->create(array_merge([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $code),
            'expires_at' => now()->addDays(14),
        ], $overrides));
    }

    public function test_pending_user_can_activate_with_a_valid_code(): void
    {
        $user = User::factory()->pending()->create();
        $user->assignRole('student');
        $invitation = $this->invitation($user);

        $this->postJson('/api/v1/auth/activate', [
            'iin' => $user->iin,
            'code' => '123456',
            'password' => 'brand-new-password',
            'password_confirmation' => 'brand-new-password',
        ])
            ->assertOk()
            ->assertJsonPath('data.user.status', 'active')
            ->assertJsonPath('data.user.roles.0', 'student');

        $user->refresh();

        $this->assertSame(UserStatus::Active, $user->status);
        $this->assertFalse((bool) $user->must_change_password);
        $this->assertTrue(Hash::check('brand-new-password', (string) $user->password));

        $this->assertNotNull($invitation->fresh()->used_at);
    }

    public function test_code_cannot_be_used_twice(): void
    {
        $user = User::factory()->pending()->create();
        $this->invitation($user);

        $payload = [
            'iin' => $user->iin,
            'code' => '123456',
            'password' => 'brand-new-password',
            'password_confirmation' => 'brand-new-password',
        ];

        $this->postJson('/api/v1/auth/activate', $payload)->assertOk();

        $this->postJson('/api/v1/auth/activate', [
            'iin' => $user->iin,
            'code' => '123456',
            'password' => 'another-password',
            'password_confirmation' => 'another-password',
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'already_activated');
    }

    public function test_expired_code_is_rejected(): void
    {
        $user = User::factory()->pending()->create();
        $this->invitation($user, overrides: ['expires_at' => now()->subDay()]);

        $this->postJson('/api/v1/auth/activate', [
            'iin' => $user->iin,
            'code' => '123456',
            'password' => 'brand-new-password',
            'password_confirmation' => 'brand-new-password',
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'invalid_activation_code');

        $this->assertSame(UserStatus::Pending, $user->fresh()->status);
    }

    public function test_used_code_is_rejected(): void
    {
        $user = User::factory()->pending()->create();
        $this->invitation($user, overrides: ['used_at' => now()]);

        $this->postJson('/api/v1/auth/activate', [
            'iin' => $user->iin,
            'code' => '123456',
            'password' => 'brand-new-password',
            'password_confirmation' => 'brand-new-password',
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'invalid_activation_code');
    }

    public function test_wrong_code_is_rejected(): void
    {
        $user = User::factory()->pending()->create();
        $this->invitation($user);

        $this->postJson('/api/v1/auth/activate', [
            'iin' => $user->iin,
            'code' => '000000',
            'password' => 'brand-new-password',
            'password_confirmation' => 'brand-new-password',
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'invalid_activation_code');
    }

    public function test_unknown_user_is_rejected(): void
    {
        $this->postJson('/api/v1/auth/activate', [
            'iin' => '999999999999',
            'code' => '123456',
            'password' => 'brand-new-password',
            'password_confirmation' => 'brand-new-password',
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'invalid_activation_code');
    }

    public function test_short_password_is_rejected(): void
    {
        $user = User::factory()->pending()->create();
        $this->invitation($user);

        $this->postJson('/api/v1/auth/activate', [
            'iin' => $user->iin,
            'code' => '123456',
            'password' => 'short',
            'password_confirmation' => 'short',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('password');
    }

    public function test_blocked_user_cannot_activate(): void
    {
        $user = User::factory()->blocked()->create();
        $invitation = $this->invitation($user);

        $this->postJson('/api/v1/auth/activate', [
            'iin' => $user->iin,
            'code' => '123456',
            'password' => 'brand-new-password',
            'password_confirmation' => 'brand-new-password',
        ])
            ->assertStatus(403)
            ->assertJsonPath('code', 'account_blocked');

        $this->assertNull($invitation->fresh()->used_at);
        $this->assertSame(UserStatus::Blocked, $user->fresh()->status);
    }

    public function test_active_user_cannot_use_activation(): void
    {
        $user = User::factory()->create();
        $this->invitation($user);

        $this->postJson('/api/v1/auth/activate', [
            'iin' => $user->iin,
            'code' => '123456',
            'password' => 'brand-new-password',
            'password_confirmation' => 'brand-new-password',
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'already_activated');
    }

    public function test_sixth_wrong_code_is_rate_limited_per_account(): void
    {
        $user = User::factory()->pending()->create();
        $user->assignRole('student');
        $this->invitation($user);

        $payload = [
            'iin' => $user->iin,
            'code' => '000000',
            'password' => 'brand-new-password',
            'password_confirmation' => 'brand-new-password',
        ];

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson('/api/v1/auth/activate', $payload)->assertStatus(422);
        }

        $this->postJson('/api/v1/auth/activate', $payload)
            ->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertJsonPath('code', 'too_many_attempts');

        // Only the five attempts that actually checked the code are audited.
        $this->assertDatabaseCount('audit_logs', 5);
        $this->assertSame(
            5,
            AuditLog::query()->where('action', 'auth.activation_failed')->count(),
        );
    }

    public function test_valid_code_is_rejected_while_the_account_code_budget_is_spent(): void
    {
        $user = User::factory()->pending()->create();
        $user->assignRole('student');
        $this->invitation($user);

        $key = 'auth-code-user:'.$user->id.':activation';
        for ($attempt = 0; $attempt < 5; $attempt++) {
            RateLimiter::hit($key, 900);
        }

        $payload = [
            'iin' => $user->iin,
            'code' => '123456',
            'password' => 'brand-new-password',
            'password_confirmation' => 'brand-new-password',
        ];

        $this->postJson('/api/v1/auth/activate', $payload)
            ->assertStatus(429)
            ->assertJsonPath('code', 'too_many_attempts')
            ->assertHeader('Retry-After');

        $this->travel(16)->minutes();

        $this->postJson('/api/v1/auth/activate', $payload)->assertOk();
    }

    public function test_code_budgets_are_isolated_per_iin(): void
    {
        $first = User::factory()->pending()->create();
        $first->assignRole('student');
        $this->invitation($first, code: '111111');

        $second = User::factory()->pending()->create();
        $second->assignRole('student');
        $this->invitation($second, code: '222222');

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/v1/auth/activate', [
                'iin' => $first->iin,
                'code' => '000000',
                'password' => 'brand-new-password',
                'password_confirmation' => 'brand-new-password',
            ])->assertStatus(422);
        }

        $this->postJson('/api/v1/auth/activate', [
            'iin' => $first->iin,
            'code' => '111111',
            'password' => 'brand-new-password',
            'password_confirmation' => 'brand-new-password',
        ])->assertStatus(429);

        $this->postJson('/api/v1/auth/activate', [
            'iin' => $second->iin,
            'code' => '222222',
            'password' => 'brand-new-password',
            'password_confirmation' => 'brand-new-password',
        ])->assertOk();
    }
}
