<?php

declare(strict_types=1);

namespace Tests\Feature\Users;

use App\Enums\UserStatus;
use App\Models\Department;
use App\Models\Group;
use App\Models\Institution;
use App\Models\Program;
use App\Models\ProgramGroup;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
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
            'roles' => ['student'],
        ], $overrides);
    }

    public function test_admin_creates_an_active_student_with_the_initial_password(): void
    {
        $group = Group::factory()->create();

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/users', $this->payload([
                'group_id' => $group->id,
                'email' => 'student@example.com',
            ]))
            ->assertCreated()
            ->assertJsonPath('data.iin', '990101300123')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.must_change_password', true)
            ->assertJsonPath('data.roles.0', 'student')
            ->assertJsonPath('data.group.id', $group->id);

        $user = User::query()->where('iin', '990101300123')->firstOrFail();

        $this->assertSame('Иванов Иван Иванович', $user->name);
        $this->assertNotNull($user->password);
        $this->assertNull($user->password_changed_at);
        $this->assertTrue($user->hasRole('student'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.created', 'entity_id' => $user->id]);
    }

    public function test_course_is_optional_and_validated(): void
    {
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->postJson('/api/v1/users', $this->payload(['course' => 3]))
            ->assertCreated()
            ->assertJsonPath('data.course', 3);

        foreach ([0, 7, 'abc'] as $index => $course) {
            $this->actingAs($admin)
                ->postJson('/api/v1/users', $this->payload([
                    'iin' => '99010130012'.(4 + $index),
                    'course' => $course,
                ]))
                ->assertStatus(422)
                ->assertJsonValidationErrors('course');
        }
    }

    public function test_student_program_program_group_and_institution_are_saved(): void
    {
        $programGroup = ProgramGroup::factory()->create();
        $program = Program::factory()->create(['program_group_id' => $programGroup->id]);
        $institution = Institution::factory()->create();

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/users', $this->payload([
                'program_id' => $program->id,
                'program_group_id' => $programGroup->id,
                'institution_id' => $institution->id,
                'course' => 2,
            ]))
            ->assertCreated()
            ->assertJsonPath('data.program_id', $program->id)
            ->assertJsonPath('data.program_group_id', $programGroup->id)
            ->assertJsonPath('data.institution_id', $institution->id)
            ->assertJsonPath('data.program.id', $program->id)
            ->assertJsonPath('data.program_group.id', $programGroup->id)
            ->assertJsonPath('data.institution.id', $institution->id)
            ->assertJsonPath('data.course', 2);

        $user = User::query()->where('iin', '990101300123')->firstOrFail();

        $this->assertSame($program->id, $user->program_id);
        $this->assertSame($programGroup->id, $user->program_group_id);
        $this->assertSame($institution->id, $user->institution_id);
    }

    public function test_program_group_must_match_the_program(): void
    {
        $programGroup = ProgramGroup::factory()->create();
        $otherGroup = ProgramGroup::factory()->create();
        $program = Program::factory()->create(['program_group_id' => $programGroup->id]);

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/users', $this->payload([
                'program_id' => $program->id,
                'program_group_id' => $otherGroup->id,
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('program_group_id');
    }

    public function test_project_fields_are_ignored(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/users', $this->payload([
                'status' => 'blocked',
                'password' => 'hacked-password',
                'must_change_password' => false,
                'password_changed_at' => now(),
            ]))
            ->assertCreated();

        $user = User::query()->where('iin', '990101300123')->firstOrFail();

        $this->assertSame(UserStatus::Active, $user->status);
        $this->assertTrue((bool) $user->must_change_password);
        $this->assertNull($user->password_changed_at);
        $this->assertTrue(Hash::check(
            (string) config('auth.initial_password'),
            (string) $user->password,
        ));
        $this->assertFalse(Hash::check('hacked-password', (string) $user->password));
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

    public function test_roles_are_required_and_known(): void
    {
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->postJson('/api/v1/users', $this->payload(['roles' => []]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('roles');

        $this->actingAs($admin)
            ->postJson('/api/v1/users', $this->payload(['iin' => '990101300124', 'roles' => ['superuser']]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('roles.0');
    }

    public function test_unknown_group_is_rejected(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/users', $this->payload(['group_id' => 999999]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('group_id');
    }

    public function test_deleted_group_is_rejected_on_create(): void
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
                'roles' => ['teacher'],
                'department_id' => $department->id,
            ]))
            ->assertCreated()
            ->assertJsonPath('data.roles.0', 'teacher');
    }

    public function test_external_reviewer_can_be_created_without_organization(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/users', $this->payload(['roles' => ['external_reviewer']]))
            ->assertCreated();
    }

    public function test_staff_can_be_created_with_several_roles(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/users', $this->payload([
                'roles' => ['teacher', 'department_head'],
            ]))
            ->assertCreated();

        $user = User::query()->where('iin', '990101300123')->firstOrFail();
        $this->assertSame(['department_head', 'teacher'], $user->getRoleNames()->sort()->values()->all());
    }

    public function test_admin_can_be_created_as_a_single_role_family(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/users', $this->payload(['roles' => ['admin']]))
            ->assertCreated()
            ->assertJsonPath('data.roles.0', 'admin');
    }

    public function test_admin_cannot_be_combined_with_staff_roles(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/users', $this->payload([
                'roles' => ['admin', 'teacher'],
            ]))
            ->assertStatus(422)
            ->assertJsonPath('code', 'role_family_mixed');
    }

    public function test_dean_and_department_staff_cannot_create_users(): void
    {
        foreach (['dean', 'department_staff'] as $role) {
            $this->actingAs($this->userWithRole($role))
                ->postJson('/api/v1/users', $this->payload())
                ->assertForbidden();
        }
    }

    public function test_created_user_can_log_in_with_the_initial_password(): void
    {
        $admin = $this->userWithRole('admin');
        $group = Group::factory()->create();

        $this->actingAs($admin)
            ->postJson('/api/v1/users', $this->payload(['group_id' => $group->id]))
            ->assertCreated();

        $this->postJson('/api/v1/auth/login', [
            'iin' => '990101300123',
            'password' => (string) config('auth.initial_password'),
        ])
            ->assertStatus(403)
            ->assertJsonPath('code', 'password_change_required')
            ->assertJsonPath('user.status', 'active');
    }

    public function test_program_is_not_required_for_students(): void
    {
        Program::factory()->create();

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/users', $this->payload())
            ->assertCreated();
    }
}
