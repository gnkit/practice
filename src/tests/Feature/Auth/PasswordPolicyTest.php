<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Models\UserInvitation;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class PasswordPolicyTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    private function invitationFor(User $user, string $code = '123456'): void
    {
        UserInvitation::query()->create([
            'user_id' => $user->id,
            'channel' => 'staff_code',
            'token_hash' => hash('sha256', $code),
            'expires_at' => now()->addDays(14),
            'sent_at' => now(),
        ]);
    }

    public function test_password_cannot_equal_the_iin(): void
    {
        $user = User::factory()->create(['iin' => '990101300123']);
        $user->syncRoles(['student']);
        $this->invitationFor($user);

        $this->postJson('/api/v1/auth/activate', [
            'iin' => '990101300123',
            'code' => '123456',
            'password' => '990101300123',
            'password_confirmation' => '990101300123',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('password');
    }

    public function test_password_cannot_equal_the_last_name(): void
    {
        $user = User::factory()->create([
            'iin' => '990101300124',
            'last_name' => 'Иванов',
            'first_name' => 'Иван',
        ]);
        $user->syncRoles(['student']);
        $this->invitationFor($user);

        $this->postJson('/api/v1/auth/activate', [
            'iin' => '990101300124',
            'code' => '123456',
            'password' => 'Иванов',
            'password_confirmation' => 'Иванов',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('password');
    }

    public function test_weak_password_is_rejected(): void
    {
        $user = User::factory()->create(['iin' => '990101300125']);
        $user->syncRoles(['student']);
        $this->invitationFor($user);

        $this->postJson('/api/v1/auth/activate', [
            'iin' => '990101300125',
            'code' => '123456',
            'password' => 'qwerty1234',
            'password_confirmation' => 'qwerty1234',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('password');
    }

    public function test_strong_password_is_accepted(): void
    {
        $user = User::factory()->create(['iin' => '990101300126']);
        $user->syncRoles(['student']);
        $this->invitationFor($user);

        $this->postJson('/api/v1/auth/activate', [
            'iin' => '990101300126',
            'code' => '123456',
            'password' => 'Sunrise-2026-Practice',
            'password_confirmation' => 'Sunrise-2026-Practice',
        ])
            ->assertOk();
    }

    public function test_change_password_rejects_own_email(): void
    {
        $user = $this->userWithRole('student');
        $user->forceFill(['email' => 'student@example.com', 'password' => bcrypt('current-pass')])->save();

        $this->actingAs($user)
            ->postJson('/api/v1/auth/password', [
                'current_password' => 'current-pass',
                'password' => 'student@example.com',
                'password_confirmation' => 'student@example.com',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('password');
    }

    public function test_change_password_rejects_weak_password(): void
    {
        $user = $this->userWithRole('student');
        $user->forceFill(['password' => bcrypt('current-pass')])->save();

        $this->actingAs($user)
            ->postJson('/api/v1/auth/password', [
                'current_password' => 'current-pass',
                'password' => '1234567890',
                'password_confirmation' => '1234567890',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('password');
    }
}
