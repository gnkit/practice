<?php

declare(strict_types=1);

namespace Tests\Feature\Reference;

use App\Models\AcademicYear;
use App\Models\PracticeType;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class OrderReferenceListsTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_admin_reads_academic_years_newest_first(): void
    {
        AcademicYear::query()->create(['year' => '2024-2025', 'starts_on' => '2024-09-01', 'ends_on' => '2025-08-31']);
        AcademicYear::query()->create(['year' => '2025-2026', 'starts_on' => '2025-09-01', 'ends_on' => '2026-08-31']);

        $this->actingAs($this->userWithRole('admin'))
            ->getJson('/api/v1/academic-years')
            ->assertOk()
            ->assertJsonPath('data.0.year', '2025-2026')
            ->assertJsonPath('data.1.year', '2024-2025')
            ->assertJsonPath('meta.total', 2);
    }

    public function test_practice_types_are_searchable(): void
    {
        PracticeType::query()->create(['code' => 'study', 'name_ru' => 'Учебная', 'name_kk' => 'Оқу']);
        PracticeType::query()->create(['code' => 'diploma', 'name_ru' => 'Дипломная', 'name_kk' => 'Дипломалды']);

        $this->actingAs($this->userWithRole('admin'))
            ->getJson('/api/v1/practice-types?q=Диплом')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.code', 'diploma')
            ->assertJsonPath('data.0.name', 'Дипломная');
    }

    public function test_student_cannot_read_the_order_reference_lists(): void
    {
        $student = $this->userWithRole('student');

        $this->actingAs($student)->getJson('/api/v1/academic-years')->assertForbidden();
        $this->actingAs($student)->getJson('/api/v1/practice-types')->assertForbidden();
    }

    public function test_order_stores_the_practice_type_and_exposes_it(): void
    {
        $type = PracticeType::query()->create([
            'code' => 'study',
            'name_ru' => 'Учебная',
            'name_kk' => 'Оқу',
        ]);

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/orders', [
                'type' => 'direction',
                'practice_type_id' => $type->id,
                'academic_year' => '2025-2026',
                'title' => 'Приказ',
                'preamble' => 'БҰЙЫРАМЫН:',
                'signatory_label' => 'Ректор',
            ])
            ->assertCreated()
            ->assertJsonPath('data.practice_type_id', $type->id)
            ->assertJsonPath('data.practice_type.name', 'Учебная');
    }

    public function test_unknown_practice_type_is_rejected(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/orders', [
                'type' => 'direction',
                'practice_type_id' => 9999,
                'academic_year' => '2025-2026',
                'title' => 'Приказ',
                'preamble' => 'БҰЙЫРАМЫН:',
                'signatory_label' => 'Ректор',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('practice_type_id');
    }
}
