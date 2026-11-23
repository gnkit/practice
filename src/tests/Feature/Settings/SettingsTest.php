<?php

declare(strict_types=1);

namespace Tests\Feature\Settings;

use App\Models\Faculty;
use App\Models\User;
use App\Models\UserInvitation;
use App\Support\Settings\Settings;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(SettingsSeeder::class);
    }

    public function test_admin_reads_grouped_settings(): void
    {
        $response = $this->actingAs($this->userWithRole('admin'))
            ->getJson('/api/v1/settings')
            ->assertOk();

        $groups = $response->json('data');
        $keys = array_column($groups, 'key');

        $this->assertContains('auth', $keys);
        $this->assertContains('ui', $keys);

        $flat = collect($groups)->flatMap(fn (array $group) => $group['settings'])->keyBy('key');
        $this->assertSame(10, $flat['auth.password_min_length']['value']);
    }

    public function test_students_cannot_read_settings(): void
    {
        $this->actingAs($this->userWithRole('student'))
            ->getJson('/api/v1/settings')
            ->assertForbidden();
    }

    public function test_umo_cannot_read_or_write_settings(): void
    {
        $umo = $this->userWithRole('umo');

        $this->actingAs($umo)->getJson('/api/v1/settings')->assertForbidden();
        $this->actingAs($umo)
            ->putJson('/api/v1/settings', ['settings' => ['ui.per_page' => 30]])
            ->assertForbidden();
    }

    public function test_admin_updates_settings(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->putJson('/api/v1/settings', [
                'settings' => [
                    'ui.per_page' => 30,
                    'auth.password_min_length' => 12,
                ],
            ])
            ->assertOk();

        $this->assertSame(30, Settings::int('ui.per_page'));
        $this->assertSame(12, Settings::int('auth.password_min_length'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'settings.updated']);
    }

    public function test_invalid_value_is_rejected(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->putJson('/api/v1/settings', [
                'settings' => ['auth.password_min_length' => 2],
            ])
            ->assertStatus(422);

        $this->assertSame(10, Settings::int('auth.password_min_length'));
    }

    public function test_min_password_length_setting_is_enforced(): void
    {
        Settings::set('auth.password_min_length', 12);

        $user = $this->userWithRole('student');
        $user->forceFill(['password' => bcrypt('current-pass')])->save();

        $this->actingAs($user)
            ->postJson('/api/v1/auth/password', [
                'current_password' => 'current-pass',
                'password' => 'ten-chars1',
                'password_confirmation' => 'ten-chars1',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('password');
    }

    public function test_weak_password_check_can_be_disabled(): void
    {
        Settings::set('auth.weak_password_check', false);

        $user = $this->userWithRole('student');
        $user->forceFill(['password' => bcrypt('current-pass')])->save();

        $this->actingAs($user)
            ->postJson('/api/v1/auth/password', [
                'current_password' => 'current-pass',
                'password' => 'qwerty1234',
                'password_confirmation' => 'qwerty1234',
            ])
            ->assertOk();
    }

    public function test_activation_code_ttl_setting_is_used(): void
    {
        Settings::set('auth.activation_code_ttl_days', 3);

        $user = User::factory()->pending()->create();
        $user->assignRole('student');

        $this->actingAs($this->userWithRole('admin'))
            ->postJson("/api/v1/users/{$user->id}/invitations")
            ->assertCreated();

        $invitation = UserInvitation::query()->where('user_id', $user->id)->firstOrFail();

        $this->assertTrue($invitation->expires_at->between(
            now()->addDays(3)->subMinute(),
            now()->addDays(3)->addMinute(),
        ));
    }

    public function test_per_page_setting_is_the_default(): void
    {
        Settings::set('ui.per_page', 5);
        Faculty::factory()->count(8)->create();

        $this->actingAs($this->userWithRole('admin'))
            ->getJson('/api/v1/faculties')
            ->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('meta.per_page', 5);
    }

    public function test_reseeding_does_not_overwrite_changed_values(): void
    {
        Settings::set('ui.per_page', 42);

        $this->seed(SettingsSeeder::class);

        $this->assertSame(42, Settings::int('ui.per_page'));
    }

    public function test_unknown_keys_are_ignored(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->putJson('/api/v1/settings', [
                'settings' => [
                    'ui.per_page' => 25,
                    'hacker.backdoor' => 'yes',
                ],
            ])
            ->assertOk();

        $this->assertDatabaseMissing('settings', ['key' => 'hacker.backdoor']);
    }
}
