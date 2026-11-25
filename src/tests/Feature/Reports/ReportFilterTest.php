<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Models\Order;
use App\Models\User;
use App\Models\UserScope;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesReportData;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class ReportFilterTest extends TestCase
{
    use CreatesReportData;
    use CreatesUsers;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $this->admin = $this->userWithRole('admin');
    }

    public function test_admin_gets_all_filter_options(): void
    {
        [$facultyA, , , $groupA] = $this->academicUnit('Факультет А');
        [$facultyB] = $this->academicUnit('Факультет Б');
        Order::factory()->create(['number' => 'ORD-1']);
        $this->userWithRole('teacher');

        $response = $this->actingAs($this->admin)
            ->getJson('/api/v1/reports/filters')
            ->assertOk()
            ->assertJsonPath('data.faculties.0.name', 'Факультет А')
            ->assertJsonPath('data.faculties.1.name', 'Факультет Б')
            ->assertJsonPath('data.groups.0.name', 'Группа Факультет А')
            ->assertJsonPath('data.statuses.0.value', 'draft');

        $this->assertNotNull($response->json('data.orders.0.id'));
        $this->assertNotNull($response->json('data.tutors.0.id'));
        $this->assertSame($groupA->program->department->faculty_id, $facultyA->id);
    }

    public function test_dean_gets_only_scoped_options_and_empty_lists_without_scope(): void
    {
        [$facultyA, $departmentA, , $groupA] = $this->academicUnit('Факультет А');
        $this->academicUnit('Факультет Б');

        $dean = $this->userWithRole('dean');
        UserScope::query()->create([
            'user_id' => $dean->id,
            'scope_type' => 'faculty',
            'scope_id' => $facultyA->id,
        ]);

        $this->actingAs($dean)
            ->getJson('/api/v1/reports/filters')
            ->assertOk()
            ->assertJsonCount(1, 'data.faculties')
            ->assertJsonPath('data.faculties.0.name', 'Факультет А')
            ->assertJsonCount(1, 'data.departments')
            ->assertJsonPath('data.departments.0.id', $departmentA->id)
            ->assertJsonCount(1, 'data.groups')
            ->assertJsonPath('data.groups.0.id', $groupA->id);

        $head = $this->userWithRole('department_head');

        $this->actingAs($head)
            ->getJson('/api/v1/reports/filters')
            ->assertOk()
            ->assertJsonCount(0, 'data.faculties')
            ->assertJsonCount(0, 'data.departments')
            ->assertJsonCount(0, 'data.programs')
            ->assertJsonCount(0, 'data.groups')
            ->assertJsonCount(0, 'data.orders')
            ->assertJsonCount(0, 'data.institutions')
            ->assertJsonCount(0, 'data.tutors');
    }

    public function test_dean_tutor_options_are_scoped(): void
    {
        [$facultyA] = $this->academicUnit('Факультет А');
        [$facultyB] = $this->academicUnit('Факультет Б');

        $ownTutor = $this->userWithRole('teacher');
        $ownTutor->forceFill(['faculty_id' => $facultyA->id, 'last_name' => 'Свой'])->save();

        $otherTutor = $this->userWithRole('teacher');
        $otherTutor->forceFill(['faculty_id' => $facultyB->id, 'last_name' => 'Чужой'])->save();

        $dean = $this->userWithRole('dean');
        UserScope::query()->create([
            'user_id' => $dean->id,
            'scope_type' => 'faculty',
            'scope_id' => $facultyA->id,
        ]);

        $this->actingAs($dean)
            ->getJson('/api/v1/reports/filters')
            ->assertOk()
            ->assertJsonCount(1, 'data.tutors')
            ->assertJsonPath('data.tutors.0.id', $ownTutor->id);
    }

    public function test_admin_with_scope_gets_all_filter_options(): void
    {
        [$facultyA] = $this->academicUnit('Факультет А');
        $this->academicUnit('Факультет Б');

        UserScope::query()->create([
            'user_id' => $this->admin->id,
            'scope_type' => 'faculty',
            'scope_id' => $facultyA->id,
        ]);

        $this->actingAs($this->admin)
            ->getJson('/api/v1/reports/filters')
            ->assertOk()
            ->assertJsonCount(2, 'data.faculties');
    }

    public function test_teacher_cannot_read_filter_options(): void
    {
        $this->actingAs($this->userWithRole('teacher'))
            ->getJson('/api/v1/reports/filters')
            ->assertForbidden();
    }

    public function test_department_head_options_follow_department_scope(): void
    {
        [$facultyA, $departmentA, , $groupA] = $this->academicUnit('Факультет А');
        $this->academicUnit('Факультет Б');

        $head = $this->userWithRole('department_head');
        UserScope::query()->create([
            'user_id' => $head->id,
            'scope_type' => 'department',
            'scope_id' => $departmentA->id,
        ]);

        $this->actingAs($head)
            ->getJson('/api/v1/reports/filters')
            ->assertOk()
            ->assertJsonCount(1, 'data.faculties')
            ->assertJsonPath('data.faculties.0.id', $facultyA->id)
            ->assertJsonCount(1, 'data.departments')
            ->assertJsonPath('data.departments.0.id', $departmentA->id)
            ->assertJsonCount(1, 'data.groups')
            ->assertJsonPath('data.groups.0.id', $groupA->id);
    }
}
