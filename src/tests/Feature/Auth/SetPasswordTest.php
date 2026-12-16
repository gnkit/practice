<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Mail\SetPasswordMail;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\UserInvitation;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class SetPasswordTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        Mail::fake();
    }

    public function test_password_email_keeps_the_token_in_the_fragment(): void
    {
        $student = User::factory()->pending()->create(['email' => 'student@example.com']);
        $student->assignRole('student');

        $this->actingAs($this->userWithRole('admin'))
            ->postJson("/api/v1/users/{$student->id}/invitations")
            ->assertCreated()
            ->assertJsonPath('data.delivery', 'email');

        $url = '';

        Mail::assertSent(SetPasswordMail::class, function (SetPasswordMail $mail) use (&$url): bool {
            $url = $mail->url;

            return true;
        });

        $parts = parse_url($url);

        $this->assertSame('/set-password', $parts['path'] ?? null);
        $this->assertArrayNotHasKey('query', $parts);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{64}$/', (string) ($parts['fragment'] ?? ''));
    }

    public function test_rejected_links_keep_the_real_reason_in_the_audit_log(): void
    {
        $password = 'Autumn-Practice-2026';

        $blocked = User::factory()->blocked()->create(['email' => 'blocked@example.com']);
        $blocked->assignRole('student');
        $this->invitation($blocked, UserInvitation::PURPOSE_ACTIVATION, 'a');

        $this->postJson('/api/v1/auth/set-password', [
            'token' => str_repeat('a', 64),
            'password' => $password,
            'password_confirmation' => $password,
        ])->assertStatus(422)->assertJsonPath('code', 'invalid_invitation');

        $this->assertFailureAudit($blocked->id, 'account_blocked');

        $active = User::factory()->create(['email' => 'active@example.com']);
        $active->assignRole('student');
        $this->invitation($active, UserInvitation::PURPOSE_ACTIVATION, 'b');

        $this->postJson('/api/v1/auth/set-password', [
            'token' => str_repeat('b', 64),
            'password' => $password,
            'password_confirmation' => $password,
        ])->assertStatus(422)->assertJsonPath('code', 'invalid_invitation');

        $this->assertFailureAudit($active->id, 'already_activated');

        $pending = User::factory()->pending()->create(['email' => 'pending@example.com']);
        $pending->assignRole('student');
        $this->invitation($pending, UserInvitation::PURPOSE_PASSWORD_RESET, 'c');

        $this->postJson('/api/v1/auth/set-password', [
            'token' => str_repeat('c', 64),
            'password' => $password,
            'password_confirmation' => $password,
        ])->assertStatus(422)->assertJsonPath('code', 'invalid_invitation');

        $this->assertFailureAudit($pending->id, 'not_active');
    }

    public function test_unknown_link_stays_an_anonymous_invalid_invitation_audit(): void
    {
        $password = 'Autumn-Practice-2026';

        $this->postJson('/api/v1/auth/set-password', [
            'token' => str_repeat('z', 64),
            'password' => $password,
            'password_confirmation' => $password,
        ])->assertStatus(422)->assertJsonPath('code', 'invalid_invitation');

        /** @var AuditLog $audit */
        $audit = AuditLog::query()
            ->where('action', 'auth.password_link_failed')
            ->latest('id')
            ->firstOrFail();

        $this->assertNull($audit->user_id);
        $this->assertSame('invalid_invitation', $audit->after['reason'] ?? null);
    }

    private function invitation(User $user, string $purpose, string $seed): void
    {
        UserInvitation::query()->create([
            'user_id' => $user->id,
            'purpose' => $purpose,
            'token_hash' => hash('sha256', str_repeat($seed, 64)),
            'expires_at' => now()->addDay(),
        ]);
    }

    private function assertFailureAudit(int $userId, string $reason): void
    {
        /** @var AuditLog $audit */
        $audit = AuditLog::query()
            ->where('action', 'auth.password_link_failed')
            ->where('user_id', $userId)
            ->latest('id')
            ->firstOrFail();

        $this->assertSame($reason, $audit->after['reason'] ?? null);
        $this->assertSame($userId, $audit->entity_id);
    }
}
