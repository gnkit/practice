<?php

declare(strict_types=1);

namespace Tests\Feature\Users;

use App\Models\Department;
use App\Models\Faculty;
use App\Models\Group;
use App\Models\Program;
use App\Models\ProgramGroup;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class UserIndexTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_admin_sees_all_users(): void
    {
        User::factory()->count(4)->create();

        $this->actingAs($this->userWithRole('admin'))
            ->getJson('/api/v1/users')
            ->assertOk()
            ->assertJsonPath('meta.total', 5);
    }

    public function test_users_can_be_searched_by_name_and_iin(): void
    {
        $this->userWithRole('student')->forceFill([
            'iin' => '990101300123',
            'last_name' => 'Иванов',
            'first_name' => 'Иван',
        ])->save();

        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->getJson('/api/v1/users?q=Иванов')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($admin)
            ->getJson('/api/v1/users?q=990101300123')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_users_can_be_filtered_by_role(): void
    {
        $this->userWithRole('student');
        $this->userWithRole('teacher');
        $admin = $this->userWithRole('admin');

        $response = $this->actingAs($admin)
            ->getJson('/api/v1/users?filter[role]=student')
            ->assertOk();

        $this->assertSame(['student'], $response->json('data.0.roles'));
    }

    public function test_users_can_be_filtered_by_status(): void
    {
        User::factory()->pending()->create();
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->getJson('/api/v1/users?filter[status]=pending')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'pending');
    }

    public function test_user_search_finds_a_user_beyond_the_first_hundred(): void
    {
        User::factory()->count(101)->create();

        $target = User::factory()->create([
            'last_name' => 'Уникальный',
            'first_name' => 'Студент',
            'iin' => '990101399999',
        ]);

        $this->actingAs($this->userWithRole('admin'))
            ->getJson('/api/v1/users?q=Уникальный&per_page=20')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $target->id);
    }

    public function test_users_can_be_filtered_by_group(): void
    {
        $group = Group::factory()->create();
        User::factory()->create(['group_id' => $group->id]);
        User::factory()->create();
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->getJson("/api/v1/users?filter[group_id]={$group->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_users_can_be_filtered_by_program_program_group_and_course(): void
    {
        $programGroup = ProgramGroup::factory()->create();
        $program = Program::factory()->create(['program_group_id' => $programGroup->id]);

        User::factory()->create([
            'program_id' => $program->id,
            'program_group_id' => $programGroup->id,
            'course' => 2,
        ]);
        User::factory()->create([
            'program_id' => $program->id,
            'program_group_id' => $programGroup->id,
            'course' => 4,
        ]);
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->getJson("/api/v1/users?filter[program_id]={$program->id}")
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->actingAs($admin)
            ->getJson("/api/v1/users?filter[program_group_id]={$programGroup->id}")
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->actingAs($admin)
            ->getJson('/api/v1/users?filter[course]=4')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.course', 4);
    }

    public function test_dean_sees_only_users_of_own_faculties(): void
    {
        $own = Faculty::factory()->create();
        $other = Faculty::factory()->create();

        User::factory()->create(['faculty_id' => $own->id, 'last_name' => 'Свой']);
        User::factory()->create(['faculty_id' => $other->id, 'last_name' => 'Чужой']);

        $dean = $this->userWithRole('dean', ['faculty_id' => $own->id]);

        $response = $this->actingAs($dean)
            ->getJson('/api/v1/users')
            ->assertOk();

        $names = array_column($response->json('data'), 'last_name');

        $this->assertContains('Свой', $names);
        $this->assertNotContains('Чужой', $names);
    }

    public function test_dean_sees_users_through_the_group_faculty(): void
    {
        $faculty = Faculty::factory()->create();
        $department = Department::factory()->create(['faculty_id' => $faculty->id]);
        $program = Program::factory()->create(['department_id' => $department->id]);
        $group = Group::factory()->create(['program_id' => $program->id]);

        $student = User::factory()->create([
            'group_id' => $group->id,
            'last_name' => 'Из группы',
        ]);

        $dean = $this->userWithRole('dean', ['faculty_id' => $faculty->id]);

        $response = $this->actingAs($dean)
            ->getJson('/api/v1/users')
            ->assertOk();

        $names = array_column($response->json('data'), 'last_name');

        $this->assertContains('Из группы', $names);

        $row = collect($response->json('data'))->firstWhere('id', $student->id);

        $this->assertNotNull($row);
        $this->assertSame($faculty->id, $row['faculty']['id']);

        $filtered = $this->actingAs($dean)
            ->getJson('/api/v1/users?filter[faculty_id]='.$faculty->id)
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $ids = array_column($filtered->json('data'), 'id');
        $this->assertContains($student->id, $ids);
    }

    public function test_dean_without_scope_sees_nothing(): void
    {
        User::factory()->count(3)->create();

        $this->actingAs($this->userWithRole('dean'))
            ->getJson('/api/v1/users')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);
    }

    public function test_department_head_sees_users_of_own_departments(): void
    {
        $faculty = Faculty::factory()->create();
        $own = Department::factory()->create(['faculty_id' => $faculty->id]);
        $other = Department::factory()->create(['faculty_id' => $faculty->id]);

        User::factory()->create(['department_id' => $own->id, 'last_name' => 'Наш']);
        User::factory()->create(['department_id' => $other->id, 'last_name' => 'Не наш']);

        $head = $this->userWithRole('department_head', ['department_id' => $own->id]);

        $response = $this->actingAs($head)
            ->getJson('/api/v1/users')
            ->assertOk();

        $names = array_column($response->json('data'), 'last_name');

        $this->assertContains('Наш', $names);
        $this->assertNotContains('Не наш', $names);
    }

    public function test_admin_can_open_a_user_card(): void
    {
        $teacher = $this->userWithRole('teacher');

        $this->actingAs($this->userWithRole('admin'))
            ->getJson("/api/v1/users/{$teacher->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $teacher->id)
            ->assertJsonPath('data.roles.0', 'teacher');
    }

    public function test_admin_can_update_a_profile(): void
    {
        $student = $this->userWithRole('student');

        $this->actingAs($this->userWithRole('admin'))
            ->patchJson("/api/v1/users/{$student->id}", [
                'last_name' => 'Петров',
                'first_name' => 'Пётр',
                'course' => 2,
            ])
            ->assertOk()
            ->assertJsonPath('data.last_name', 'Петров')
            ->assertJsonPath('data.full_name', 'Петров Пётр')
            ->assertJsonPath('data.course', 2);

        $this->actingAs($this->userWithRole('admin'))
            ->patchJson("/api/v1/users/{$student->id}", ['course' => 7])
            ->assertStatus(422)
            ->assertJsonValidationErrors('course');
    }

    public function test_unknown_group_is_rejected(): void
    {
        $student = $this->userWithRole('student');

        $this->actingAs($this->userWithRole('admin'))
            ->patchJson("/api/v1/users/{$student->id}", ['group_id' => 999999])
            ->assertStatus(422)
            ->assertJsonValidationErrors('group_id');
    }

    public function test_user_search_is_rate_limited(): void
    {
        $admin = $this->userWithRole('admin');

        for ($request = 0; $request < 120; $request++) {
            $this->actingAs($admin)
                ->getJson('/api/v1/users')
                ->assertOk();
        }

        $this->actingAs($admin)
            ->getJson('/api/v1/users')
            ->assertStatus(429);
    }

    public function test_deleted_group_is_rejected_on_update(): void
    {
        $student = User::factory()->create(['group_id' => Group::factory()->create()->id]);
        $activeGroupId = $student->group_id;
        $deletedGroup = Group::factory()->create();
        $deletedGroup->delete();

        $this->actingAs($this->userWithRole('admin'))
            ->patchJson("/api/v1/users/{$student->id}", ['group_id' => $deletedGroup->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors('group_id');

        $this->assertDatabaseHas('users', [
            'id' => $student->id,
            'group_id' => $activeGroupId,
        ]);
    }

    public function test_users_export_escapes_formula_cells(): void
    {
        $formula = User::factory()->create([
            'iin' => '990101300777',
            'last_name' => '=1+1',
            'first_name' => '+2',
            'middle_name' => '-3',
            'email' => '@cmd',
        ]);
        $formula->assignRole('student');

        $normal = User::factory()->create([
            'iin' => '990101300778',
            'last_name' => 'Иванов',
            'first_name' => 'Иван',
            'middle_name' => 'Иванович',
            'email' => 'normal@example.kz',
        ]);
        $normal->assignRole('student');

        $csv = (string) $this->actingAs($this->userWithRole('admin'))
            ->get('/api/v1/users/export')
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString("'=1+1", $csv);
        $this->assertStringContainsString("'+2", $csv);
        $this->assertStringContainsString("'-3", $csv);
        $this->assertStringContainsString("'@cmd", $csv);
        $this->assertStringContainsString('Иванов', $csv);
        $this->assertStringContainsString('normal@example.kz', $csv);
    }
}
