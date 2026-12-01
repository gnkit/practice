<?php

declare(strict_types=1);

namespace Tests\Feature\Users;

use App\Models\Department;
use App\Models\Faculty;
use App\Models\Group;
use App\Models\Program;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class UserVisibilityTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_guest_cannot_list_users(): void
    {
        $this->getJson('/api/v1/users')->assertUnauthorized();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function blockedRoles(): array
    {
        return [
            'student' => ['student'],
            'teacher' => ['teacher'],
            'external reviewer' => ['external_reviewer'],
        ];
    }

    #[DataProvider('blockedRoles')]
    public function test_roles_without_access_get_forbidden(string $role): void
    {
        $this->actingAs($this->userWithRole($role))
            ->getJson('/api/v1/users')
            ->assertForbidden();
    }

    public function test_read_only_staff_reads_but_does_not_write(): void
    {
        $reader = $this->userWithPermissions(['users.view', 'users.view_all']);
        $student = $this->userWithRole('student');

        $this->actingAs($reader)->getJson('/api/v1/users')->assertOk();
        $this->actingAs($reader)->getJson("/api/v1/users/{$student->id}")->assertOk();

        $this->actingAs($reader)
            ->patchJson("/api/v1/users/{$student->id}", ['last_name' => 'Петров'])
            ->assertForbidden();

        $this->actingAs($reader)
            ->postJson("/api/v1/users/{$student->id}/block")
            ->assertForbidden();
    }

    public function test_dean_can_view_only_users_of_own_faculty(): void
    {
        $own = Faculty::factory()->create();
        $other = Faculty::factory()->create();

        $ownUser = User::factory()->create(['faculty_id' => $own->id]);
        $otherUser = User::factory()->create(['faculty_id' => $other->id]);

        $dean = $this->userWithRole('dean', ['faculty_id' => $own->id]);

        $this->actingAs($dean)->getJson("/api/v1/users/{$ownUser->id}")->assertOk();
        $this->actingAs($dean)->getJson("/api/v1/users/{$otherUser->id}")->assertForbidden();
    }

    public function test_dean_can_view_a_user_through_the_group_faculty(): void
    {
        $faculty = Faculty::factory()->create();
        $department = Department::factory()->create(['faculty_id' => $faculty->id]);
        $program = Program::factory()->create(['department_id' => $department->id]);
        $group = Group::factory()->create(['program_id' => $program->id]);

        $student = User::factory()->create(['group_id' => $group->id]);

        $dean = $this->userWithRole('dean', ['faculty_id' => $faculty->id]);

        $this->actingAs($dean)->getJson("/api/v1/users/{$student->id}")->assertOk();
    }

    public function test_dean_cannot_view_a_user_whose_group_is_in_another_faculty(): void
    {
        $facultyA = Faculty::factory()->create();
        $facultyB = Faculty::factory()->create();
        $departmentB = Department::factory()->create(['faculty_id' => $facultyB->id]);
        $programB = Program::factory()->create(['department_id' => $departmentB->id]);
        $groupB = Group::factory()->create(['program_id' => $programB->id]);

        $student = User::factory()->create([
            'faculty_id' => $facultyA->id,
            'group_id' => $groupB->id,
        ]);

        $deanA = $this->userWithRole('dean', ['faculty_id' => $facultyA->id]);

        $this->actingAs($deanA)->getJson("/api/v1/users/{$student->id}")->assertForbidden();

        $deanB = $this->userWithRole('dean', ['faculty_id' => $facultyB->id]);

        $this->actingAs($deanB)->getJson("/api/v1/users/{$student->id}")->assertOk();
    }

    public function test_dean_without_scope_cannot_view_any_user(): void
    {
        $user = User::factory()->create();

        $this->actingAs($this->userWithRole('dean'))
            ->getJson("/api/v1/users/{$user->id}")
            ->assertForbidden();
    }

    public function test_global_reader_sees_users_without_scope(): void
    {
        $user = User::factory()->create();

        $this->actingAs($this->userWithPermissions(['users.view', 'users.view_all']))
            ->getJson("/api/v1/users/{$user->id}")
            ->assertOk();
    }

    public function test_custom_role_with_users_view_without_placement_sees_nothing(): void
    {
        $user = User::factory()->create(['faculty_id' => Faculty::factory()->create()->id]);

        $role = Role::findOrCreate('faculty_supervisor', 'web');
        $role->syncPermissions(['users.view']);
        $supervisor = $this->userWithRole('faculty_supervisor');

        $this->actingAs($supervisor)
            ->getJson('/api/v1/users')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->actingAs($supervisor)
            ->getJson("/api/v1/users/{$user->id}")
            ->assertForbidden();
    }

    public function test_dean_with_users_view_all_sees_all_users(): void
    {
        $own = Faculty::factory()->create();
        $other = Faculty::factory()->create();
        $ownUser = User::factory()->create(['faculty_id' => $own->id]);
        $otherUser = User::factory()->create(['faculty_id' => $other->id]);

        $dean = $this->userWithRole('dean', ['faculty_id' => $own->id]);
        $this->grantRolePermission($dean, 'users.view_all');

        $this->actingAs($dean)
            ->getJson("/api/v1/users/{$ownUser->id}")
            ->assertOk();

        $this->actingAs($dean)
            ->getJson("/api/v1/users/{$otherUser->id}")
            ->assertOk();

        $ids = array_column(
            $this->actingAs($dean)->getJson('/api/v1/users')->assertOk()->json('data'),
            'id',
        );

        $this->assertContains($ownUser->id, $ids);
        $this->assertContains($otherUser->id, $ids);
    }

    public function test_custom_global_reader_sees_all_users(): void
    {
        $other = User::factory()->create(['faculty_id' => Faculty::factory()->create()->id]);

        $reader = $this->userWithPermissions(['users.view', 'users.view_all']);

        $this->actingAs($reader)
            ->getJson("/api/v1/users/{$other->id}")
            ->assertOk();

        $ids = array_column(
            $this->actingAs($reader)->getJson('/api/v1/users')->assertOk()->json('data'),
            'id',
        );

        $this->assertContains($other->id, $ids);
    }
}
