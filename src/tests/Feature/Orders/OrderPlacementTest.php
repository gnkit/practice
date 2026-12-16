<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use App\Models\Department;
use App\Models\Faculty;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class OrderPlacementTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_staff_without_a_placement_cannot_create_an_order(): void
    {
        $staff = $this->userWithRole('department_staff');

        $this->actingAs($staff)
            ->postJson('/api/v1/orders', [
                'type' => 'direction',
                'academic_year' => '2025-2026',
                'title' => 'Приказ',
                'preamble' => 'БҰЙЫРАМЫН:',
                'signatory_label' => 'Ректор',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['faculty_id', 'department_id']);
    }

    public function test_scoped_staff_explicit_nulls_are_filled_from_placement(): void
    {
        $faculty = Faculty::factory()->create();
        $department = Department::factory()->create(['faculty_id' => $faculty->id]);
        $staff = $this->userWithRole('department_staff', [
            'faculty_id' => $faculty->id,
            'department_id' => $department->id,
        ]);

        $id = $this->actingAs($staff)
            ->postJson('/api/v1/orders', [
                'faculty_id' => null,
                'department_id' => null,
            ])
            ->assertCreated()
            ->assertJsonPath('data.faculty_id', $faculty->id)
            ->assertJsonPath('data.department_id', $department->id)
            ->json('data.id');

        $this->actingAs($staff)
            ->getJson("/api/v1/orders/{$id}")
            ->assertOk();
    }

    public function test_scoped_staff_cannot_clear_both_placement_fields_on_update(): void
    {
        $faculty = Faculty::factory()->create();
        $department = Department::factory()->create(['faculty_id' => $faculty->id]);
        $staff = $this->userWithRole('department_staff', [
            'faculty_id' => $faculty->id,
            'department_id' => $department->id,
        ]);

        $id = $this->actingAs($staff)
            ->postJson('/api/v1/orders', [])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($staff)
            ->patchJson("/api/v1/orders/{$id}", [
                'faculty_id' => null,
                'department_id' => null,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('faculty_id');

        $this->assertDatabaseHas('orders', [
            'id' => $id,
            'faculty_id' => $faculty->id,
            'department_id' => $department->id,
        ]);
    }

    public function test_dean_with_view_all_still_gets_own_faculty_on_a_new_order(): void
    {
        $faculty = Faculty::factory()->create();
        $dean = $this->userWithRole('dean', ['faculty_id' => $faculty->id]);
        $this->grantRolePermission($dean, ['orders.manage', 'reports.view_all']);

        $id = $this->actingAs($dean)
            ->postJson('/api/v1/orders', [
                'faculty_id' => null,
                'department_id' => null,
            ])
            ->assertCreated()
            ->assertJsonPath('data.faculty_id', $faculty->id)
            ->json('data.id');

        $this->actingAs($dean)
            ->getJson("/api/v1/orders/{$id}")
            ->assertOk();
    }

    public function test_admin_without_a_placement_can_create_an_order(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/orders', [])
            ->assertCreated()
            ->assertJsonPath('data.can_edit', true);
    }

    public function test_staff_with_placement_creates_an_order_in_scope(): void
    {
        $faculty = Faculty::factory()->create();
        $department = Department::factory()->create(['faculty_id' => $faculty->id]);

        $staff = $this->userWithRole('department_staff', [
            'faculty_id' => $faculty->id,
            'department_id' => $department->id,
        ]);

        $this->actingAs($staff)
            ->postJson('/api/v1/orders', [])
            ->assertCreated()
            ->assertJsonPath('data.can_edit', true);
    }

    public function test_staff_cannot_store_an_order_for_a_foreign_department(): void
    {
        $faculty = Faculty::factory()->create();
        $own = Department::factory()->create(['faculty_id' => $faculty->id]);
        $foreign = Department::factory()->create(['faculty_id' => $faculty->id]);

        $staff = $this->userWithRole('department_staff');
        $staff->forceFill([
            'faculty_id' => $faculty->id,
            'department_id' => $own->id,
        ])->save();

        $this->actingAs($staff)
            ->postJson('/api/v1/orders', [
                'type' => 'direction',
                'academic_year' => '2025-2026',
                'title' => 'Приказ',
                'preamble' => 'БҰЙЫРАМЫН:',
                'signatory_label' => 'Ректор',
                'faculty_id' => $faculty->id,
                'department_id' => $foreign->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('department_id');
    }

    public function test_faculty_must_match_the_chosen_department(): void
    {
        $ownFaculty = Faculty::factory()->create();
        $foreignFaculty = Faculty::factory()->create();
        $department = Department::factory()->create(['faculty_id' => $ownFaculty->id]);

        $staff = $this->userWithRole('department_staff');
        $staff->forceFill([
            'faculty_id' => $ownFaculty->id,
            'department_id' => $department->id,
        ])->save();

        $this->actingAs($staff)
            ->postJson('/api/v1/orders', [
                'type' => 'direction',
                'academic_year' => '2025-2026',
                'title' => 'Приказ',
                'preamble' => 'БҰЙЫРАМЫН:',
                'signatory_label' => 'Ректор',
                'faculty_id' => $foreignFaculty->id,
                'department_id' => $department->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('faculty_id');
    }
}
