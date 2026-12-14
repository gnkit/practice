<?php

declare(strict_types=1);

namespace Tests\Feature\Reference;

use App\Models\AuditLog;
use App\Models\Order;
use App\Models\PracticeType;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class PracticeTypeCrudTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_admin_lists_and_searches_types_with_pagination(): void
    {
        PracticeType::query()->create(['code' => 'study', 'name_ru' => 'Учебная']);
        PracticeType::query()->create(['code' => 'diploma', 'name_ru' => 'Дипломная', 'name_kk' => 'Дипломалды']);

        $this->actingAs($this->userWithRole('admin'))
            ->getJson('/api/v1/practice-types?per_page=1&q='.urlencode('Диплом'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.code', 'diploma')
            ->assertJsonPath('meta.total', 1);
    }

    public function test_types_can_be_sorted(): void
    {
        PracticeType::query()->create(['code' => 'study', 'name_ru' => 'Учебная']);
        PracticeType::query()->create(['code' => 'diploma', 'name_ru' => 'Дипломная']);

        $admin = $this->actingAs($this->userWithRole('admin'));

        $admin->getJson('/api/v1/practice-types?sort=code')
            ->assertOk()
            ->assertJsonPath('data.0.code', 'diploma');
        $admin->getJson('/api/v1/practice-types?sort=-code')
            ->assertOk()
            ->assertJsonPath('data.0.code', 'study');
    }

    public function test_optional_name_can_be_cleared(): void
    {
        $type = PracticeType::query()->create([
            'code' => 'study',
            'name_ru' => 'Учебная',
            'name_kk' => 'Оқу',
        ]);

        $this->actingAs($this->userWithRole('admin'))
            ->patchJson("/api/v1/practice-types/{$type->id}", ['name_kk' => null])
            ->assertOk()
            ->assertJsonPath('data.name_kk', null);

        $this->assertDatabaseHas('practice_types', ['id' => $type->id, 'name_kk' => null]);
    }

    public function test_admin_can_create_a_type(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/practice-types', [
                'code' => 'study',
                'name_ru' => 'Учебная',
                'name_kk' => 'Оқу',
            ])
            ->assertCreated()
            ->assertJsonPath('data.code', 'study')
            ->assertJsonPath('data.name', 'Учебная');

        $this->assertDatabaseHas('practice_types', ['code' => 'study', 'name_ru' => 'Учебная']);
    }

    public function test_code_and_name_validation(): void
    {
        $admin = $this->actingAs($this->userWithRole('admin'));

        $admin->postJson('/api/v1/practice-types', ['code' => 'Bad Code', 'name_ru' => 'Учебная'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('code');

        PracticeType::query()->create(['code' => 'study', 'name_ru' => 'Учебная']);

        $admin->postJson('/api/v1/practice-types', ['code' => 'production', 'name_ru' => 'Учебная'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name_ru');

        $admin->postJson('/api/v1/practice-types', ['code' => 'study', 'name_ru' => 'Производственная'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('code');
    }

    public function test_admin_can_update_a_type_and_keep_its_own_unique_values(): void
    {
        $type = PracticeType::query()->create(['code' => 'study', 'name_ru' => 'Учебная']);

        $this->actingAs($this->userWithRole('admin'))
            ->patchJson("/api/v1/practice-types/{$type->id}", [
                'code' => 'study',
                'name_ru' => 'Учебная',
                'name_en' => 'Study',
            ])
            ->assertOk()
            ->assertJsonPath('data.name_en', 'Study');

        $this->assertDatabaseHas('practice_types', ['id' => $type->id, 'name_en' => 'Study']);
    }

    public function test_admin_can_delete_an_unused_type(): void
    {
        $type = PracticeType::query()->create(['code' => 'study', 'name_ru' => 'Учебная']);

        $this->actingAs($this->userWithRole('admin'))
            ->deleteJson("/api/v1/practice-types/{$type->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('practice_types', ['id' => $type->id]);

        /** @var AuditLog $audit */
        $audit = AuditLog::query()
            ->where('action', 'practice_type.deleted')
            ->where('entity_id', $type->id)
            ->firstOrFail();

        $this->assertSame('study', $audit->before['code']);
        $this->assertNull($audit->after);
    }

    public function test_type_used_in_orders_cannot_be_deleted(): void
    {
        $type = PracticeType::query()->create(['code' => 'study', 'name_ru' => 'Учебная']);
        Order::factory()->create(['practice_type_id' => $type->id]);

        $this->actingAs($this->userWithRole('admin'))
            ->deleteJson("/api/v1/practice-types/{$type->id}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'reference_in_use');

        $this->assertDatabaseHas('practice_types', ['id' => $type->id]);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'practice_type.deleted']);
    }

    public function test_read_only_and_non_reader_roles_cannot_write(): void
    {
        $type = PracticeType::query()->create(['code' => 'study', 'name_ru' => 'Учебная']);
        $payload = ['code' => 'production', 'name_ru' => 'Производственная'];

        $dean = $this->actingAs($this->userWithRole('dean'));
        $dean->getJson('/api/v1/practice-types')->assertOk();
        $dean->postJson('/api/v1/practice-types', $payload)->assertForbidden();
        $dean->patchJson("/api/v1/practice-types/{$type->id}", $payload)->assertForbidden();
        $dean->deleteJson("/api/v1/practice-types/{$type->id}")->assertForbidden();

        $student = $this->actingAs($this->userWithRole('student'));
        $student->getJson('/api/v1/practice-types')->assertForbidden();
        $student->postJson('/api/v1/practice-types', $payload)->assertForbidden();
    }
}
