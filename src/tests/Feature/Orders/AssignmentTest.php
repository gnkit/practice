<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use App\Models\Department;
use App\Models\Faculty;
use App\Models\Group;
use App\Models\Institution;
use App\Models\Order;
use App\Models\PracticeType;
use App\Models\Program;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class AssignmentTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    private Order $order;

    private PracticeType $practiceType;

    private Institution $institution;

    private User $student;

    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $this->order = Order::factory()->create();
        $this->practiceType = PracticeType::factory()->create();
        $this->institution = Institution::factory()->create();
        $this->student = $this->userWithRole('student');
        $this->teacher = $this->userWithRole('teacher');
        $this->teacher->forceFill(['last_name' => 'Иванов', 'first_name' => 'Иван'])->save();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'order_id' => $this->order->id,
            'student_id' => $this->student->id,
            'practice_type_id' => $this->practiceType->id,
            'course' => 2,
            'language' => 'ru',
            'starts_on' => '2026-09-01',
            'ends_on' => '2026-09-30',
            'place_name' => 'ТОО Ромашка',
            'institution_id' => $this->institution->id,
            'reviewers' => [
                ['user_id' => $this->teacher->id, 'label' => 'supervisor'],
            ],
        ], $overrides);
    }

    public function test_admin_creates_an_assignment_with_snapshots_and_reviewers(): void
    {
        $faculty = Faculty::factory()->create();
        $department = Department::factory()->create(['faculty_id' => $faculty->id]);
        $program = Program::factory()->create(['department_id' => $department->id, 'code' => '6B01501']);
        $group = Group::factory()->create(['program_id' => $program->id, 'code' => 'ПИ-21-1']);

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/assignments', $this->payload([
                'program_id' => $program->id,
                'group_id' => $group->id,
            ]))
            ->assertCreated()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.program_code', '6B01501')
            ->assertJsonPath('data.group_name', 'ПИ-21-1')
            ->assertJsonPath('data.submission_deadline', '2026-10-07')
            ->assertJsonPath('data.reviewers.0.label', 'supervisor')
            ->assertJsonPath('data.reviewers.0.reviewer_name', $this->teacher->fullName());
    }

    public function test_student_must_have_the_student_role(): void
    {
        $notAStudent = $this->userWithRole('teacher');

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/assignments', $this->payload(['student_id' => $notAStudent->id]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('student_id');
    }

    public function test_end_date_must_follow_start_date(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/assignments', $this->payload([
                'starts_on' => '2026-09-30',
                'ends_on' => '2026-09-01',
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('ends_on');
    }

    public function test_cancel_keeps_the_assignment(): void
    {
        $admin = $this->userWithRole('admin');

        $id = $this->actingAs($admin)
            ->postJson('/api/v1/assignments', $this->payload())
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($admin)
            ->deleteJson("/api/v1/assignments/{$id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertDatabaseHas('assignments', ['id' => $id, 'status' => 'cancelled']);
        $this->assertDatabaseMissing('assignments', ['id' => $id, 'status' => 'active']);
    }

    public function test_assignments_can_be_filtered_by_order_and_student(): void
    {
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)->postJson('/api/v1/assignments', $this->payload())->assertCreated();

        $this->actingAs($admin)
            ->getJson("/api/v1/assignments?filter[order_id]={$this->order->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($admin)
            ->getJson("/api/v1/assignments?filter[student_id]={$this->student->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_dean_cannot_create_assignments_but_can_read(): void
    {
        $dean = $this->userWithRole('dean');

        $this->actingAs($dean)
            ->postJson('/api/v1/assignments', $this->payload())
            ->assertForbidden();

        $this->actingAs($dean)->getJson('/api/v1/assignments')->assertOk();
    }

    public function test_student_cannot_read_assignments_of_others(): void
    {
        $this->actingAs($this->student)
            ->getJson('/api/v1/assignments')
            ->assertForbidden();
    }
}
