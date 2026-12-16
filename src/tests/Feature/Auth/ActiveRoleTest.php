<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Http\Middleware\ResolveActiveRole;
use App\Models\AuditLog;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class ActiveRoleTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    private function multiRoleUser(): User
    {
        $user = $this->userWithRole('teacher');
        $user->syncRoles(['teacher', 'department_head']);

        return $user->refresh();
    }

    public function test_me_returns_the_default_active_role(): void
    {
        $user = $this->multiRoleUser();

        $response = $this->actingAs($user)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.active_role', 'department_head')
            ->assertJsonPath('data.user.active_role_label', 'Заведующий кафедрой')
            ->assertJsonPath('data.user.active_role_scope', 'department');

        /** @var list<string> $permissions */
        $permissions = $response->json('data.user.permissions');

        $this->assertContains('users.view', $permissions);
        $this->assertContains('diaries.view', $permissions);
    }

    public function test_switching_to_a_role_uses_only_that_role_permissions(): void
    {
        $user = $this->multiRoleUser();

        $response = $this->actingAs($user)
            ->putJson('/api/v1/auth/active-role', ['role' => 'teacher'])
            ->assertOk()
            ->assertJsonPath('data.user.active_role', 'teacher')
            ->assertJsonPath('data.user.active_role_scope', 'placement');

        /** @var list<string> $permissions */
        $permissions = $response->json('data.user.permissions');

        $this->assertSame(['diaries.view'], $permissions);
        $this->assertNotContains('users.view', $permissions);
        $this->assertNotContains('orders.view', $permissions);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'user.active_role_changed',
            'entity_id' => $user->id,
        ]);
    }

    public function test_me_exposes_the_global_scope_for_an_admin(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.active_role_scope', 'global');
    }

    public function test_inactive_role_permission_is_denied(): void
    {
        $user = $this->multiRoleUser();

        $user->setActiveRole('teacher');
        $this->assertTrue($user->can('diaries.view'));
        $this->assertFalse($user->can('users.view'));
        $this->assertSame(['diaries.view'], $user->getAllPermissions()->pluck('name')->all());

        $user->setActiveRole('department_head');
        $this->assertTrue($user->can('users.view'));
        $this->assertTrue($user->can('diaries.view'));
    }

    public function test_cannot_switch_to_an_unassigned_role(): void
    {
        $user = $this->multiRoleUser();

        $this->actingAs($user)
            ->putJson('/api/v1/auth/active-role', ['role' => 'dean'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'role_not_assigned');
    }

    public function test_unknown_role_is_rejected_by_validation(): void
    {
        $user = $this->multiRoleUser();

        $this->actingAs($user)
            ->putJson('/api/v1/auth/active-role', ['role' => 'ghost'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('role');
    }

    public function test_switching_to_the_current_role_is_a_noop(): void
    {
        $user = $this->multiRoleUser();

        $this->actingAs($user)
            ->putJson('/api/v1/auth/active-role', ['role' => 'teacher'])
            ->assertOk();

        $this->actingAs($user)
            ->putJson('/api/v1/auth/active-role', ['role' => 'teacher'])
            ->assertOk();

        $this->assertSame(
            1,
            AuditLog::query()->where('action', 'user.active_role_changed')->count(),
        );
    }

    public function test_single_role_user_switches_to_the_same_role_without_audit(): void
    {
        $user = $this->userWithRole('teacher');

        $this->actingAs($user)
            ->putJson('/api/v1/auth/active-role', ['role' => 'teacher'])
            ->assertOk();

        $this->assertSame(
            0,
            AuditLog::query()->where('action', 'user.active_role_changed')->count(),
        );
    }

    public function test_stale_session_role_falls_back_to_the_default(): void
    {
        $user = $this->multiRoleUser();

        $this->withSession([ResolveActiveRole::SESSION_KEY => 'dean'])
            ->actingAs($user)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.active_role', 'department_head');
    }
}
