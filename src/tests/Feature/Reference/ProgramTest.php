<?php

declare(strict_types=1);

namespace Tests\Feature\Reference;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Group;
use App\Models\Program;
use App\Models\ProgramGroup;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class ProgramTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_admin_can_create_a_program(): void
    {
        $department = Department::factory()->create();

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/programs', [
                'department_id' => $department->id,
                'code' => '6B01501',
                'name_ru' => 'Информатика',
                'level' => 'bachelor',
            ])
            ->assertCreated()
            ->assertJsonPath('data.code', '6B01501')
            ->assertJsonPath('data.level', 'bachelor')
            ->assertJsonPath('data.department.id', $department->id);
    }

    public function test_code_is_normalized_to_latin_uppercase(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/programs', [
                'department_id' => Department::factory()->create()->id,
                'code' => '6В 01501',
                'name_ru' => 'Информатика',
            ])
            ->assertCreated()
            ->assertJsonPath('data.code', '6B01501');

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/programs', [
                'department_id' => Department::factory()->create()->id,
                'code' => '6B01501',
                'name_ru' => 'Дубликат',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('code');
    }

    public function test_code_must_be_unique(): void
    {
        Program::factory()->create(['code' => '6B01501']);

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/programs', [
                'department_id' => Department::factory()->create()->id,
                'code' => '6B01501',
                'name_ru' => 'Дубликат',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('code');
    }

    public function test_level_must_be_known(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/programs', [
                'department_id' => Department::factory()->create()->id,
                'code' => 'X-1',
                'name_ru' => 'Программа',
                'level' => 'doctorate',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('level');
    }

    public function test_programs_can_be_filtered_by_department(): void
    {
        $department = Department::factory()->create();
        Program::factory()->create(['department_id' => $department->id]);
        Program::factory()->create();

        $this->actingAs($this->userWithRole('admin'))
            ->getJson("/api/v1/programs?filter[department_id]={$department->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.department_id', $department->id);
    }

    public function test_program_can_belong_to_a_program_group(): void
    {
        $programGroup = ProgramGroup::factory()->create([
            'code' => 'B031',
            'name_ru' => 'Педагогика',
        ]);

        $response = $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/programs', [
                'department_id' => Department::factory()->create()->id,
                'program_group_id' => $programGroup->id,
                'code' => '6B01501',
                'name_ru' => 'Информатика',
            ])
            ->assertCreated()
            ->assertJsonPath('data.program_group_id', $programGroup->id)
            ->assertJsonPath('data.program_group.code', 'B031');

        $programId = $response->json('data.id');

        $this->actingAs($this->userWithRole('admin'))
            ->getJson("/api/v1/programs?filter[program_group_id]={$programGroup->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $programId);
    }

    public function test_programs_can_be_searched_by_code(): void
    {
        Program::factory()->create(['code' => 'ABC123']);
        Program::factory()->create(['code' => 'XYZ999']);

        $response = $this->actingAs($this->userWithRole('admin'))
            ->getJson('/api/v1/programs?q=ABC')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->assertSame('ABC123', $response->json('data.0.code'));
    }

    public function test_program_with_groups_cannot_be_deleted(): void
    {
        $program = Program::factory()->create();
        Group::factory()->create(['program_id' => $program->id]);

        $this->actingAs($this->userWithRole('admin'))
            ->deleteJson("/api/v1/programs/{$program->id}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'reference_in_use');
    }

    public function test_program_with_users_cannot_be_deleted(): void
    {
        $program = Program::factory()->create();
        User::factory()->create(['program_id' => $program->id]);

        $this->actingAs($this->userWithRole('admin'))
            ->deleteJson("/api/v1/programs/{$program->id}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'reference_in_use');

        $this->assertDatabaseHas('programs', ['id' => $program->id]);
    }

    public function test_empty_program_can_be_deleted(): void
    {
        $program = Program::factory()->create([
            'code' => '6B01501',
            'name_ru' => 'Информатика',
        ]);

        $this->actingAs($this->userWithRole('admin'))
            ->deleteJson("/api/v1/programs/{$program->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('programs', ['id' => $program->id]);

        /** @var AuditLog $audit */
        $audit = AuditLog::query()
            ->where('action', 'program.deleted')
            ->where('entity_id', $program->id)
            ->firstOrFail();

        $this->assertSame($program->department_id, $audit->before['department_id']);
        $this->assertSame('6B01501', $audit->before['code']);
        $this->assertSame('Информатика', $audit->before['name_ru']);
        $this->assertNull($audit->after);
    }
}
