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
                'name_ru' => 'Производственная практика',
                'name_en' => 'Industrial practice',
            ])
            ->assertCreated()
            ->assertJsonPath('data.name_ru', 'Производственная практика');

        $this->actingAs($admin)
            ->getJson('/api/v1/practice-types?q=Производ')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_name_is_required(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/practice-types', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('name_ru');
    }

    public function test_dean_reads_but_does_not_manage(): void
    {
        PracticeType::factory()->create();
        $dean = $this->userWithRole('dean');

        $this->actingAs($dean)->getJson('/api/v1/practice-types')->assertOk();
        $this->actingAs($dean)
            ->postJson('/api/v1/practice-types', ['name_ru' => 'Новая'])
            ->assertForbidden();
    }

    public function test_students_cannot_read_practice_types(): void
    {
        $this->actingAs($this->userWithRole('student'))
            ->getJson('/api/v1/practice-types')
            ->assertForbidden();
    }

    public function test_admin_deletes_an_unused_practice_type(): void
    {
        $type = PracticeType::factory()->create();

        $this->actingAs($this->userWithRole('admin'))
            ->deleteJson("/api/v1/practice-types/{$type->id}")
            ->assertNoContent();

        $this->assertSoftDeleted('practice_types', ['id' => $type->id]);
    }

    public function test_institution_crud_and_delete_guard(): void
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
            ->assertStatus(409)
            ->assertJsonPath('code', 'reference_in_use');
    }
}
