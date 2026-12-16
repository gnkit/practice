<?php

declare(strict_types=1);

namespace Tests\Feature\Audit;

use App\Models\AuditLog;
use App\Models\Institution;
use App\Models\User;
use App\Models\UserInvitation;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class AtomicAuditTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    private function failAuditOn(string $action): void
    {
        AuditLog::creating(function (AuditLog $log) use ($action): void {
            if ($log->action === $action) {
                throw new \RuntimeException('audit failure');
            }
        });
    }

    /**
     * @param  callable(): mixed  $callback
     */
    private function expectAuditFailure(callable $callback): void
    {
        $this->withoutExceptionHandling();

        try {
            $callback();
            $this->fail('Expected the audit write to fail.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('audit failure', $exception->getMessage());
        }
    }

    public function test_institution_create_rolls_back_when_audit_fails(): void
    {
        $admin = $this->userWithRole('admin');
        $this->failAuditOn('institution.created');

        $this->expectAuditFailure(function () use ($admin): void {
            $this->actingAs($admin)
                ->postJson('/api/v1/institutions', ['name' => 'ТОО Откат'])
                ->assertCreated();
        });

        $this->assertDatabaseMissing('institutions', ['name' => 'ТОО Откат']);
    }

    public function test_institution_update_rolls_back_when_audit_fails(): void
    {
        $admin = $this->userWithRole('admin');
        $institution = Institution::factory()->create(['name' => 'Старое имя']);
        $this->failAuditOn('institution.updated');

        $this->expectAuditFailure(function () use ($admin, $institution): void {
            $this->actingAs($admin)
                ->patchJson("/api/v1/institutions/{$institution->id}", ['name' => 'Новое имя'])
                ->assertOk();
        });

        $this->assertSame('Старое имя', $institution->fresh()->name);
    }

    public function test_invitation_revoke_rolls_back_when_audit_fails(): void
    {
        $admin = $this->userWithRole('admin');
        $student = User::factory()->pending()->create();
        $student->assignRole('student');
        $invitation = UserInvitation::query()->create([
            'user_id' => $student->id,
            'purpose' => UserInvitation::PURPOSE_ACTIVATION,
            'token_hash' => hash('sha256', str_repeat('r', 64)),
            'expires_at' => now()->addDays(14),
        ]);
        $this->failAuditOn('invitation.revoked');

        $this->expectAuditFailure(function () use ($admin, $invitation): void {
            $this->actingAs($admin)
                ->deleteJson("/api/v1/invitations/{$invitation->id}")
                ->assertNoContent();
        });

        $this->assertDatabaseHas('user_invitations', ['id' => $invitation->id]);
    }

    public function test_activation_rolls_back_when_audit_fails(): void
    {
        $token = str_repeat('a', 64);
        $user = User::factory()->pending()->create();
        $user->assignRole('student');
        $invitation = UserInvitation::query()->create([
            'user_id' => $user->id,
            'purpose' => UserInvitation::PURPOSE_ACTIVATION,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDays(14),
        ]);
        $this->failAuditOn('auth.activated');

        $this->expectAuditFailure(function () use ($token): void {
            $this->postJson('/api/v1/auth/set-password', [
                'token' => $token,
                'password' => 'Sunrise-2026-Practice',
                'password_confirmation' => 'Sunrise-2026-Practice',
            ])->assertOk();
        });

        $this->assertSame('pending', $user->fresh()->status->value);
        $this->assertNull($invitation->fresh()->used_at);
    }

    public function test_password_reset_rolls_back_when_audit_fails(): void
    {
        $token = str_repeat('p', 64);
        $user = User::factory()->create([
            'password' => bcrypt('Old-Practice-2026'),
        ]);
        $user->assignRole('student');
        $invitation = UserInvitation::query()->create([
            'user_id' => $user->id,
            'purpose' => UserInvitation::PURPOSE_PASSWORD_RESET,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDays(14),
        ]);
        $this->failAuditOn('auth.password_reset');

        $this->expectAuditFailure(function () use ($token): void {
            $this->postJson('/api/v1/auth/set-password', [
                'token' => $token,
                'password' => 'Sunrise-2026-Practice',
                'password_confirmation' => 'Sunrise-2026-Practice',
            ])->assertOk();
        });

        $this->assertTrue(Hash::check('Old-Practice-2026', (string) $user->fresh()->password));
        $this->assertNull($invitation->fresh()->used_at);
    }

    public function test_password_change_rolls_back_when_audit_fails(): void
    {
        $user = User::factory()->create([
            'password' => bcrypt('Old-Practice-2026'),
            'must_change_password' => false,
        ]);
        $user->assignRole('student');
        $this->failAuditOn('auth.password_changed');

        $this->expectAuditFailure(function () use ($user): void {
            $this->actingAs($user)
                ->postJson('/api/v1/auth/password', [
                    'current_password' => 'Old-Practice-2026',
                    'password' => 'Sunrise-2026-Practice',
                    'password_confirmation' => 'Sunrise-2026-Practice',
                ])->assertOk();
        });

        $this->assertTrue(Hash::check('Old-Practice-2026', (string) $user->fresh()->password));
    }
}
