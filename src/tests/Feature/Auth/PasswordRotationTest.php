<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class PasswordRotationTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    private function sessionFor(User $user): void
    {
        DB::table('sessions')->insert([
            'id' => 'session-'.$user->id,
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'phpunit',
            'payload' => 'payload',
            'last_activity' => time(),
        ]);
    }

    public function test_command_flags_active_users_and_drops_their_sessions(): void
    {
        $admin = $this->userWithRole('admin');
        $student = $this->userWithRole('student');
        $pending = User::factory()->pending()->create();
        $pending->assignRole('student');

        $this->sessionFor($student);

        $this->artisan('users:require-password-change')->assertExitCode(0);

        $this->assertTrue((bool) $admin->refresh()->must_change_password);
        $this->assertTrue((bool) $student->refresh()->must_change_password);
        $this->assertFalse((bool) $pending->refresh()->must_change_password);
        $this->assertDatabaseCount('sessions', 0);
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.password_rotation_required']);
    }

    public function test_command_can_skip_admins(): void
    {
        $admin = $this->userWithRole('admin');
        $student = $this->userWithRole('student');

        $this->artisan('users:require-password-change', ['--except-admin' => true])
            ->assertExitCode(0);

        $this->assertFalse((bool) $admin->refresh()->must_change_password);
        $this->assertTrue((bool) $student->refresh()->must_change_password);
    }

    public function test_command_can_target_one_role(): void
    {
        $student = $this->userWithRole('student');
        $teacher = $this->userWithRole('teacher');

        $this->artisan('users:require-password-change', ['--role' => 'teacher'])
            ->assertExitCode(0);

        $this->assertFalse((bool) $student->refresh()->must_change_password);
        $this->assertTrue((bool) $teacher->refresh()->must_change_password);
    }

    public function test_flagged_user_must_change_the_password_before_data_access(): void
    {
        $student = $this->userWithRole('student');
        $student->forceFill(['must_change_password' => true])->save();

        $this->postJson('/api/v1/auth/login', [
            'iin' => $student->iin,
            'password' => 'password',
        ])
            ->assertStatus(403)
            ->assertJsonPath('code', 'password_change_required');

        $this->postJson('/api/v1/auth/password', [
            'current_password' => 'password',
            'password' => 'Fresh-Practice-2026',
            'password_confirmation' => 'Fresh-Practice-2026',
        ])
            ->assertOk();

        $this->assertFalse((bool) $student->refresh()->must_change_password);
    }

    public function test_profile_update_is_blocked_before_the_password_change(): void
    {
        $student = $this->userWithRole('student', ['email' => 'old@example.com']);
        $student->forceFill(['must_change_password' => true])->save();

        $this->actingAs($student)
            ->patchJson('/api/v1/auth/me', ['email' => 'new@example.com'])
            ->assertStatus(403)
            ->assertJsonPath('code', 'password_change_required');

        $this->assertSame('old@example.com', $student->refresh()->email);
    }
}
