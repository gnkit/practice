<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Models\UserInvitation;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class AuthAuditTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_successful_login_is_audited(): void
    {
        $user = $this->userWithRole('student');
        $user->forceFill(['password' => bcrypt('secret-password')])->save();

        $this->postJson('/api/v1/auth/login', [
            'iin' => $user->iin,
            'password' => 'secret-password',
        ])->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'auth.login',
            'entity_id' => $user->id,
        ]);
    }

    public function test_failed_login_is_audited(): void
    {
        $user = $this->userWithRole('student');
        $user->forceFill(['password' => bcrypt('secret-password')])->save();

        $this->postJson('/api/v1/auth/login', [
            'iin' => $user->iin,
            'password' => 'wrong-password',
        ])->assertStatus(422);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'auth.login_failed',
            'user_id' => null,
        ]);
    }

    public function test_blocked_login_is_audited(): void
    {
        $user = $this->userWithRole('student');
        $user->forceFill([
            'password' => bcrypt('secret-password'),
            'status' => 'blocked',
        ])->save();

        $this->postJson('/api/v1/auth/login', [
            'iin' => $user->iin,
            'password' => 'secret-password',
        ])->assertStatus(403);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'auth.login_blocked',
            'entity_id' => $user->id,
        ]);
    }

    public function test_activation_is_audited(): void
    {
        $user = User::factory()->pending()->create();
        $user->syncRoles(['student']);

        UserInvitation::query()->create([
            'user_id' => $user->id,
            'channel' => 'staff_code',
            'token_hash' => hash('sha256', '654321'),
            'expires_at' => now()->addDays(14),
            'sent_at' => now(),
        ]);

        $this->postJson('/api/v1/auth/activate', [
            'iin' => $user->iin,
            'code' => '654321',
            'password' => 'Sunrise-2026-Practice',
            'password_confirmation' => 'Sunrise-2026-Practice',
        ])->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'auth.activated',
            'entity_id' => $user->id,
        ]);
    }

    public function test_password_change_is_audited(): void
    {
        $user = $this->userWithRole('student');
        $user->forceFill(['password' => bcrypt('current-pass')])->save();

        $this->actingAs($user)
            ->postJson('/api/v1/auth/password', [
                'current_password' => 'current-pass',
                'password' => 'Sunrise-2026-Practice',
                'password_confirmation' => 'Sunrise-2026-Practice',
            ])
            ->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'auth.password_changed',
            'entity_id' => $user->id,
        ]);
    }

    public function test_failed_password_change_is_audited(): void
    {
        $user = $this->userWithRole('student');
        $user->forceFill(['password' => bcrypt('current-pass')])->save();

        $this->actingAs($user)
            ->postJson('/api/v1/auth/password', [
                'current_password' => 'wrong-pass',
                'password' => 'Sunrise-2026-Practice',
                'password_confirmation' => 'Sunrise-2026-Practice',
            ])
            ->assertStatus(422);

        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.password_change_failed']);
    }

    public function test_logout_is_audited(): void
    {
        $user = $this->userWithRole('student');

        $this->actingAs($user)->postJson('/api/v1/auth/logout')->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'auth.logout',
            'entity_id' => $user->id,
        ]);
    }
}
