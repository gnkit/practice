<?php

declare(strict_types=1);

namespace Tests\Feature\Reference;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class FacultyTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_admin_can_list_faculties(): void
    {
        Faculty::factory()->count(3)->create();

        $this->actingAs($this->userWithRole('admin'))
            ->getJson('/api/v1/faculties')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('meta.per_page', 20);
    }

    public function test_faculties_are_paginated(): void
    {
        Faculty::factory()->count(3)->create();

        $this->actingAs($this->userWithRole('admin'))
            ->getJson('/api/v1/faculties?per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.last_page', 2);
    }

    public function test_faculties_can_be_searched(): void
    {
        Faculty::factory()->create(['name_ru' => 'Информационные технологии']);
        Faculty::factory()->create(['name_ru' => 'Экономика']);

        $response = $this->actingAs($this->userWithRole('admin'))
            ->getJson('/api/v1/faculties?q='.urlencode('Эконом'))
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->assertSame('Экономика', $response->json('data.0.name_ru'));
    }

    public function test_faculties_can_be_sorted_descending(): void
    {
        Faculty::factory()->create(['name_ru' => 'Альфа']);
        Faculty::factory()->create(['name_ru' => 'Бета']);

        $response = $this->actingAs($this->userWithRole('admin'))
            ->getJson('/api/v1/faculties?sort=-name_ru')
            ->assertOk();

        $this->assertSame('Бета', $response->json('data.0.name_ru'));
    }

    public function test_unknown_sort_column_falls_back_to_default(): void
    {
        Faculty::factory()->create(['name_ru' => 'Альфа']);

        $this->actingAs($this->userWithRole('admin'))
            ->getJson('/api/v1/faculties?sort=-unknown_column')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_admin_can_create_a_faculty(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->withHeader('Accept-Language', 'en')
            ->postJson('/api/v1/faculties', [
                'name_ru' => 'Факультет информационных технологий',
                'name_en' => 'Faculty of IT',
            ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Faculty of IT')
            ->assertJsonPath('data.name_ru', 'Факультет информационных технологий');

        $this->assertDatabaseHas('faculties', ['name_ru' => 'Факультет информационных технологий']);
    }

    public function test_admin_can_create_a_faculty_with_a_kazakh_name(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->withHeader('Accept-Language', 'kk')
            ->postJson('/api/v1/faculties', [
                'name_ru' => 'Факультет информатики',
                'name_kk' => 'Информатика факультеті',
            ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Информатика факультеті')
            ->assertJsonPath('data.name_kk', 'Информатика факультеті');

        $this->assertDatabaseHas('faculties', ['name_kk' => 'Информатика факультеті']);
    }

    public function test_name_falls_back_to_russian(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/faculties', ['name_ru' => 'Экономика'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Экономика');
    }

    public function test_name_ru_is_required(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/faculties', ['name_en' => 'Only english'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('name_ru');
    }

    public function test_name_ru_must_be_unique(): void
    {
        Faculty::factory()->create(['name_ru' => 'Экономика']);

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/faculties', ['name_ru' => 'Экономика'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('name_ru');
    }

    public function test_admin_can_update_a_faculty(): void
    {
        $faculty = Faculty::factory()->create(['name_ru' => 'Старое']);

        $this->actingAs($this->userWithRole('admin'))
            ->patchJson("/api/v1/faculties/{$faculty->id}", ['name_ru' => 'Новое'])
            ->assertOk()
            ->assertJsonPath('data.name_ru', 'Новое');
    }

    public function test_update_keeps_own_name_valid(): void
    {
        $faculty = Faculty::factory()->create(['name_ru' => 'Экономика']);

        $this->actingAs($this->userWithRole('admin'))
            ->patchJson("/api/v1/faculties/{$faculty->id}", [
                'name_ru' => 'Экономика',
                'name_en' => 'Economics',
            ])
            ->assertOk()
            ->assertJsonPath('data.name_en', 'Economics');
    }

    public function test_admin_can_delete_an_empty_faculty(): void
    {
        $faculty = Faculty::factory()->create([
            'name_ru' => 'Экономика',
            'name_kk' => 'Экономика',
            'name_en' => 'Economics',
        ]);

        $this->actingAs($this->userWithRole('admin'))
            ->deleteJson("/api/v1/faculties/{$faculty->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('faculties', ['id' => $faculty->id]);

        /** @var AuditLog $audit */
        $audit = AuditLog::query()
            ->where('action', 'faculty.deleted')
            ->where('entity_id', $faculty->id)
            ->firstOrFail();

        $this->assertSame('Экономика', $audit->before['name_ru']);
        $this->assertSame('Экономика', $audit->before['name_kk']);
        $this->assertSame('Economics', $audit->before['name_en']);
        $this->assertNull($audit->after);
    }

    public function test_faculty_with_users_cannot_be_deleted(): void
    {
        $faculty = Faculty::factory()->create();
        User::factory()->create(['faculty_id' => $faculty->id]);

        $this->actingAs($this->userWithRole('admin'))
            ->deleteJson("/api/v1/faculties/{$faculty->id}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'reference_in_use');

        $this->assertDatabaseHas('faculties', ['id' => $faculty->id]);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'faculty.deleted']);
    }

    public function test_foreign_key_blocks_direct_delete_of_a_faculty_with_users(): void
    {
        $faculty = Faculty::factory()->create();
        User::factory()->create(['faculty_id' => $faculty->id]);

        $this->expectException(QueryException::class);

        DB::table('faculties')->where('id', $faculty->id)->delete();
    }

    public function test_faculty_with_departments_cannot_be_deleted(): void
    {
        $faculty = Faculty::factory()->create();
        Department::factory()->create(['faculty_id' => $faculty->id]);

        $this->actingAs($this->userWithRole('admin'))
            ->deleteJson("/api/v1/faculties/{$faculty->id}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'reference_in_use');

        $this->assertDatabaseHas('faculties', ['id' => $faculty->id]);
    }

    public function test_deleted_faculty_returns_not_found(): void
    {
        $faculty = Faculty::factory()->create();

        $this->actingAs($this->userWithRole('admin'))
            ->deleteJson("/api/v1/faculties/{$faculty->id}")
            ->assertNoContent();

        $this->actingAs($this->userWithRole('admin'))
            ->deleteJson("/api/v1/faculties/{$faculty->id}")
            ->assertNotFound();
    }
}
