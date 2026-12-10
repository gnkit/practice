<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Models\UserInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class InvitationPruneCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_old_used_invitations_are_deleted(): void
    {
        $user = User::factory()->create();

        $oldUsed = $this->invitation($user, 'old-used', now()->subDays(40));
        $freshUsed = $this->invitation($user, 'fresh-used', now()->subDays(5));
        $unused = $this->invitation($user, 'unused', null);

        $this->assertSame(0, Artisan::call('invitations:prune', ['--days' => 30]));

        $this->assertDatabaseMissing('user_invitations', ['id' => $oldUsed->id]);
        $this->assertDatabaseHas('user_invitations', ['id' => $freshUsed->id]);
        $this->assertDatabaseHas('user_invitations', ['id' => $unused->id]);
    }

    public function test_dry_run_keeps_used_invitations(): void
    {
        $invitation = $this->invitation(User::factory()->create(), 'old-used', now()->subDays(40));

        $this->assertSame(0, Artisan::call('invitations:prune', ['--dry-run' => true]));

        $this->assertDatabaseHas('user_invitations', ['id' => $invitation->id]);
    }

    private function invitation(User $user, string $token, mixed $usedAt): UserInvitation
    {
        return UserInvitation::query()->create([
            'user_id' => $user->id,
            'purpose' => UserInvitation::PURPOSE_ACTIVATION,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDays(14),
            'used_at' => $usedAt,
        ]);
    }
}
