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

    public function test_admin_issues_a_code_once(): void
    {
        $student = User::factory()->pending()->create(['email' => null]);
        $student->assignRole('student');

        $response = $this->actingAs($this->userWithRole('admin'))
            ->postJson("/api/v1/users/{$student->id}/invitations")
            ->assertCreated();

        $code = $response->json('data.code');

        $this->assertIsString($code);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);

        $invitation = UserInvitation::query()->where('user_id', $student->id)->firstOrFail();

        $this->assertSame(hash('sha256', $code), $invitation->token_hash);
        $this->assertNotSame($code, $invitation->token_hash);
        $this->assertNull($invitation->used_at);
    }

    public function test_new_code_revokes_the_previous_one(): void
    {
        $student = User::factory()->pending()->create(['email' => null]);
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

    public function test_issued_code_activates_the_account(): void
    {
        $student = User::factory()->pending()->create(['email' => null]);
        $student->assignRole('student');

        $code = $this->actingAs($this->userWithRole('admin'))
            ->postJson("/api/v1/users/{$student->id}/invitations")
            ->assertCreated()
            ->json('data.code');

        $this->postJson('/api/v1/auth/activate', [
            'iin' => $student->iin,
            'code' => $code,
            'password' => 'brand-new-password',
            'password_confirmation' => 'brand-new-password',
        ])
            ->assertOk()
            ->assertJsonPath('data.user.status', 'active');

        $this->assertNotNull(
            UserInvitation::query()->where('user_id', $student->id)->firstOrFail()->used_at,
        );
    }

    public function test_active_user_can_reset_with_a_staff_code(): void
    {
        $active = User::factory()->create([
            'iin' => '990101300123',
            'email' => 'active@example.com',
            'password' => Hash::make('OldStrongPass123'),
        ]);
        $active->assignRole('student');

        $code = $this->actingAs($this->userWithRole('admin'))
            ->postJson("/api/v1/users/{$active->id}/invitations")
            ->assertCreated()
            ->assertJsonPath('data.delivery', 'staff_code')
            ->json('data.code');

        $this->postJson('/api/v1/auth/password/reset', [
            'iin' => $active->iin,
            'code' => $code,
            'password' => 'NewStrongPass123',
            'password_confirmation' => 'NewStrongPass123',
        ])->assertOk();

        $this->assertTrue(Hash::check('NewStrongPass123', (string) $active->refresh()->password));
    }

    public function test_admin_revokes_an_invitation(): void
    {
        $student = User::factory()->pending()->create(['email' => null]);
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

    public function test_non_admin_cannot_issue_codes(): void
    {
        $student = User::factory()->pending()->create(['email' => null]);
        $student->assignRole('student');

        $this->actingAs($this->userWithRole('dean'))
            ->postJson("/api/v1/users/{$student->id}/invitations")
            ->assertForbidden();
    }

    public function test_email_user_gets_a_password_link_instead_of_a_code(): void
    {
        $student = User::factory()->pending()->create(['email' => 'teacher@example.com']);
        $student->assignRole('student');

        $response = $this->actingAs($this->userWithRole('admin'))
            ->postJson("/api/v1/users/{$student->id}/invitations")
            ->assertCreated()
            ->assertJsonPath('data.delivery', 'email')
            ->assertJsonPath('data.code', null);

        $url = '';

        Mail::assertSent(SetPasswordMail::class, function (SetPasswordMail $mail) use ($student, &$url): bool {
            $url = $mail->url;

            return $mail->hasTo((string) $student->email);
        });

        $token = basename((string) parse_url($url, PHP_URL_PATH));

        $this->postJson('/api/v1/auth/set-password', [
            'token' => $token,
            'password' => 'Autumn-Practice-2026',
            'password_confirmation' => 'Autumn-Practice-2026',
        ])
            ->assertOk()
            ->assertJsonPath('data.user.status', 'active');

        $this->assertNotNull(
            UserInvitation::query()->where('user_id', $student->id)->firstOrFail()->used_at,
        );
    }

    public function test_staff_can_force_a_code_even_when_email_exists(): void
    {
        $student = User::factory()->pending()->create(['email' => 'teacher@example.com']);
        $student->assignRole('student');

        $response = $this->actingAs($this->userWithRole('admin'))
            ->postJson("/api/v1/users/{$student->id}/invitations", ['delivery' => 'code'])
            ->assertCreated()
            ->assertJsonPath('data.delivery', 'staff_code');

        $this->assertMatchesRegularExpression('/^\d{6}$/', (string) $response->json('data.code'));
        Mail::assertNothingSent();
    }

    public function test_active_user_gets_a_code_instead_of_an_email_link(): void
    {
        $active = User::factory()->create(['email' => 'active@example.com']);
        $active->assignRole('student');

        $response = $this->actingAs($this->userWithRole('admin'))
            ->postJson("/api/v1/users/{$active->id}/invitations")
            ->assertCreated()
            ->assertJsonPath('data.delivery', 'staff_code');

        $this->assertMatchesRegularExpression('/^\d{6}$/', (string) $response->json('data.code'));
        Mail::assertNothingSent();
    }

    public function test_invitation_issue_is_audited(): void
    {
        $student = User::factory()->pending()->create(['email' => null]);
        $student->assignRole('student');

        $this->actingAs($this->userWithRole('admin'))
            ->postJson("/api/v1/users/{$student->id}/invitations")
            ->assertCreated();

        $this->assertDatabaseHas('audit_logs', ['action' => 'invitation.issued']);
    }

    public function test_external_only_invitation_expires_in_72_hours(): void
    {
        $external = User::factory()->pending()->create(['email' => 'external@example.com']);
        $external->assignRole('external_reviewer');

        $now = now()->startOfSecond();
        $this->travelTo($now);

        $this->actingAs($this->userWithRole('admin'))
            ->postJson("/api/v1/users/{$external->id}/invitations")
            ->assertCreated()
            ->assertJsonPath('data.delivery', 'email');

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

    public function test_student_invitation_keeps_the_14_day_lifetime(): void
    {
        $student = User::factory()->pending()->create(['email' => 'student@example.com']);
        $student->assignRole('student');

        $now = now()->startOfSecond();
        $this->travelTo($now);

        $this->actingAs($this->userWithRole('admin'))
            ->postJson("/api/v1/users/{$student->id}/invitations")
            ->assertCreated();

        $invitation = UserInvitation::query()->where('user_id', $student->id)->firstOrFail();

        $this->assertTrue($invitation->expires_at?->equalTo($now->copy()->addDays(14)) ?? false);
    }

    public function test_active_external_only_user_gets_a_72_hour_code_and_ignores_days(): void
    {
        $external = User::factory()->create(['email' => 'active-external@example.com']);
        $external->assignRole('external_reviewer');

        $now = now()->startOfSecond();
        $this->travelTo($now);

        $this->actingAs($this->userWithRole('admin'))
            ->postJson("/api/v1/users/{$external->id}/invitations", ['days' => 30])
            ->assertCreated()
            ->assertJsonPath('data.delivery', 'staff_code');

        $invitation = UserInvitation::query()->where('user_id', $external->id)->firstOrFail();

        $this->assertTrue($invitation->expires_at?->equalTo($now->copy()->addHours(72)) ?? false);
        Mail::assertNothingSent();
    }

    public function test_activation_code_cannot_reset_an_active_password(): void
    {
        $active = User::factory()->create([
            'iin' => '990101300124',
            'email' => 'active-reset@example.com',
            'password' => Hash::make('OldStrongPass123'),
        ]);
        $active->assignRole('student');

        UserInvitation::query()->create([
            'user_id' => $active->id,
            'purpose' => UserInvitation::PURPOSE_ACTIVATION,
            'token_hash' => hash('sha256', '123456'),
            'expires_at' => now()->addDay(),
        ]);

        $this->postJson('/api/v1/auth/password/reset', [
            'iin' => $active->iin,
            'code' => '123456',
            'password' => 'NewStrongPass123',
            'password_confirmation' => 'NewStrongPass123',
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'invalid_reset_code');

        $this->assertTrue(Hash::check('OldStrongPass123', (string) $active->fresh()->password));
    }

    public function test_password_reset_revokes_other_sessions(): void
    {
        $active = User::factory()->create([
            'iin' => '990101300125',
            'email' => 'active-sessions@example.com',
            'password' => Hash::make('OldStrongPass123'),
        ]);
        $active->assignRole('student');

        DB::table('sessions')->insert([
            'id' => 'session-old-1',
            'user_id' => $active->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'phpunit',
            'payload' => '',
            'last_activity' => now()->getTimestamp(),
        ]);

        $code = $this->actingAs($this->userWithRole('admin'))
            ->postJson("/api/v1/users/{$active->id}/invitations")
            ->assertCreated()
            ->json('data.code');

        $this->postJson('/api/v1/auth/password/reset', [
            'iin' => $active->iin,
            'code' => $code,
            'password' => 'NewStrongPass123',
            'password_confirmation' => 'NewStrongPass123',
        ])->assertOk();

        $this->assertDatabaseMissing('sessions', ['id' => 'session-old-1']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.password_reset']);
    }
}
