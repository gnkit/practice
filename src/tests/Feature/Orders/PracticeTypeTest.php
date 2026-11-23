<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use App\Models\Assignment;
use App\Models\Institution;
use App\Models\PracticeType;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class PracticeTypeTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_admin_creates_and_lists_practice_types(): void
    {
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->postJson('/api/v1/practice-types', [
                'code' => 'PROD',
                'name_ru' => 'Производственная практика',
                'name_en' => 'Industrial practice',
            ])
            ->assertCreated()
            ->assertJsonPath('data.code', 'PROD')
            ->assertJsonPath('data.is_active', true);

        $this->actingAs($admin)
            ->getJson('/api/v1/practice-types?q=Производ')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_code_must_be_unique(): void
    {
        PracticeType::factory()->create(['code' => 'PROD']);

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/practice-types', ['code' => 'PROD', 'name_ru' => 'Дубль'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('code');
    }

    public function test_type_used_by_assignments_cannot_be_deleted(): void
    {
        $type = PracticeType::factory()->create();
        Assignment::factory()->create(['practice_type_id' => $type->id]);

        $this->actingAs($this->userWithRole('admin'))
            ->deleteJson("/api/v1/practice-types/{$type->id}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'reference_in_use');
    }

    public function test_dean_cannot_manage_practice_types(): void
    {
        $dean = $this->userWithRole('dean');

        $this->actingAs($dean)->getJson('/api/v1/practice-types')->assertOk();
        $this->actingAs($dean)
            ->postJson('/api/v1/practice-types', ['code' => 'X', 'name_ru' => 'X'])
            ->assertForbidden();
    }

    public function test_students_cannot_read_practice_types(): void
    {
        $this->actingAs($this->userWithRole('student'))
            ->getJson('/api/v1/practice-types')
            ->assertForbidden();
    }

    public function test_institutions_crud_and_delete_guard(): void
    {
        $admin = $this->userWithRole('admin');

        $institution = Institution::factory()->create(['name' => 'ТОО Ромашка', 'bin' => '123456789012']);

        $this->actingAs($admin)
            ->getJson('/api/v1/institutions?q=Ромашка')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        Assignment::factory()->create(['institution_id' => $institution->id]);

        $this->actingAs($admin)
            ->deleteJson("/api/v1/institutions/{$institution->id}")
            ->assertStatus(409);
    }
}
