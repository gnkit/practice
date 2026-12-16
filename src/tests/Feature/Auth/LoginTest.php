<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_active_user_can_log_in(): void
    {
        $user = User::factory()->create(['password' => bcrypt('secret-password')]);
        $user->assignRole('student');

        $this->postJson('/api/v1/auth/login', [
            'iin' => $user->iin,
            'password' => 'secret-password',
        ])
            ->assertOk()
            ->assertJsonPath('data.user.iin', $user->iin)
            ->assertJsonPath('data.user.roles.0', 'student')
            ->assertJsonPath('data.user.must_change_password', false);
    }

    public function test_wrong_password_is_rejected(): void
    {
        $user = User::factory()->create(['password' => bcrypt('secret-password')]);

        $this->postJson('/api/v1/auth/login', [
            'iin' => $user->iin,
            'password' => 'wrong-password',
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'invalid_credentials');
    }

    public function test_unknown_iin_is_rejected(): void
    {
        $this->postJson('/api/v1/auth/login', [
            'iin' => '999999999999',
            'password' => 'secret-password',
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'invalid_credentials');
    }

    public function test_guest_api_request_without_accept_header_gets_json_401(): void
    {
        $this->withHeaders(['Accept' => 'text/html'])
            ->get('/api/v1/orders')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Unauthenticated.');

        $this->get('/api/v1/orders')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Unauthenticated.');
    }

    public function test_login_requires_a_twelve_digit_iin(): void
    {
        $this->postJson('/api/v1/auth/login', [
            'iin' => '123',
            'password' => 'secret-password',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('iin');
    }

    public function test_pending_user_is_asked_to_activate(): void
    {
        $user = User::factory()->pending()->create();

        $this->postJson('/api/v1/auth/login', [
            'iin' => $user->iin,
            'password' => 'secret-password',
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'invalid_credentials');
    }

    public function test_blocked_user_cannot_log_in(): void
    {
        $user = User::factory()->blocked()->create(['password' => bcrypt('secret-password')]);

        $this->postJson('/api/v1/auth/login', [
            'iin' => $user->iin,
            'password' => 'secret-password',
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'invalid_credentials');
    }

    public function test_user_with_temporary_password_must_change_it(): void
    {
        $user = User::factory()->mustChangePassword()->create([
            'password' => bcrypt('secret-password'),
        ]);

        $this->postJson('/api/v1/auth/login', [
            'iin' => $user->iin,
            'password' => 'secret-password',
        ])
            ->assertStatus(403)
            ->assertJsonPath('code', 'password_change_required')
            ->assertJsonPath('user.iin', $user->iin);
    }
}
