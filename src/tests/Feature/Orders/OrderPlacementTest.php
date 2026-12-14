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
            ->assertForbidden();
    }

    public function test_admin_without_a_placement_can_create_an_order(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/orders', ['number' => 'ADM-1'])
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
            ->postJson('/api/v1/orders', ['number' => 'SCOPE-1'])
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
