<?php

declare(strict_types=1);

namespace Tests\Feature\Users;

use App\Models\Department;
use App\Models\Group;
use App\Models\Program;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class UserCreateTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'iin' => '990101300123',
            'last_name' => 'Иванов',
            'first_name' => 'Иван',
            'middle_name' => 'Иванович',
            'role' => 'student',
        ], $overrides);
    }

    public function test_admin_creates_a_pending_student(): void
    {
        $group = Group::factory()->create();

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/users', $this->payload([
                'group_id' => $group->id,
                'email' => 'student@example.com',
            ]))
            ->assertCreated()
            ->assertJsonPath('data.iin', '990101300123')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.roles.0', 'student')
            ->assertJsonPath('data.group.id', $group->id);

        $user = User::query()->where('iin', '990101300123')->firstOrFail();

        $this->assertSame('Иванов Иван Иванович', $user->name);
        $this->assertNull($user->password);
        $this->assertTrue($user->hasRole('student'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.created', 'entity_id' => $user->id]);
    }

    public function test_project_fields_are_ignored(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/users', $this->payload([
                'status' => 'active',
                'password' => 'hacked-password',
                'must_change_password' => false,
            ]))
            ->assertCreated();

        $user = User::query()->where('iin', '990101300123')->firstOrFail();

        $this->assertSame('pending', $user->status);
        $this->assertNull($user->password);
    }

    public function test_iin_must_be_unique(): void
    {
        User::factory()->create(['iin' => '990101300123']);

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/users', $this->payload())
            ->assertStatus(422)
            ->assertJsonValidationErrors('iin');
    }

    public function test_iin_must_have_twelve_digits(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/users', $this->payload(['iin' => '12345']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('iin');
    }

    public function test_email_must_be_unique(): void
    {
        $existing = User::factory()->create();
        $existing->forceFill(['email' => 'taken@example.com'])->save();

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/users', $this->payload(['email' => 'taken@example.com']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');
    }

    public function test_role_is_required_and_known(): void
    {
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->postJson('/api/v1/users', $this->payload(['role' => '']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('role');

        $this->actingAs($admin)
            ->postJson('/api/v1/users', $this->payload(['iin' => '990101300124', 'role' => 'superuser']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('role');
    }

    public function test_unknown_group_is_rejected(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/users', $this->payload(['group_id' => 999999]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('group_id');
    }

    public function test_soft_deleted_group_is_rejected_on_create(): void
    {
        $group = Group::factory()->create();
        $group->delete();

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/users', $this->payload(['group_id' => $group->id]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('group_id');

        $this->assertDatabaseMissing('users', ['iin' => '990101300123']);
    }

    public function test_teacher_gets_department(): void
    {
        $department = Department::factory()->create();

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/users', $this->payload([
                'iin' => '880101300123',
                'role' => 'teacher',
                'department_id' => $department->id,
            ]))
            ->assertCreated()
            ->assertJsonPath('data.roles.0', 'teacher');
    }

    public function test_external_teacher_can_be_created_without_organization(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/users', $this->payload(['role' => 'subject_teacher']))
            ->assertCreated();
    }

    public function test_umo_and_dean_cannot_create_users(): void
    {
        foreach (['umo', 'dean'] as $role) {
            $this->actingAs($this->userWithRole($role))
                ->postJson('/api/v1/users', $this->payload())
                ->assertForbidden();
        }
    }

    public function test_created_user_can_be_activated_with_an_issued_code(): void
    {
        $admin = $this->userWithRole('admin');
        $group = Group::factory()->create();

        $userId = $this->actingAs($admin)
            ->postJson('/api/v1/users', $this->payload(['group_id' => $group->id]))
            ->assertCreated()
            ->json('data.id');

        $code = $this->actingAs($admin)
            ->postJson("/api/v1/users/{$userId}/invitations")
            ->assertCreated()
            ->json('data.code');

        $this->postJson('/api/v1/auth/activate', [
            'iin' => '990101300123',
            'code' => $code,
            'password' => 'brand-new-password',
            'password_confirmation' => 'brand-new-password',
        ])
            ->assertOk()
            ->assertJsonPath('data.user.status', 'active');
    }

    public function test_program_is_not_required_for_students(): void
    {
        Program::factory()->create();

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/users', $this->payload())
            ->assertCreated();
    }
}
