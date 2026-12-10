<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Models\UserInvitation;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SessionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/v1/auth/me')->assertStatus(401);
    }

    public function test_me_returns_the_current_user_with_roles(): void
    {
        $user = User::factory()->create();
        $user->assignRole('teacher');

        $this->actingAs($user)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.user.roles.0', 'teacher')
            ->assertJsonPath('data.user.role_labels.teacher', 'Преподаватель');
    }

    public function test_blocked_user_cannot_read_me(): void
    {
        $user = User::factory()->blocked()->create();

        $this->actingAs($user)
            ->getJson('/api/v1/auth/me')
            ->assertStatus(403)
            ->assertJsonPath('code', 'account_blocked');
    }

    public function test_pending_user_cannot_read_me(): void
    {
        $user = User::factory()->pending()->create();

        $this->actingAs($user)
            ->getJson('/api/v1/auth/me')
            ->assertStatus(403)
            ->assertJsonPath('code', 'activation_required');
    }

    public function test_user_can_log_out(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/api/v1/auth/logout')
            ->assertOk();

        $this->assertGuest('web');
    }

    public function test_logout_is_available_for_a_blocked_user(): void
    {
        $user = User::factory()->blocked()->create();

        $this->actingAs($user)
            ->postJson('/api/v1/auth/logout')
            ->assertOk();
    }

    public function test_login_regenerates_the_session_id(): void
    {
        $user = User::factory()->create(['password' => bcrypt('secret-password')]);
        $user->assignRole('student');

        $this->get('/sanctum/csrf-cookie');
        $before = session()->getId();

        $this->postJson('/api/v1/auth/login', [
            'iin' => $user->iin,
            'password' => 'secret-password',
        ])->assertOk();

        $this->assertNotSame($before, session()->getId());
    }

    public function test_activation_regenerates_the_session_id(): void
    {
        $user = User::factory()->pending()->create();
        $user->assignRole('student');

        UserInvitation::query()->create([
            'user_id' => $user->id,
            'purpose' => UserInvitation::PURPOSE_ACTIVATION,
            'token_hash' => hash('sha256', '123456'),
            'expires_at' => now()->addDay(),
        ]);

        $this->get('/sanctum/csrf-cookie');
        $before = session()->getId();

        $this->postJson('/api/v1/auth/activate', [
            'iin' => $user->iin,
            'code' => '123456',
            'password' => 'Autumn-Practice-2026',
            'password_confirmation' => 'Autumn-Practice-2026',
        ])->assertOk();

        $this->assertNotSame($before, session()->getId());
    }

    public function test_set_password_regenerates_the_session_id(): void
    {
        $user = User::factory()->pending()->create();
        $user->assignRole('student');
        $token = str_repeat('a', 64);

        UserInvitation::query()->create([
            'user_id' => $user->id,
            'purpose' => UserInvitation::PURPOSE_ACTIVATION,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDay(),
        ]);

        $this->get('/sanctum/csrf-cookie');
        $before = session()->getId();

        $this->postJson('/api/v1/auth/set-password', [
            'token' => $token,
            'password' => 'Autumn-Practice-2026',
            'password_confirmation' => 'Autumn-Practice-2026',
        ])->assertOk();

        $this->assertNotSame($before, session()->getId());
    }
}
