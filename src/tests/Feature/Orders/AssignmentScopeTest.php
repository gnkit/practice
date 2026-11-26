<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use App\Models\Assignment;
use App\Models\Institution;
use App\Models\Order;
use App\Models\User;
use App\Models\UserScope;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesReportData;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class AssignmentScopeTest extends TestCase
{
    use CreatesReportData;
    use CreatesUsers;
    use RefreshDatabase;

    private User $tutor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $this->tutor = $this->userWithRole('teacher');
    }

    private function assignment(User $student, ?Order $order = null): Assignment
    {
        return Assignment::factory()->create([
            'order_id' => ($order ?? Order::factory()->create())->id,
            'student_id' => $student->id,
            'institution_id' => Institution::factory()->create()->id,
            'tutor_id' => $this->tutor->id,
        ]);
    }

    public function test_dean_sees_only_own_faculty_assignments(): void
    {
        [$facultyA, $departmentA, , $groupA] = $this->academicUnit('Факультет А');
        [$facultyB, $departmentB, , $groupB] = $this->academicUnit('Факультет Б');

        $studentA = $this->reportStudent($facultyA, $departmentA, $groupA, 'Студент А');
        $studentB = $this->reportStudent($facultyB, $departmentB, $groupB, 'Студент Б');

        $assignmentA = $this->assignment($studentA);
        $this->assignment($studentB);

        $dean = $this->userWithRole('dean');
        UserScope::query()->create([
            'user_id' => $dean->id,
            'scope_type' => 'faculty',
            'scope_id' => $facultyA->id,
        ]);

        $this->actingAs($dean)
            ->getJson('/api/v1/assignments')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $assignmentA->id);
    }

    public function test_dean_cannot_view_assignment_from_another_faculty(): void
    {
        [$facultyA, $departmentA, , $groupA] = $this->academicUnit('Факультет А');
        [$facultyB, $departmentB, , $groupB] = $this->academicUnit('Факультет Б');

        $studentB = $this->reportStudent($facultyB, $departmentB, $groupB, 'Студент Б');

        $assignmentB = $this->assignment($studentB);

        $dean = $this->userWithRole('dean');
        UserScope::query()->create([
            'user_id' => $dean->id,
            'scope_type' => 'faculty',
            'scope_id' => $facultyA->id,
        ]);

        $this->actingAs($dean)
            ->getJson("/api/v1/assignments/{$assignmentB->id}")
            ->assertForbidden();
    }

    public function test_dean_without_scope_sees_an_empty_assignment_list(): void
    {
        [$facultyA, $departmentA, , $groupA] = $this->academicUnit('Факультет А');
        $studentA = $this->reportStudent($facultyA, $departmentA, $groupA, 'Студент А');

        $this->assignment($studentA);

        $this->actingAs($this->userWithRole('dean'))
            ->getJson('/api/v1/assignments')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_umo_and_ccibp_see_all_assignments(): void
    {
        [$facultyA, $departmentA, , $groupA] = $this->academicUnit('Факультет А');
        [$facultyB, $departmentB, , $groupB] = $this->academicUnit('Факультет Б');

        $studentA = $this->reportStudent($facultyA, $departmentA, $groupA, 'Студент А');
        $studentB = $this->reportStudent($facultyB, $departmentB, $groupB, 'Студент Б');

        $this->assignment($studentA);
        $this->assignment($studentB);

        foreach (['umo', 'ccibp'] as $role) {
            $this->actingAs($this->userWithRole($role))
                ->getJson('/api/v1/assignments')
                ->assertOk()
                ->assertJsonCount(2, 'data');
        }
    }

    public function test_students_and_teachers_still_cannot_read_assignments(): void
    {
        [$facultyA, $departmentA, , $groupA] = $this->academicUnit('Факультет А');
        $student = $this->reportStudent($facultyA, $departmentA, $groupA, 'Студент А');

        $this->assignment($student);

        $this->actingAs($student)
            ->getJson('/api/v1/assignments')
            ->assertForbidden();

        $this->actingAs($this->tutor)
            ->getJson('/api/v1/assignments')
            ->assertForbidden();
    }
}
