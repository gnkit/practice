<?php

declare(strict_types=1);

namespace Tests\Feature\Reference;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Program;
use App\Models\ProgramGroup;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class ProgramGroupTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_admin_can_create_a_program_group(): void
    {
        $department = Department::factory()->create();

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/program-groups', [
                'code' => 'B031',
                'name_ru' => 'Педагогика',
                'department_id' => $department->id,
            ])
            ->assertCreated()
            ->assertJsonPath('data.code', 'B031')
            ->assertJsonPath('data.name_ru', 'Педагогика')
            ->assertJsonPath('data.department.id', $department->id);
    }

    public function test_code_is_normalized_to_latin_uppercase(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/program-groups', [
                'code' => ' 6В 031 ',
                'name_ru' => 'Педагогика',
            ])
            ->assertCreated()
            ->assertJsonPath('data.code', '6B031');

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/program-groups', [
                'code' => '6B031',
                'name_ru' => 'Дубликат',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('code');
    }

    public function test_code_must_be_unique(): void
    {
        ProgramGroup::factory()->create(['code' => 'B031']);

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/program-groups', [
                'code' => 'B031',
                'name_ru' => 'Дубликат',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('code');
    }

    public function test_program_groups_can_be_filtered_by_department(): void
    {
        $department = Department::factory()->create();
        ProgramGroup::factory()->create(['department_id' => $department->id]);
        ProgramGroup::factory()->create();

        $this->actingAs($this->userWithRole('admin'))
            ->getJson("/api/v1/program-groups?filter[department_id]={$department->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.department_id', $department->id);
    }

    public function test_program_group_with_programs_cannot_be_deleted(): void
    {
        $programGroup = ProgramGroup::factory()->create();
        Program::factory()->create(['program_group_id' => $programGroup->id]);

        $this->actingAs($this->userWithRole('admin'))
            ->deleteJson("/api/v1/program-groups/{$programGroup->id}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'reference_in_use');
    }

    public function test_program_group_with_users_cannot_be_deleted(): void
    {
        $programGroup = ProgramGroup::factory()->create();
        User::factory()->create(['program_group_id' => $programGroup->id]);

        $this->actingAs($this->userWithRole('admin'))
            ->deleteJson("/api/v1/program-groups/{$programGroup->id}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'reference_in_use');

        $this->assertDatabaseHas('program_groups', ['id' => $programGroup->id]);
    }

    public function test_empty_program_group_can_be_deleted(): void
    {
        $programGroup = ProgramGroup::factory()->create([
            'code' => 'B031',
            'name_ru' => 'Педагогика',
        ]);

        $this->actingAs($this->userWithRole('admin'))
            ->deleteJson("/api/v1/program-groups/{$programGroup->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('program_groups', ['id' => $programGroup->id]);

        /** @var AuditLog $audit */
        $audit = AuditLog::query()
            ->where('action', 'program_group.deleted')
            ->where('entity_id', $programGroup->id)
            ->firstOrFail();

        $this->assertSame('B031', $audit->before['code']);
        $this->assertSame('Педагогика', $audit->before['name_ru']);
        $this->assertNull($audit->after);
    }

    public function test_read_only_roles_cannot_create_program_groups(): void
    {
        $this->actingAs($this->userWithRole('dean'))
            ->postJson('/api/v1/program-groups', [
                'code' => 'B031',
                'name_ru' => 'Педагогика',
            ])
            ->assertForbidden();
    }
}
