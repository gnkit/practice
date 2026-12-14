<?php

declare(strict_types=1);

namespace Tests\Feature\Reference;

use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\Order;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class AcademicYearCrudTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_admin_lists_years_newest_first_with_pagination(): void
    {
        AcademicYear::query()->create(['year' => '2024-2025', 'starts_on' => '2024-09-01', 'ends_on' => '2025-08-31']);
        AcademicYear::query()->create(['year' => '2025-2026', 'starts_on' => '2025-09-01', 'ends_on' => '2026-08-31']);

        $this->actingAs($this->userWithRole('admin'))
            ->getJson('/api/v1/academic-years?per_page=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.year', '2025-2026')
            ->assertJsonPath('data.0.name', '2025-2026')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.last_page', 2);
    }

    public function test_years_can_be_searched(): void
    {
        AcademicYear::query()->create(['year' => '2024-2025', 'starts_on' => '2024-09-01', 'ends_on' => '2025-08-31']);
        AcademicYear::query()->create(['year' => '2025-2026', 'starts_on' => '2025-09-01', 'ends_on' => '2026-08-31']);

        $this->actingAs($this->userWithRole('admin'))
            ->getJson('/api/v1/academic-years?q=2024')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.year', '2024-2025');
    }

    public function test_admin_can_create_a_year(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/academic-years', [
                'year' => '2026-2027',
                'starts_on' => '2026-09-01',
                'ends_on' => '2027-08-31',
            ])
            ->assertCreated()
            ->assertJsonPath('data.year', '2026-2027')
            ->assertJsonPath('data.starts_on', '2026-09-01');

        $this->assertDatabaseHas('academic_years', ['year' => '2026-2027']);
    }

    public function test_year_format_and_uniqueness_are_validated(): void
    {
        $admin = $this->actingAs($this->userWithRole('admin'));

        $admin->postJson('/api/v1/academic-years', [
            'year' => '2026/2027',
            'starts_on' => '2026-09-01',
            'ends_on' => '2027-08-31',
        ])->assertUnprocessable()->assertJsonValidationErrors('year');

        AcademicYear::query()->create(['year' => '2026-2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-08-31']);

        $admin->postJson('/api/v1/academic-years', [
            'year' => '2026-2027',
            'starts_on' => '2026-09-01',
            'ends_on' => '2027-08-31',
        ])->assertUnprocessable()->assertJsonValidationErrors('year');
    }

    public function test_end_date_must_follow_start_date(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/academic-years', [
                'year' => '2026-2027',
                'starts_on' => '2027-08-31',
                'ends_on' => '2026-09-01',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ends_on');
    }

    public function test_years_can_be_sorted(): void
    {
        AcademicYear::query()->create(['year' => '2024-2025', 'starts_on' => '2024-09-01', 'ends_on' => '2025-08-31']);
        AcademicYear::query()->create(['year' => '2025-2026', 'starts_on' => '2025-09-01', 'ends_on' => '2026-08-31']);

        $admin = $this->actingAs($this->userWithRole('admin'));

        $admin->getJson('/api/v1/academic-years?sort=year')
            ->assertOk()
            ->assertJsonPath('data.0.year', '2024-2025');
        $admin->getJson('/api/v1/academic-years?sort=-year')
            ->assertOk()
            ->assertJsonPath('data.0.year', '2025-2026');
    }

    public function test_end_date_can_be_patched_without_the_start_date(): void
    {
        $year = AcademicYear::query()->create(['year' => '2026-2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-08-31']);

        $this->actingAs($this->userWithRole('admin'))
            ->patchJson("/api/v1/academic-years/{$year->id}", ['ends_on' => '2027-07-31'])
            ->assertOk()
            ->assertJsonPath('data.ends_on', '2027-07-31');

        $this->assertDatabaseHas('academic_years', ['id' => $year->id, 'ends_on' => '2027-07-31']);
    }

    public function test_partial_start_patch_cannot_invert_the_stored_range(): void
    {
        $year = AcademicYear::query()->create(['year' => '2026-2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-08-31']);

        $this->actingAs($this->userWithRole('admin'))
            ->patchJson("/api/v1/academic-years/{$year->id}", ['starts_on' => '2028-01-01'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('starts_on');
    }

    public function test_partial_end_patch_cannot_invert_the_stored_range(): void
    {
        $year = AcademicYear::query()->create(['year' => '2026-2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-08-31']);

        $this->actingAs($this->userWithRole('admin'))
            ->patchJson("/api/v1/academic-years/{$year->id}", ['ends_on' => '2026-01-01'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ends_on');
    }

    public function test_a_full_patch_moves_the_whole_range_past_the_stored_end(): void
    {
        $year = AcademicYear::query()->create(['year' => '2026-2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-08-31']);

        $this->actingAs($this->userWithRole('admin'))
            ->patchJson("/api/v1/academic-years/{$year->id}", [
                'starts_on' => '2028-09-01',
                'ends_on' => '2029-08-31',
            ])
            ->assertOk()
            ->assertJsonPath('data.starts_on', '2028-09-01');
    }

    public function test_admin_can_update_a_year(): void
    {
        $year = AcademicYear::query()->create(['year' => '2026-2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-08-31']);

        $this->actingAs($this->userWithRole('admin'))
            ->patchJson("/api/v1/academic-years/{$year->id}", [
                'year' => '2026-2027',
                'starts_on' => '2026-10-01',
                'ends_on' => '2027-08-31',
            ])
            ->assertOk()
            ->assertJsonPath('data.starts_on', '2026-10-01');

        $this->assertDatabaseHas('academic_years', ['id' => $year->id, 'starts_on' => '2026-10-01']);
    }

    public function test_admin_can_delete_an_unused_year(): void
    {
        $year = AcademicYear::query()->create(['year' => '2026-2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-08-31']);

        $this->actingAs($this->userWithRole('admin'))
            ->deleteJson("/api/v1/academic-years/{$year->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('academic_years', ['id' => $year->id]);

        /** @var AuditLog $audit */
        $audit = AuditLog::query()
            ->where('action', 'academic_year.deleted')
            ->where('entity_id', $year->id)
            ->firstOrFail();

        $this->assertSame('2026-2027', $audit->before['year']);
        $this->assertNull($audit->after);
    }

    public function test_year_used_in_orders_cannot_be_deleted(): void
    {
        $year = AcademicYear::query()->create(['year' => '2025-2026', 'starts_on' => '2025-09-01', 'ends_on' => '2026-08-31']);
        Order::factory()->create(['academic_year' => '2025-2026']);

        $this->actingAs($this->userWithRole('admin'))
            ->deleteJson("/api/v1/academic-years/{$year->id}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'reference_in_use');

        $this->assertDatabaseHas('academic_years', ['id' => $year->id]);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'academic_year.deleted']);
    }

    public function test_read_only_and_non_reader_roles_cannot_write(): void
    {
        $year = AcademicYear::query()->create(['year' => '2026-2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-08-31']);
        $payload = ['year' => '2027-2028', 'starts_on' => '2027-09-01', 'ends_on' => '2028-08-31'];

        $dean = $this->actingAs($this->userWithRole('dean'));
        $dean->getJson('/api/v1/academic-years')->assertOk();
        $dean->postJson('/api/v1/academic-years', $payload)->assertForbidden();
        $dean->patchJson("/api/v1/academic-years/{$year->id}", $payload)->assertForbidden();
        $dean->deleteJson("/api/v1/academic-years/{$year->id}")->assertForbidden();

        $student = $this->actingAs($this->userWithRole('student'));
        $student->getJson('/api/v1/academic-years')->assertForbidden();
        $student->postJson('/api/v1/academic-years', $payload)->assertForbidden();
    }
}
