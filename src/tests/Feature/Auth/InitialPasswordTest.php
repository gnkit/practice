<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\AuditLog;
use App\Models\User;
use App\Models\UserInvitation;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class InitialPasswordTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_staff_created_user_logs_in_with_the_initial_password_and_must_change_it(): void
    {
        $admin = $this->userWithRole('admin');
        $initial = (string) config('auth.initial_password');

        $this->actingAs($admin)
            ->postJson('/api/v1/users', [
                'iin' => '990101300123',
                'last_name' => 'Иванов',
                'first_name' => 'Иван',
                'roles' => ['student'],
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.must_change_password', true)
            ->assertJsonPath('data.password_changed_at', null);

        /** @var User $user */
        $user = User::query()->where('iin', '990101300123')->firstOrFail();

        $this->assertTrue(Hash::check($initial, (string) $user->password));

        // The admin request above used actingAs(); drop that guard state so the
        // next request authenticates the new user through the login endpoint.
        $this->app['auth']->forgetGuards();
        $this->flushSession();

        $this->postJson('/api/v1/auth/login', [
            'iin' => '990101300123',
            'password' => $initial,
        ])
            ->assertStatus(403)
            ->assertJsonPath('code', 'password_change_required')
            ->assertJsonPath('user.must_change_password', true);

        $this->assertNotNull($user->refresh()->last_login_at);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'auth.first_login_initial_password',
            'entity_id' => $user->id,
        ]);

        $this->getJson('/api/v1/dashboard')
            ->assertForbidden()
            ->assertJsonPath('code', 'password_change_required');

        $this->postJson('/api/v1/auth/password', [
            'current_password' => $initial,
            'password' => 'Autumn-Practice-2026',
            'password_confirmation' => 'Autumn-Practice-2026',
        ])->assertOk();

        $user->refresh();

        $this->assertFalse((bool) $user->must_change_password);
        $this->assertNotNull($user->password_changed_at);
        $this->assertTrue(Hash::check('Autumn-Practice-2026', (string) $user->password));

        /** @var AuditLog $changed */
        $changed = AuditLog::query()
            ->where('action', 'auth.password_changed')
            ->where('entity_id', $user->id)
            ->firstOrFail();

        $this->assertSame('first_login', $changed->after['source'] ?? null);

        $this->getJson('/api/v1/dashboard')->assertOk();
    }

    public function test_staff_reset_returns_the_account_to_the_initial_password(): void
    {
        $admin = $this->userWithRole('admin');
        $target = User::factory()->create([
            'password' => bcrypt('OldStrongPass123'),
        ]);
        $target->assignRole('student');

        $target->forceFill([
            'must_change_password' => false,
            'password_changed_at' => now(),
            'last_login_at' => now(),
        ])->save();

        DB::table('sessions')->insert([
            'id' => 'session-old-1',
            'user_id' => $target->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'phpunit',
            'payload' => '',
            'last_activity' => now()->getTimestamp(),
        ]);

        UserInvitation::query()->create([
            'user_id' => $target->id,
            'purpose' => UserInvitation::PURPOSE_PASSWORD_RESET,
            'token_hash' => hash('sha256', str_repeat('b', 64)),
            'expires_at' => now()->addDay(),
        ]);

        $this->actingAs($admin)
            ->postJson("/api/v1/users/{$target->id}/password-reset")
            ->assertOk();

        $target->refresh();

        $this->assertTrue(Hash::check((string) config('auth.initial_password'), (string) $target->password));
        $this->assertTrue((bool) $target->must_change_password);
        $this->assertNull($target->password_changed_at);
        $this->assertDatabaseMissing('sessions', ['id' => 'session-old-1']);
        $this->assertDatabaseMissing('user_invitations', ['user_id' => $target->id]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'auth.password_reset_by_staff',
            'user_id' => $admin->id,
            'entity_id' => $target->id,
        ]);
    }

    public function test_staff_cannot_reset_own_password_and_non_staff_cannot_reset(): void
    {
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->postJson("/api/v1/users/{$admin->id}/password-reset")
            ->assertForbidden();

        $target = $this->userWithRole('student');
        $dean = $this->userWithRole('dean');

        $this->actingAs($dean)
            ->postJson("/api/v1/users/{$target->id}/password-reset")
            ->assertForbidden();
    }

    public function test_activation_report_lists_accounts_that_never_changed_the_password(): void
    {
        $admin = $this->userWithRole('admin');

        $pending = User::factory()->mustChangePassword()->create([
            'iin' => '990101300124',
            'last_login_at' => now()->subDay(),
        ]);
        $pending->assignRole('student');

        $changed = User::factory()->create(['iin' => '990101300125']);
        $changed->forceFill([
            'must_change_password' => false,
            'password_changed_at' => now(),
        ])->save();
        $changed->assignRole('student');

        $response = $this->actingAs($admin)
            ->getJson('/api/v1/users?filter[activation]=pending')
            ->assertOk();

        $ids = collect($response->json('data'))->pluck('id')->all();

        $this->assertContains($pending->id, $ids);
        $this->assertNotContains($changed->id, $ids);

        $row = collect($response->json('data'))->firstWhere('id', $pending->id);
        $this->assertNotNull($row['last_login_at'] ?? null);

        $csv = $this->actingAs($admin)
            ->get('/api/v1/users/export?filter[activation]=pending')
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $this->assertStringContainsString('990101300124', (string) $csv->streamedContent());
        $this->assertDatabaseHas('audit_logs', ['action' => 'users.activation_report_exported']);
    }
}
