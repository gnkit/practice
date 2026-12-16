<?php

declare(strict_types=1);

namespace Tests\Feature\Reference;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Program;
use App\Models\ProgramGroup;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class DepartmentTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_admin_can_create_a_department(): void
    {
        $faculty = Faculty::factory()->create();

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/departments', [
                'faculty_id' => $faculty->id,
                'name_ru' => 'Кафедра информатики',
            ])
            ->assertCreated()
            ->assertJsonPath('data.faculty.id', $faculty->id)
            ->assertJsonPath('data.name', 'Кафедра информатики');
    }

    public function test_department_name_is_unique_within_a_faculty(): void
    {
        $faculty = Faculty::factory()->create();
        Department::factory()->create(['faculty_id' => $faculty->id, 'name_ru' => 'Кафедра ИТ']);

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/departments', [
                'faculty_id' => $faculty->id,
                'name_ru' => 'Кафедра ИТ',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('name_ru');
    }

    public function test_same_department_name_is_allowed_in_another_faculty(): void
    {
        $first = Faculty::factory()->create();
        $second = Faculty::factory()->create();
        Department::factory()->create(['faculty_id' => $first->id, 'name_ru' => 'Кафедра ИТ']);

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/departments', [
                'faculty_id' => $second->id,
                'name_ru' => 'Кафедра ИТ',
            ])
            ->assertCreated();
    }

    public function test_departments_can_be_filtered_by_faculty(): void
    {
        $faculty = Faculty::factory()->create();
        Department::factory()->create(['faculty_id' => $faculty->id]);
        Department::factory()->create();

        $this->actingAs($this->userWithRole('admin'))
            ->getJson("/api/v1/departments?filter[faculty_id]={$faculty->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.faculty_id', $faculty->id);
    }

    public function test_faculty_id_is_required_and_must_exist(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/departments', ['name_ru' => 'Без факультета'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('faculty_id');

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/departments', ['faculty_id' => 999999, 'name_ru' => 'Фантом'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('faculty_id');
    }

    public function test_department_with_program_groups_cannot_be_deleted(): void
    {
        $department = Department::factory()->create();
        ProgramGroup::factory()->create(['department_id' => $department->id]);

        $this->actingAs($this->userWithRole('admin'))
            ->deleteJson("/api/v1/departments/{$department->id}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'reference_in_use');

        $this->assertDatabaseHas('departments', ['id' => $department->id]);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'department.deleted']);
    }

    public function test_department_with_programs_cannot_be_deleted(): void
    {
        $department = Department::factory()->create();
        Program::factory()->create(['department_id' => $department->id]);

        $this->actingAs($this->userWithRole('admin'))
            ->deleteJson("/api/v1/departments/{$department->id}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'reference_in_use');
    }

    public function test_empty_department_can_be_deleted(): void
    {
        $department = Department::factory()->create(['name_ru' => 'Кафедра ИТ']);

        $this->actingAs($this->userWithRole('admin'))
            ->deleteJson("/api/v1/departments/{$department->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('departments', ['id' => $department->id]);

        /** @var AuditLog $audit */
        $audit = AuditLog::query()
            ->where('action', 'department.deleted')
            ->where('entity_id', $department->id)
            ->firstOrFail();

        $this->assertSame($department->faculty_id, $audit->before['faculty_id']);
        $this->assertSame('Кафедра ИТ', $audit->before['name_ru']);
        $this->assertNull($audit->after);
    }

    public function test_department_with_users_cannot_be_deleted(): void
    {
        $department = Department::factory()->create();
        User::factory()->create(['department_id' => $department->id]);

        $this->actingAs($this->userWithRole('admin'))
            ->deleteJson("/api/v1/departments/{$department->id}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'reference_in_use');

        $this->assertDatabaseHas('departments', ['id' => $department->id]);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'department.deleted']);
    }
}
