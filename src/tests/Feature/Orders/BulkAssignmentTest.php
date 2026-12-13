<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use App\Models\Assignment;
use App\Models\Diary;
use App\Models\Faculty;
use App\Models\Institution;
use App\Models\Order;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class BulkAssignmentTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    private Order $order;

    private Institution $institution;

    private User $tutor;

    /** @var list<User> */
    private array $students;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $this->order = Order::factory()->create();
        $this->institution = Institution::factory()->create();
        $this->tutor = $this->userWithRole('teacher');
        $this->students = [$this->userWithRole('student'), $this->userWithRole('student')];
    }

    /**
     * @param  list<User>  $students
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $students, array $overrides = []): array
    {
        return array_merge([
            'order_id' => $this->order->id,
            'institution_id' => $this->institution->id,
            'tutor_id' => $this->tutor->id,
            'starts_on' => '2026-01-19',
            'ends_on' => '2026-02-01',
            'student_ids' => array_map(static fn (User $student): int => $student->id, $students),
        ], $overrides);
    }

    public function test_preview_reports_without_writing(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/assignments/bulk/preview', $this->payload($this->students))
            ->assertOk()
            ->assertJsonPath('data.summary.create', 2)
            ->assertJsonPath('data.summary.weeks', 2)
            ->assertJsonPath('data.students.0.status', 'create');

        $this->assertDatabaseCount('assignments', 0);
        $this->assertDatabaseCount('diaries', 0);
    }

    public function test_bulk_create_builds_assignments_diaries_and_weeks(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/assignments/bulk', $this->payload($this->students))
            ->assertCreated()
            ->assertJsonPath('data.summary.create', 2)
            ->assertJsonCount(2, 'data.created');

        $this->assertDatabaseCount('assignments', 2);
        $this->assertDatabaseCount('diaries', 2);
        $this->assertDatabaseCount('diary_weeks', 4);
        $this->assertDatabaseHas('diary_reviewers', [
            'user_id' => $this->tutor->id,
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'assignment.created']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'diary.created']);
    }

    public function test_weeks_count_follows_the_period(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/assignments/bulk/preview', $this->payload([$this->students[0]], [
                'ends_on' => '2026-02-02',
            ]))
            ->assertOk()
            ->assertJsonPath('data.students.0.weeks', 3);
    }

    public function test_second_run_skips_already_assigned_students(): void
    {
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->postJson('/api/v1/assignments/bulk', $this->payload($this->students))
            ->assertCreated();

        $this->actingAs($admin)
            ->postJson('/api/v1/assignments/bulk/preview', $this->payload($this->students))
            ->assertOk()
            ->assertJsonPath('data.summary.create', 0)
            ->assertJsonPath('data.summary.skip', 2)
            ->assertJsonPath('data.students.0.reason', 'already_assigned');
    }

    public function test_teacher_in_student_ids_is_skipped(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/assignments/bulk/preview', $this->payload([$this->students[0], $this->tutor]))
            ->assertOk()
            ->assertJsonPath('data.students.1.status', 'skip')
            ->assertJsonPath('data.students.1.reason', 'not_a_student')
            ->assertJsonPath('data.students.1.student', null)
            ->assertJsonPath('data.students.1.student_id', $this->tutor->id);
    }

    public function test_pending_student_is_skipped(): void
    {
        $this->students[0]->forceFill(['status' => 'pending'])->save();

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/assignments/bulk/preview', $this->payload([$this->students[0]]))
            ->assertOk()
            ->assertJsonPath('data.students.0.status', 'skip')
            ->assertJsonPath('data.students.0.reason', 'inactive_student')
            ->assertJsonPath('data.students.0.student', null)
            ->assertJsonPath('data.students.0.student_id', $this->students[0]->id);
    }

    public function test_out_of_scope_student_payload_is_hidden(): void
    {
        $ownFaculty = Faculty::factory()->create();
        $foreignFaculty = Faculty::factory()->create();

        $foreignStudent = $this->userWithRole('student', [
            'faculty_id' => $foreignFaculty->id,
        ]);

        $dean = $this->userWithRole('dean', [
            'faculty_id' => $ownFaculty->id,
        ]);

        $this->order->update(['faculty_id' => $ownFaculty->id]);

        $this->actingAs($dean)
            ->postJson('/api/v1/assignments/bulk/preview', $this->payload([$foreignStudent]))
            ->assertOk()
            ->assertJsonPath('data.students.0.status', 'skip')
            ->assertJsonPath('data.students.0.reason', 'out_of_scope')
            ->assertJsonPath('data.students.0.student', null)
            ->assertJsonPath('data.students.0.student_id', $foreignStudent->id);
    }

    public function test_in_scope_student_payload_is_kept(): void
    {
        $student = $this->students[0];

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/assignments/bulk/preview', $this->payload([$student]))
            ->assertOk()
            ->assertJsonPath('data.students.0.status', 'create')
            ->assertJsonPath('data.students.0.student_id', $student->id)
            ->assertJsonPath('data.students.0.student.id', $student->id)
            ->assertJsonPath('data.students.0.student.full_name', $student->full_name)
            ->assertJsonPath('data.students.0.student.iin', $student->iin);
    }

    public function test_overlap_in_the_same_institution_is_a_warning(): void
    {
        $student = $this->students[0];
        $this->existingDiary($student, $this->institution, '2026-01-01', '2026-02-10');

        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->postJson('/api/v1/assignments/bulk/preview', $this->payload([$student]))
            ->assertOk()
            ->assertJsonPath('data.students.0.status', 'warning')
            ->assertJsonPath('data.students.0.reason', 'overlap_same_institution');

        $this->actingAs($admin)
            ->postJson('/api/v1/assignments/bulk', $this->payload([$student]))
            ->assertCreated()
            ->assertJsonPath('data.summary.create', 1)
            ->assertJsonPath('data.summary.warning', 1);
    }

    public function test_overlap_in_another_institution_is_a_warning(): void
    {
        $student = $this->students[0];
        $this->existingDiary($student, Institution::factory()->create(), '2026-01-01', '2026-02-10');

        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->postJson('/api/v1/assignments/bulk/preview', $this->payload([$student]))
            ->assertOk()
            ->assertJsonPath('data.students.0.status', 'warning')
            ->assertJsonPath('data.students.0.reason', 'overlap_other_institution');

        $this->actingAs($admin)
            ->postJson('/api/v1/assignments/bulk', $this->payload([$student]))
            ->assertCreated()
            ->assertJsonPath('data.summary.create', 1)
            ->assertJsonPath('data.summary.warning', 1);
    }

    public function test_tutor_must_be_a_teacher(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/assignments/bulk/preview', $this->payload($this->students, [
                'tutor_id' => $this->students[0]->id,
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('tutor_id');
    }

    public function test_period_and_students_are_required(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/assignments/bulk/preview', [
                'order_id' => $this->order->id,
                'institution_id' => $this->institution->id,
                'tutor_id' => $this->tutor->id,
                'starts_on' => '2026-02-01',
                'ends_on' => '2026-01-01',
                'student_ids' => [],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ends_on', 'student_ids']);
    }

    public function test_dean_without_placement_and_student_cannot_create_assignments(): void
    {
        $this->actingAs($this->userWithRole('dean'))
            ->postJson('/api/v1/assignments/bulk', $this->payload($this->students))
            ->assertForbidden();

        $this->actingAs($this->userWithRole('student'))
            ->postJson('/api/v1/assignments/bulk', $this->payload($this->students))
            ->assertForbidden();
    }

    public function test_admin_can_create_assignments(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/assignments/bulk', $this->payload($this->students))
            ->assertCreated();
    }

    private function existingDiary(User $student, Institution $institution, string $startsOn, string $endsOn): Diary
    {
        $assignment = Assignment::factory()->create([
            'student_id' => $student->id,
            'institution_id' => $institution->id,
            'tutor_id' => $this->tutor->id,
        ]);

        return Diary::factory()->create([
            'assignment_id' => $assignment->id,
            'starts_on' => $startsOn,
            'ends_on' => $endsOn,
        ]);
    }
}
