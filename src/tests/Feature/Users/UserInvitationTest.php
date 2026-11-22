<?php

declare(strict_types=1);

namespace Tests\Feature\Users;

use App\Models\User;
use App\Models\UserInvitation;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
    }

    public function test_admin_issues_a_code_once(): void
    {
        $student = User::factory()->pending()->create();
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
        $student = User::factory()->pending()->create();
        $student->assignRole('student');
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)->postJson("/api/v1/users/{$student->id}/invitations")->assertCreated();

        $first = UserInvitation::query()->where('user_id', $student->id)->firstOrFail();

        $this->actingAs($admin)
            ->postJson("/api/v1/users/{$student->id}/invitations/resend")
            ->assertCreated();

        $this->assertNotNull($first->fresh()->revoked_at);
        $this->assertSame(2, UserInvitation::query()->where('user_id', $student->id)->count());
    }

    public function test_issued_code_activates_the_account(): void
    {
        $student = User::factory()->pending()->create();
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

    public function test_admin_revokes_an_invitation(): void
    {
        $student = User::factory()->pending()->create();
        $student->assignRole('student');
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)->postJson("/api/v1/users/{$student->id}/invitations")->assertCreated();

        $invitation = UserInvitation::query()->where('user_id', $student->id)->firstOrFail();

        $this->actingAs($admin)
            ->deleteJson("/api/v1/invitations/{$invitation->id}")
            ->assertNoContent();

        $this->assertNotNull($invitation->fresh()->revoked_at);
    }

    public function test_umo_cannot_issue_codes(): void
    {
        $student = User::factory()->pending()->create();
        $student->assignRole('student');

        $this->actingAs($this->userWithRole('umo'))
            ->postJson("/api/v1/users/{$student->id}/invitations")
            ->assertForbidden();
    }

    public function test_invitation_issue_is_audited(): void
    {
        $student = User::factory()->pending()->create();
        $student->assignRole('student');

        $this->actingAs($this->userWithRole('admin'))
            ->postJson("/api/v1/users/{$student->id}/invitations")
            ->assertCreated();

        $this->assertDatabaseHas('audit_logs', ['action' => 'invitation.issued']);
    }
}
