<?php

declare(strict_types=1);

namespace Tests\Feature\Reference;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Group;
use App\Models\Program;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class GroupTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_admin_can_create_a_group(): void
    {
        $program = Program::factory()->create();

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/groups', [
                'program_id' => $program->id,
                'code' => 'ПИ-21-1',
                'name_ru' => 'ПИ-21-1',
                'course' => 2,
                'language' => 'ru',
            ])
            ->assertCreated()
            ->assertJsonPath('data.code', 'ПИ-21-1')
            ->assertJsonPath('data.program.id', $program->id);
    }

    public function test_code_must_be_unique(): void
    {
        Group::factory()->create(['code' => 'ПИ-21-1']);

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/groups', [
                'program_id' => Program::factory()->create()->id,
                'code' => 'ПИ-21-1',
                'name_ru' => 'Дубликат',
                'course' => 1,
                'language' => 'ru',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('code');
    }

    public function test_course_must_be_between_one_and_six(): void
    {
        $program = Program::factory()->create();

        foreach ([0, 7] as $course) {
            $this->actingAs($this->userWithRole('admin'))
                ->postJson('/api/v1/groups', [
                    'program_id' => $program->id,
                    'code' => 'G-'.$course,
                    'name_ru' => 'Группа',
                    'course' => $course,
                    'language' => 'ru',
                ])
                ->assertStatus(422)
                ->assertJsonValidationErrors('course');
        }
    }

    public function test_language_must_be_supported(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/groups', [
                'program_id' => Program::factory()->create()->id,
                'code' => 'G-TR',
                'name_ru' => 'Группа',
                'course' => 1,
                'language' => 'tr',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('language');
    }

    public function test_kazakh_language_is_supported_and_legacy_kz_is_rejected(): void
    {
        $program = Program::factory()->create();

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/groups', [
                'program_id' => $program->id,
                'code' => 'G-KK',
                'name_ru' => 'Группа',
                'course' => 1,
                'language' => 'kk',
            ])
            ->assertCreated()
            ->assertJsonPath('data.language', 'kk');

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/groups', [
                'program_id' => $program->id,
                'code' => 'G-KZ',
                'name_ru' => 'Группа',
                'course' => 1,
                'language' => 'kz',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('language');
    }

    public function test_groups_can_be_filtered_by_program(): void
    {
        $program = Program::factory()->create();
        Group::factory()->create(['program_id' => $program->id]);
        Group::factory()->create();

        $this->actingAs($this->userWithRole('admin'))
            ->getJson("/api/v1/groups?filter[program_id]={$program->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.program_id', $program->id);
    }

    public function test_groups_can_be_filtered_by_department_and_faculty(): void
    {
        $faculty = Faculty::factory()->create();
        $department = Department::factory()->create(['faculty_id' => $faculty->id]);
        $program = Program::factory()->create(['department_id' => $department->id]);
        $group = Group::factory()->create(['program_id' => $program->id]);

        Group::factory()->create();

        $this->actingAs($this->userWithRole('admin'))
            ->getJson('/api/v1/groups?filter[department_id]='.$department->id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $group->id);

        $this->actingAs($this->userWithRole('admin'))
            ->getJson('/api/v1/groups?filter[faculty_id]='.$faculty->id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $group->id);
    }

    public function test_admin_can_delete_a_group(): void
    {
        $group = Group::factory()->create([
            'code' => 'ПИ-21-1',
            'name_ru' => 'ПИ-21-1',
            'course' => 2,
        ]);

        $this->actingAs($this->userWithRole('admin'))
            ->deleteJson("/api/v1/groups/{$group->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('groups', ['id' => $group->id]);

        /** @var AuditLog $audit */
        $audit = AuditLog::query()
            ->where('action', 'group.deleted')
            ->where('entity_id', $group->id)
            ->firstOrFail();

        $this->assertSame($group->program_id, $audit->before['program_id']);
        $this->assertSame('ПИ-21-1', $audit->before['code']);
        $this->assertSame('ПИ-21-1', $audit->before['name_ru']);
        $this->assertSame(2, $audit->before['course']);
        $this->assertNull($audit->after);
    }

    public function test_group_with_users_cannot_be_deleted(): void
    {
        $group = Group::factory()->create();
        User::factory()->create(['group_id' => $group->id]);

        $this->actingAs($this->userWithRole('admin'))
            ->deleteJson("/api/v1/groups/{$group->id}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'reference_in_use');

        $this->assertDatabaseHas('groups', ['id' => $group->id]);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'group.deleted']);
    }

    public function test_group_can_be_deleted_after_users_are_unlinked(): void
    {
        $group = Group::factory()->create();
        $student = User::factory()->create(['group_id' => $group->id]);

        $student->forceFill(['group_id' => null])->save();

        $this->actingAs($this->userWithRole('admin'))
            ->deleteJson("/api/v1/groups/{$group->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('groups', ['id' => $group->id]);
    }
}
