<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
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

    public function test_password_cannot_equal_the_iin(): void
    {
        $user = $this->userWithRole('student', ['iin' => '990101300123']);

        $this->change($user, '990101300123')
            ->assertStatus(422)
            ->assertJsonValidationErrors('password');
    }

    public function test_password_cannot_equal_the_last_name(): void
    {
        $user = $this->userWithRole('student', [
            'iin' => '990101300124',
            'last_name' => 'Иванов',
            'first_name' => 'Иван',
        ]);

        $this->change($user, 'Иванов')
            ->assertStatus(422)
            ->assertJsonValidationErrors('password');
    }

    public function test_weak_password_is_rejected(): void
    {
        $user = $this->userWithRole('student', ['iin' => '990101300125']);

        $this->change($user, 'qwerty1234')
            ->assertStatus(422)
            ->assertJsonValidationErrors('password');
    }

    public function test_strong_password_is_accepted(): void
    {
        $user = $this->userWithRole('student', ['iin' => '990101300126']);

        $this->change($user, 'Sunrise-2026-Practice')->assertOk();
    }

    public function test_change_password_rejects_own_email(): void
    {
        $user = $this->userWithRole('student');
        $user->forceFill(['email' => 'student@example.com'])->save();

        $this->change($user, 'student@example.com')
            ->assertStatus(422)
            ->assertJsonValidationErrors('password');
    }

    public function test_change_password_rejects_weak_password(): void
    {
        $user = $this->userWithRole('student');

        $this->change($user, '1234567890')
            ->assertStatus(422)
            ->assertJsonValidationErrors('password');
    }

    private function change(User $user, string $password): TestResponse
    {
        $user->forceFill(['password' => bcrypt('current-pass')])->save();

        return $this->actingAs($user)->postJson('/api/v1/auth/password', [
            'current_password' => 'current-pass',
            'password' => $password,
            'password_confirmation' => $password,
        ]);
    }
}
