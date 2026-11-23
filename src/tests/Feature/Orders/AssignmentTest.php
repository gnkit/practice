<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use App\Models\Assignment;
use App\Models\Institution;
use App\Models\Order;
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

    private Institution $institution;

    private User $student;

    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $this->order = Order::factory()->create();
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
            'institution_id' => $this->institution->id,
            'reviewers' => [$this->teacher->id],
        ], $overrides);
    }

    public function test_admin_creates_an_assignment_with_reviewers(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/assignments', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.order.number', $this->order->number)
            ->assertJsonPath('data.institution.name', $this->institution->name)
            ->assertJsonPath('data.student.iin', $this->student->iin)
            ->assertJsonPath('data.reviewers.0.user.full_name', 'Иванов Иван');
    }

    public function test_student_must_have_the_student_role(): void
    {
        $notAStudent = $this->userWithRole('teacher');

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/assignments', $this->payload(['student_id' => $notAStudent->id]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('student_id');
    }

    public function test_order_and_institution_are_required(): void
    {
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->postJson('/api/v1/assignments', ['student_id' => $this->student->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['order_id', 'institution_id']);
    }

    public function test_assignments_can_be_filtered(): void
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

    public function test_cancel_requires_a_reason(): void
    {
        $admin = $this->userWithRole('admin');

        $id = $this->actingAs($admin)
            ->postJson('/api/v1/assignments', $this->payload())
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($admin)
            ->postJson("/api/v1/assignments/{$id}/cancel", [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('reason');
    }

    public function test_cancel_soft_deletes_and_audits(): void
    {
        $admin = $this->userWithRole('admin');

        $id = $this->actingAs($admin)
            ->postJson('/api/v1/assignments', $this->payload())
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($admin)
            ->postJson("/api/v1/assignments/{$id}/cancel", [
                'reason' => 'Студент отказался от практики',
            ])
            ->assertNoContent();

        $this->assertSoftDeleted('assignments', ['id' => $id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'assignment.cancelled']);

        $this->actingAs($admin)->getJson('/api/v1/assignments')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_reviewers_can_be_replaced(): void
    {
        $admin = $this->userWithRole('admin');
        $other = $this->userWithRole('teacher');

        $id = $this->actingAs($admin)
            ->postJson('/api/v1/assignments', $this->payload())
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($admin)
            ->patchJson("/api/v1/assignments/{$id}", ['reviewers' => [$other->id]])
            ->assertOk()
            ->assertJsonCount(1, 'data.reviewers')
            ->assertJsonPath('data.reviewers.0.user_id', $other->id);
    }

    public function test_dean_cannot_create_assignments_but_can_read(): void
    {
        $dean = $this->userWithRole('dean');

        $this->actingAs($dean)
            ->postJson('/api/v1/assignments', $this->payload())
            ->assertForbidden();

        $this->actingAs($dean)->getJson('/api/v1/assignments')->assertOk();
    }

    public function test_students_cannot_read_assignments(): void
    {
        $this->actingAs($this->student)
            ->getJson('/api/v1/assignments')
            ->assertForbidden();
    }

    public function test_umo_can_create_assignments(): void
    {
        $this->actingAs($this->userWithRole('umo'))
            ->postJson('/api/v1/assignments', $this->payload())
            ->assertCreated();
    }

    public function test_cancelled_assignment_is_not_listed_for_the_order(): void
    {
        $admin = $this->userWithRole('admin');

        $assignment = Assignment::factory()->create([
            'order_id' => $this->order->id,
            'institution_id' => $this->institution->id,
        ]);

        $this->actingAs($admin)
            ->postJson("/api/v1/assignments/{$assignment->id}/cancel", ['reason' => 'Ошибка создания'])
            ->assertNoContent();

        $this->actingAs($admin)
            ->getJson("/api/v1/assignments?filter[order_id]={$this->order->id}")
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }
}
