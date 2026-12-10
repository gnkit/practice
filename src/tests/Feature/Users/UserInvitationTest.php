<?php

declare(strict_types=1);

namespace Tests\Feature\Users;

use App\Mail\SetPasswordMail;
use App\Models\User;
use App\Models\UserInvitation;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class UserInvitationTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        Mail::fake();
    }

    public function test_admin_sends_a_password_link_for_a_pending_user(): void
    {
        $student = User::factory()->pending()->create(['email' => 'student@example.com']);
        $student->assignRole('student');

        $response = $this->actingAs($this->userWithRole('admin'))
            ->postJson("/api/v1/users/{$student->id}/invitations")
            ->assertCreated()
            ->assertJsonPath('data.delivery', 'email')
            ->assertJsonMissingPath('data.code');

        $this->assertNull($response->json('data.code'));

        /** @var UserInvitation $invitation */
        $invitation = UserInvitation::query()->where('user_id', $student->id)->firstOrFail();

        $this->assertSame(UserInvitation::PURPOSE_ACTIVATION, $invitation->purpose);
        $this->assertSame(64, mb_strlen($invitation->token_hash));
        $this->assertNull($invitation->used_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'invitation.issued']);

        Mail::assertSent(SetPasswordMail::class, static fn (SetPasswordMail $mail): bool => $mail->hasTo('student@example.com'));
    }

    public function test_a_new_link_revokes_the_previous_one(): void
    {
        $student = User::factory()->pending()->create(['email' => 'student@example.com']);
        $student->assignRole('student');
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)->postJson("/api/v1/users/{$student->id}/invitations")->assertCreated();

        $first = UserInvitation::query()->where('user_id', $student->id)->firstOrFail();

        $this->actingAs($admin)
            ->postJson("/api/v1/users/{$student->id}/invitations/resend")
            ->assertCreated();

        $this->assertDatabaseMissing('user_invitations', ['id' => $first->id]);
        $this->assertSame(1, UserInvitation::query()->where('user_id', $student->id)->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'invitation.revoked']);
    }

    public function test_mail_flag_off_returns_mail_unavailable(): void
    {
        config(['auth.mail_invites_enabled' => false]);

        $student = User::factory()->pending()->create(['email' => 'student@example.com']);
        $student->assignRole('student');

        $this->actingAs($this->userWithRole('admin'))
            ->postJson("/api/v1/users/{$student->id}/invitations")
            ->assertStatus(422)
            ->assertJsonPath('code', 'mail_unavailable');

        $this->assertSame(0, UserInvitation::query()->where('user_id', $student->id)->count());
        Mail::assertNothingSent();
    }

    public function test_user_without_email_returns_mail_unavailable(): void
    {
        $student = User::factory()->pending()->create(['email' => null]);
        $student->assignRole('student');

        $this->actingAs($this->userWithRole('admin'))
            ->postJson("/api/v1/users/{$student->id}/invitations")
            ->assertStatus(422)
            ->assertJsonPath('code', 'mail_unavailable');
    }

    public function test_activation_link_activates_and_logs_in(): void
    {
        $student = User::factory()->pending()->create(['email' => 'student@example.com']);
        $student->assignRole('student');

        $this->actingAs($this->userWithRole('admin'))
            ->postJson("/api/v1/users/{$student->id}/invitations")
            ->assertCreated();

        $token = $this->sentToken();

        $this->postJson('/api/v1/auth/set-password', [
            'token' => $token,
            'password' => 'Autumn-Practice-2026',
            'password_confirmation' => 'Autumn-Practice-2026',
        ])
            ->assertOk()
            ->assertJsonPath('data.user.status', 'active')
            ->assertJsonPath('data.user.must_change_password', false);

        $this->assertNotNull(
            UserInvitation::query()->where('user_id', $student->id)->firstOrFail()->used_at,
        );
        $this->assertNotNull($student->refresh()->password_changed_at);
    }

    public function test_password_reset_link_sets_the_password_without_logging_in(): void
    {
        $active = User::factory()->create([
            'iin' => '990101300123',
            'email' => 'active@example.com',
            'password' => bcrypt('OldStrongPass123'),
        ]);
        $active->assignRole('student');
        $active->forceFill(['must_change_password' => false, 'password_changed_at' => now()])->save();

        DB::table('sessions')->insert([
            'id' => 'session-old-1',
            'user_id' => $active->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'phpunit',
            'payload' => '',
            'last_activity' => now()->getTimestamp(),
        ]);

        $this->actingAs($this->userWithRole('admin'))
            ->postJson("/api/v1/users/{$active->id}/invitations")
            ->assertCreated()
            ->assertJsonPath('data.delivery', 'email');

        $invitation = UserInvitation::query()->where('user_id', $active->id)->firstOrFail();
        $this->assertSame(UserInvitation::PURPOSE_PASSWORD_RESET, $invitation->purpose);

        $this->postJson('/api/v1/auth/set-password', [
            'token' => $this->sentToken(),
            'password' => 'NewStrongPass123',
            'password_confirmation' => 'NewStrongPass123',
        ])
            ->assertOk()
            ->assertJsonPath('message', __('messages.auth.password_changed'))
            ->assertJsonMissingPath('data');

        $this->assertTrue(Hash::check('NewStrongPass123', (string) $active->refresh()->password));
        $this->assertDatabaseMissing('sessions', ['id' => 'session-old-1']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.password_reset']);
    }

    public function test_invalid_and_expired_links_are_indistinguishable(): void
    {
        $user = User::factory()->pending()->create(['email' => 'student@example.com']);
        $user->assignRole('student');

        $this->postJson('/api/v1/auth/set-password', [
            'token' => str_repeat('z', 64),
            'password' => 'Autumn-Practice-2026',
            'password_confirmation' => 'Autumn-Practice-2026',
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'invalid_invitation');

        UserInvitation::query()->create([
            'user_id' => $user->id,
            'purpose' => UserInvitation::PURPOSE_ACTIVATION,
            'token_hash' => hash('sha256', str_repeat('y', 64)),
            'expires_at' => now()->subMinute(),
        ]);

        $this->postJson('/api/v1/auth/set-password', [
            'token' => str_repeat('y', 64),
            'password' => 'Autumn-Practice-2026',
            'password_confirmation' => 'Autumn-Practice-2026',
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'invalid_invitation');
    }

    public function test_external_only_invitation_expires_in_72_hours(): void
    {
        $external = User::factory()->pending()->create(['email' => 'external@example.com']);
        $external->assignRole('external_reviewer');

        $now = now()->startOfSecond();
        $this->travelTo($now);

        $this->actingAs($this->userWithRole('admin'))
            ->postJson("/api/v1/users/{$external->id}/invitations")
            ->assertCreated();

        $invitation = UserInvitation::query()->where('user_id', $external->id)->firstOrFail();

        $this->assertTrue($invitation->expires_at?->equalTo($now->copy()->addHours(72)) ?? false);
    }

    public function test_staff_with_external_role_keeps_the_14_day_invitation(): void
    {
        $staff = User::factory()->pending()->create(['email' => 'staff@example.com']);
        $staff->assignRole('department_staff');
        $staff->assignRole('external_reviewer');

        $now = now()->startOfSecond();
        $this->travelTo($now);

        $this->actingAs($this->userWithRole('admin'))
            ->postJson("/api/v1/users/{$staff->id}/invitations")
            ->assertCreated();

        $invitation = UserInvitation::query()->where('user_id', $staff->id)->firstOrFail();

        $this->assertTrue($invitation->expires_at?->equalTo($now->copy()->addDays(14)) ?? false);
    }

    public function test_admin_revokes_an_invitation(): void
    {
        $student = User::factory()->pending()->create(['email' => 'student@example.com']);
        $student->assignRole('student');
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)->postJson("/api/v1/users/{$student->id}/invitations")->assertCreated();

        $invitation = UserInvitation::query()->where('user_id', $student->id)->firstOrFail();

        $this->actingAs($admin)
            ->deleteJson("/api/v1/invitations/{$invitation->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('user_invitations', ['id' => $invitation->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'invitation.revoked']);
    }

    public function test_non_admin_cannot_issue_invitations(): void
    {
        $student = User::factory()->pending()->create(['email' => 'student@example.com']);
        $student->assignRole('student');

        $this->actingAs($this->userWithRole('dean'))
            ->postJson("/api/v1/users/{$student->id}/invitations")
            ->assertForbidden();
    }

    private function sentToken(): string
    {
        $url = '';

        Mail::assertSent(SetPasswordMail::class, static function (SetPasswordMail $mail) use (&$url): bool {
            $url = $mail->url;

            return true;
        });

        return (string) parse_url($url, PHP_URL_FRAGMENT);
    }
}
