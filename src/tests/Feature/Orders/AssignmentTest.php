<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use App\Exceptions\AssignmentStateException;
use App\Models\Assignment;
use App\Models\Department;
use App\Models\Diary;
use App\Models\Institution;
use App\Models\Order;
use App\Models\User;
use App\Services\Assignments\AssignmentService;
use App\Services\Assignments\BulkAssignmentService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class AssignmentTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    private Order $order;

    private Institution $institution;

    private User $student;

    private User $tutor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $this->order = Order::factory()->create();
        $this->institution = Institution::factory()->create();
        $this->student = $this->userWithRole('student');
        $this->tutor = $this->userWithRole('teacher');
        $this->tutor->forceFill(['last_name' => 'Иванов', 'first_name' => 'Иван'])->save();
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
            'tutor_id' => $this->tutor->id,
            'starts_on' => '2026-01-19',
            'ends_on' => '2026-02-01',
        ], $overrides);
    }

    public function test_admin_creates_an_assignment_with_a_tutor(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/assignments', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.order.number', $this->order->number)
            ->assertJsonPath('data.institution.name', $this->institution->name)
            ->assertJsonPath('data.student.iin', $this->student->iin)
            ->assertJsonPath('data.tutor.full_name', 'Иванов Иван');
    }

    public function test_index_sorts_by_ends_on_when_requested(): void
    {
        $later = Assignment::factory()->create();
        Diary::factory()->create([
            'assignment_id' => $later->id,
            'starts_on' => '2026-03-02',
            'ends_on' => '2026-03-15',
        ]);
        $earlier = Assignment::factory()->create();
        Diary::factory()->create([
            'assignment_id' => $earlier->id,
            'starts_on' => '2026-01-05',
            'ends_on' => '2026-01-18',
        ]);

        $this->actingAs($this->userWithRole('admin'))
            ->getJson('/api/v1/assignments?sort=ends_on')
            ->assertOk()
            ->assertJsonPath('data.0.id', $earlier->id)
            ->assertJsonPath('data.1.id', $later->id);

        $this->actingAs($this->userWithRole('admin'))
            ->getJson('/api/v1/assignments?sort=-ends_on')
            ->assertOk()
            ->assertJsonPath('data.0.id', $later->id)
            ->assertJsonPath('data.1.id', $earlier->id);
    }

    public function test_single_create_builds_a_diary_with_weeks_and_tutor_reviewer(): void
    {
        $id = $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/assignments', $this->payload())
            ->assertCreated()
            ->json('data.id');

        /** @var Assignment $assignment */
        $assignment = Assignment::query()->findOrFail($id);
        $diary = $assignment->diary()->first();

        $this->assertNotNull($diary);
        $this->assertSame('2026-01-19', $diary->starts_on->toDateString());
        $this->assertSame('2026-02-01', $diary->ends_on->toDateString());
        $this->assertCount(2, $diary->weeks);
        $this->assertDatabaseHas('diary_reviewers', [
            'diary_id' => $diary->id,
            'user_id' => $this->tutor->id,
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'diary.created']);
    }

    public function test_single_create_requires_dates(): void
    {
        $payload = $this->payload();
        unset($payload['starts_on'], $payload['ends_on']);

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/assignments', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['starts_on', 'ends_on']);

        $this->assertDatabaseCount('assignments', 0);
        $this->assertDatabaseCount('diaries', 0);
    }

    public function test_single_create_rejects_reversed_dates(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/assignments', $this->payload([
                'starts_on' => '2026-02-10',
                'ends_on' => '2026-02-01',
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('ends_on');

        $this->assertDatabaseCount('assignments', 0);
    }

    public function test_single_create_rejects_malformed_dates(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/assignments', $this->payload(['starts_on' => '19.01.2026']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('starts_on');
    }

    public function test_student_must_have_the_student_role(): void
    {
        $notAStudent = $this->userWithRole('teacher');

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/assignments', $this->payload(['student_id' => $notAStudent->id]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('student_id');
    }

    public function test_tutor_must_have_the_teacher_role(): void
    {
        $notATutor = $this->userWithRole('student');

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/assignments', $this->payload(['tutor_id' => $notATutor->id]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('tutor_id');
    }

    public function test_order_institution_and_tutor_are_required(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/assignments', ['student_id' => $this->student->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors([
                'order_id',
                'institution_id',
                'tutor_id',
                'starts_on',
                'ends_on',
            ]);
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

    public function test_assignments_can_be_filtered_by_institution_and_tutor(): void
    {
        $admin = $this->userWithRole('admin');
        $otherInstitution = Institution::factory()->create();
        $otherStudent = $this->userWithRole('student');
        $otherTutor = $this->userWithRole('teacher');

        $first = Assignment::factory()->create([
            'order_id' => $this->order->id,
            'student_id' => $this->student->id,
            'institution_id' => $this->institution->id,
            'tutor_id' => $this->tutor->id,
        ]);
        $second = Assignment::factory()->create([
            'order_id' => Order::factory()->create()->id,
            'student_id' => $otherStudent->id,
            'institution_id' => $otherInstitution->id,
            'tutor_id' => $otherTutor->id,
        ]);

        $this->actingAs($admin)
            ->getJson("/api/v1/assignments?filter[institution_id]={$this->institution->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $first->id);

        $this->actingAs($admin)
            ->getJson("/api/v1/assignments?filter[tutor_id]={$this->tutor->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $first->id);

        $this->actingAs($admin)
            ->getJson('/api/v1/assignments?filter[institution_id]=999999')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->actingAs($admin)
            ->getJson('/api/v1/assignments?filter[tutor_id]=999999')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->actingAs($admin)
            ->getJson("/api/v1/assignments?filter[institution_id]={$otherInstitution->id}&filter[tutor_id]={$otherTutor->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $second->id);
    }

    public function test_assignment_can_be_shown_and_updated(): void
    {
        $admin = $this->userWithRole('admin');
        $otherTutor = $this->userWithRole('teacher');

        $id = $this->actingAs($admin)
            ->postJson('/api/v1/assignments', $this->payload())
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($admin)
            ->getJson("/api/v1/assignments/{$id}")
            ->assertOk()
            ->assertJsonPath('data.tutor.id', $this->tutor->id);

        $this->actingAs($admin)
            ->patchJson("/api/v1/assignments/{$id}", ['tutor_id' => $otherTutor->id])
            ->assertOk()
            ->assertJsonPath('data.tutor.id', $otherTutor->id);

        $this->assertDatabaseHas('assignments', [
            'id' => $id,
            'tutor_id' => $otherTutor->id,
        ]);

        $assignment = Assignment::query()->findOrFail($id);
        $diary = $assignment->diary()->firstOrFail();

        $this->assertDatabaseHas('diary_reviewers', [
            'diary_id' => $diary->id,
            'user_id' => $otherTutor->id,
        ]);
        $this->assertDatabaseMissing('diary_reviewers', [
            'diary_id' => $diary->id,
            'user_id' => $this->tutor->id,
        ]);
    }

    public function test_tutor_can_be_changed_after_submission_before_publication(): void
    {
        $admin = $this->userWithRole('admin');
        $otherTutor = $this->userWithRole('teacher');

        $id = $this->actingAs($admin)
            ->postJson('/api/v1/assignments', $this->payload())
            ->assertCreated()
            ->json('data.id');

        $assignment = Assignment::query()->findOrFail($id);
        $assignment->diary()->firstOrFail()->weeks()->update(['status' => 'submitted']);

        $this->actingAs($admin)
            ->patchJson("/api/v1/assignments/{$id}", ['tutor_id' => $otherTutor->id])
            ->assertOk()
            ->assertJsonPath('data.tutor.id', $otherTutor->id);

        $this->assertDatabaseHas('assignments', [
            'id' => $id,
            'tutor_id' => $otherTutor->id,
        ]);
        $this->assertDatabaseHas('diary_reviewers', [
            'diary_id' => $assignment->diary()->firstOrFail()->id,
            'user_id' => $otherTutor->id,
        ]);
    }

    public function test_tutor_change_requires_diaries_view(): void
    {
        $department = Department::factory()->create();
        $student = $this->userWithRole('student', ['department_id' => $department->id]);
        $otherTutor = $this->userWithRole('teacher');
        $staff = $this->userWithPermissions(
            ['orders.view', 'assignments.manage'],
            ['department_id' => $department->id],
        );

        $id = $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/assignments', $this->payload([
                'student_id' => $student->id,
                'tutor_id' => $this->tutor->id,
            ]))
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($staff)
            ->patchJson("/api/v1/assignments/{$id}", ['tutor_id' => $otherTutor->id])
            ->assertForbidden();

        $this->assertDatabaseHas('assignments', [
            'id' => $id,
            'tutor_id' => $this->tutor->id,
        ]);
    }

    public function test_update_rejects_a_tutor_without_the_teacher_role(): void
    {
        $assignment = Assignment::factory()->create([
            'student_id' => $this->student->id,
            'tutor_id' => $this->tutor->id,
        ]);

        $this->actingAs($this->userWithRole('admin'))
            ->patchJson("/api/v1/assignments/{$assignment->id}", [
                'tutor_id' => $this->student->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('tutor_id');
    }

    public function test_delete_removes_assignment_and_audits(): void
    {
        $admin = $this->userWithRole('admin');

        $id = $this->actingAs($admin)
            ->postJson('/api/v1/assignments', $this->payload())
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($admin)
            ->deleteJson("/api/v1/assignments/{$id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('assignments', ['id' => $id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'assignment.deleted']);

        $this->actingAs($admin)->getJson('/api/v1/assignments')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_delete_rollback_keeps_the_assignment_files_and_writes_no_audit(): void
    {
        Storage::fake('local');

        $admin = $this->userWithRole('admin');

        $id = $this->actingAs($admin)
            ->postJson('/api/v1/assignments', $this->payload())
            ->assertCreated()
            ->json('data.id');

        /** @var Assignment $assignment */
        $assignment = Assignment::query()->findOrFail($id);
        /** @var Diary $diary */
        $diary = $assignment->diary()->firstOrFail();
        $week = $diary->weeks()->firstOrFail();

        $path = "diaries/{$diary->id}/week-{$week->number}.pdf";
        Storage::disk('local')->put($path, 'report');
        $week->update(['report_path' => $path]);

        $rolledBack = false;

        try {
            DB::transaction(function () use ($assignment, $admin): void {
                app(AssignmentService::class)->delete($assignment, $admin);

                throw new RuntimeException('rollback');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('rollback', $exception->getMessage());
            $rolledBack = true;
        }

        $this->assertTrue($rolledBack, 'The outer transaction must be rolled back.');
        $this->assertDatabaseHas('assignments', ['id' => $assignment->id]);
        $this->assertDatabaseHas('diaries', ['id' => $diary->id]);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'assignment.deleted']);
        Storage::disk('local')->assertExists($path);
    }

    public function test_delete_removes_the_diary_weeks_and_files(): void
    {
        Storage::fake('local');

        $admin = $this->userWithRole('admin');

        $id = $this->actingAs($admin)
            ->postJson('/api/v1/assignments', $this->payload())
            ->assertCreated()
            ->json('data.id');

        /** @var Assignment $assignment */
        $assignment = Assignment::query()->findOrFail($id);
        /** @var Diary $diary */
        $diary = $assignment->diary()->firstOrFail();
        $week = $diary->weeks()->firstOrFail();

        $path = "diaries/{$diary->id}/week-{$week->number}.pdf";
        Storage::disk('local')->put($path, 'report');
        $week->update(['report_path' => $path]);

        $characteristicPath = "diaries/{$diary->id}/school/characteristic.pdf";
        Storage::disk('local')->put($characteristicPath, 'scan');
        $diary->update(['school_characteristic_path' => $characteristicPath]);

        $this->actingAs($admin)
            ->deleteJson("/api/v1/assignments/{$id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('diaries', ['id' => $diary->id]);
        $this->assertDatabaseMissing('diary_weeks', ['diary_id' => $diary->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'diary.deleted']);
        Storage::disk('local')->assertMissing($path);
        Storage::disk('local')->assertMissing($characteristicPath);
    }

    public function test_deleted_assignment_is_not_listed_for_the_order(): void
    {
        $admin = $this->userWithRole('admin');

        $assignment = Assignment::factory()->create([
            'order_id' => $this->order->id,
            'student_id' => $this->student->id,
            'institution_id' => $this->institution->id,
            'tutor_id' => $this->tutor->id,
        ]);

        $this->actingAs($admin)
            ->deleteJson("/api/v1/assignments/{$assignment->id}")
            ->assertNoContent();

        $this->actingAs($admin)
            ->getJson("/api/v1/assignments?filter[order_id]={$this->order->id}")
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_scoped_department_head_can_create_edit_and_delete_a_new_assignment(): void
    {
        $department = Department::factory()->create();
        $studentA = $this->userWithRole('student', ['department_id' => $department->id]);
        $studentB = $this->userWithRole('student', ['department_id' => $department->id]);
        $head = $this->userWithRole('department_head', [
            'department_id' => $department->id,
        ]);

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/assignments', $this->payload(['student_id' => $studentA->id]))
            ->assertCreated();

        $id = $this->actingAs($head)
            ->postJson('/api/v1/assignments', $this->payload(['student_id' => $studentB->id]))
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($head)
            ->patchJson("/api/v1/assignments/{$id}", [
                'institution_id' => Institution::factory()->create()->id,
            ])
            ->assertOk();

        $this->actingAs($head)
            ->deleteJson("/api/v1/assignments/{$id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('assignments', ['id' => $id]);
    }

    public function test_dean_without_placement_cannot_create_assignments_but_can_read(): void
    {
        $dean = $this->userWithRole('dean');

        $this->actingAs($dean)
            ->postJson('/api/v1/assignments', $this->payload())
            ->assertForbidden();

        $this->actingAs($dean)->getJson('/api/v1/assignments')->assertOk();
    }

    public function test_dean_without_placement_cannot_delete_assignments(): void
    {
        $assignment = Assignment::factory()->create([
            'student_id' => $this->student->id,
            'tutor_id' => $this->tutor->id,
        ]);

        $this->actingAs($this->userWithRole('dean'))
            ->deleteJson("/api/v1/assignments/{$assignment->id}")
            ->assertForbidden();
    }

    public function test_assignment_student_cannot_be_changed(): void
    {
        $admin = $this->userWithRole('admin');
        $otherStudent = $this->userWithRole('student');

        $id = $this->actingAs($admin)
            ->postJson('/api/v1/assignments', $this->payload())
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($admin)
            ->patchJson("/api/v1/assignments/{$id}", [
                'student_id' => $otherStudent->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('student_id');

        $this->assertDatabaseHas('assignments', [
            'id' => $id,
            'student_id' => $this->student->id,
        ]);
    }

    public function test_students_cannot_read_assignments(): void
    {
        $this->actingAs($this->student)
            ->getJson('/api/v1/assignments')
            ->assertForbidden();
    }

    public function test_duplicate_assignment_for_the_same_order_is_rejected(): void
    {
        $admin = $this->userWithRole('admin');

        $id = $this->actingAs($admin)
            ->postJson('/api/v1/assignments', $this->payload())
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($admin)
            ->postJson('/api/v1/assignments', $this->payload())
            ->assertStatus(422)
            ->assertJsonValidationErrors('student_id');

        $this->actingAs($admin)
            ->deleteJson("/api/v1/assignments/{$id}")
            ->assertNoContent();

        $this->actingAs($admin)
            ->postJson('/api/v1/assignments', $this->payload())
            ->assertCreated();
    }

    public function test_update_cannot_create_a_duplicate(): void
    {
        $admin = $this->userWithRole('admin');
        $otherOrder = Order::factory()->create();

        $this->actingAs($admin)
            ->postJson('/api/v1/assignments', $this->payload())
            ->assertCreated();

        $second = $this->actingAs($admin)
            ->postJson('/api/v1/assignments', $this->payload([
                'order_id' => $otherOrder->id,
                'starts_on' => '2026-03-02',
                'ends_on' => '2026-03-15',
            ]))
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($admin)
            ->patchJson("/api/v1/assignments/{$second}", ['order_id' => $this->order->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors('student_id');
    }

    public function test_pending_student_is_rejected(): void
    {
        $this->student->forceFill(['status' => 'pending'])->save();

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/assignments', $this->payload())
            ->assertStatus(422)
            ->assertJsonValidationErrors('student_id');
    }

    public function test_admin_can_create_assignments(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/assignments', $this->payload())
            ->assertCreated();
    }

    public function test_assignment_resource_exposes_the_diary_period_and_lock_flags(): void
    {
        $admin = $this->userWithRole('admin');

        $id = $this->actingAs($admin)
            ->postJson('/api/v1/assignments', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.starts_on', '2026-01-19')
            ->assertJsonPath('data.ends_on', '2026-02-01')
            ->assertJsonPath('data.is_locked', false)
            ->assertJsonPath('data.can_update', true)
            ->assertJsonPath('data.can_delete', true)
            ->json('data.id');

        $this->actingAs($admin)
            ->getJson("/api/v1/assignments/{$id}")
            ->assertOk()
            ->assertJsonPath('data.starts_on', '2026-01-19')
            ->assertJsonPath('data.ends_on', '2026-02-01')
            ->assertJsonPath('data.is_locked', false);
    }

    public function test_assignment_period_cannot_be_changed_through_assignment(): void
    {
        $admin = $this->userWithRole('admin');

        $id = $this->actingAs($admin)
            ->postJson('/api/v1/assignments', $this->payload())
            ->assertCreated()
            ->json('data.id');

        /** @var Assignment $assignment */
        $assignment = Assignment::query()->findOrFail($id);
        $diary = $assignment->diary()->firstOrFail();
        $endsOn = $diary->ends_on->toDateString();

        $this->actingAs($admin)
            ->patchJson("/api/v1/assignments/{$id}", [
                'starts_on' => '2026-01-19',
                'ends_on' => '2026-02-08',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['starts_on', 'ends_on']);

        $this->assertSame($endsOn, $diary->fresh()?->ends_on->toDateString());
        $this->assertDatabaseMissing('audit_logs', ['action' => 'diary.dates_updated']);
    }

    public function test_staff_cannot_delete_assignment_after_a_student_comment(): void
    {
        $department = Department::factory()->create();
        $student = $this->userWithRole('student', ['department_id' => $department->id]);
        $staff = $this->userWithPermissions(
            ['orders.view', 'assignments.manage'],
            ['department_id' => $department->id],
        );

        $id = $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/assignments', $this->payload(['student_id' => $student->id]))
            ->assertCreated()
            ->json('data.id');

        /** @var Assignment $assignment */
        $assignment = Assignment::query()->findOrFail($id);
        $assignment->diary()->firstOrFail()->weeks()->update(['student_comment' => 'Комментарий']);

        $this->actingAs($staff)
            ->deleteJson("/api/v1/assignments/{$id}")
            ->assertForbidden()
            ->assertJsonPath('code', 'assignment_locked');

        $this->assertDatabaseHas('assignments', ['id' => $id]);
    }

    public function test_assignment_can_be_edited_after_activity_without_date_fields(): void
    {
        $department = Department::factory()->create();
        $student = $this->userWithRole('student', ['department_id' => $department->id]);
        $staff = $this->userWithPermissions(
            ['orders.view', 'assignments.manage'],
            ['department_id' => $department->id],
        );

        $id = $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/assignments', $this->payload(['student_id' => $student->id]))
            ->assertCreated()
            ->json('data.id');

        /** @var Assignment $assignment */
        $assignment = Assignment::query()->findOrFail($id);
        $assignment->diary()->firstOrFail()->weeks()->update(['status' => 'submitted']);

        $this->actingAs($staff)
            ->patchJson("/api/v1/assignments/{$id}", [
                'institution_id' => Institution::factory()->create()->id,
            ])
            ->assertOk();

        $this->actingAs($staff)
            ->deleteJson("/api/v1/assignments/{$id}")
            ->assertForbidden()
            ->assertJsonPath('code', 'assignment_locked');

        $this->actingAs($staff)
            ->getJson("/api/v1/assignments/{$id}")
            ->assertOk()
            ->assertJsonPath('data.is_locked', true)
            ->assertJsonPath('data.can_update', true)
            ->assertJsonPath('data.can_delete', false)
            // Staff without diaries.view can edit the assignment but not the
            // reviewer composition (tutor row).
            ->assertJsonPath('data.can_change_tutor', false);

        $this->assertSame('2026-02-01', $assignment->diary()->firstOrFail()->ends_on->toDateString());
    }

    public function test_published_assignment_allows_only_tutor_change_with_regrade(): void
    {
        $department = Department::factory()->create();
        $student = $this->userWithRole('student', ['department_id' => $department->id]);
        $otherTutor = $this->userWithRole('teacher');
        $staff = $this->userWithPermissions(
            ['orders.view', 'assignments.manage', 'diaries.view', 'diaries.regrade'],
            ['department_id' => $department->id],
        );
        $staffWithoutRegrade = $this->userWithRole('department_staff', [
            'department_id' => $department->id,
        ]);

        $id = $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/assignments', $this->payload([
                'student_id' => $student->id,
                'tutor_id' => $this->tutor->id,
            ]))
            ->assertCreated()
            ->json('data.id');

        /** @var Assignment $assignment */
        $assignment = Assignment::query()->findOrFail($id);
        $assignment->diary()->firstOrFail()->update(['final_grade' => 85]);

        $this->actingAs($staff)
            ->patchJson("/api/v1/assignments/{$id}", [
                'institution_id' => Institution::factory()->create()->id,
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'published_assignment_locked');

        $this->actingAs($staffWithoutRegrade)
            ->patchJson("/api/v1/assignments/{$id}", ['tutor_id' => $otherTutor->id])
            ->assertForbidden();

        $this->actingAs($staff)
            ->patchJson("/api/v1/assignments/{$id}", ['tutor_id' => $otherTutor->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors('reason');

        $this->actingAs($staff)
            ->patchJson("/api/v1/assignments/{$id}", [
                'tutor_id' => $otherTutor->id,
                'reason' => 'Смена руководителя по приказу',
                'confirm' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.tutor.id', $otherTutor->id)
            ->assertJsonPath('data.can_update', false)
            ->assertJsonPath('data.can_change_tutor', true);

        $this->assertDatabaseHas('assignments', [
            'id' => $id,
            'tutor_id' => $otherTutor->id,
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'reviewer.removed']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'reviewer.added']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'assignment.updated']);
    }

    public function test_published_assignment_rechecks_publication_on_the_locked_diary(): void
    {
        $department = Department::factory()->create();
        $student = $this->userWithRole('student', ['department_id' => $department->id]);
        $staff = $this->userWithPermissions(
            ['orders.view', 'assignments.manage'],
            ['department_id' => $department->id],
        );

        $id = $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/assignments', $this->payload([
                'student_id' => $student->id,
            ]))
            ->assertCreated()
            ->json('data.id');

        $stale = Assignment::query()->findOrFail($id);
        $originalInstitution = $stale->institution_id;

        Assignment::query()->findOrFail($id)->diary()->firstOrFail()
            ->update(['final_grade' => 85]);

        try {
            app(AssignmentService::class)->update($stale, [
                'institution_id' => Institution::factory()->create()->id,
            ], $staff);
            $this->fail('Ожидалось отклонение редактирования опубликованного назначения.');
        } catch (AssignmentStateException $exception) {
            $this->assertSame(422, $exception->status);
            $this->assertSame('published_assignment_locked', $exception->errorCode);
        }

        $this->assertSame(
            $originalInstitution,
            Assignment::query()->findOrFail($id)->institution_id,
        );
    }

    public function test_published_assignment_rejects_date_fields(): void
    {
        $admin = $this->userWithRole('admin');
        $otherTutor = $this->userWithRole('teacher');

        $id = $this->actingAs($admin)
            ->postJson('/api/v1/assignments', $this->payload())
            ->assertCreated()
            ->json('data.id');

        /** @var Assignment $assignment */
        $assignment = Assignment::query()->findOrFail($id);
        $assignment->diary()->firstOrFail()->update(['final_grade' => 85]);

        $this->actingAs($admin)
            ->patchJson("/api/v1/assignments/{$id}", [
                'starts_on' => '2026-01-20',
                'ends_on' => '2026-02-01',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['starts_on', 'ends_on']);

        $this->actingAs($admin)
            ->patchJson("/api/v1/assignments/{$id}", [
                'tutor_id' => $otherTutor->id,
                'starts_on' => '2026-01-20',
                'ends_on' => '2026-02-01',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['starts_on', 'ends_on']);

        $this->assertSame($this->tutor->id, $assignment->fresh()?->tutor_id);
    }

    public function test_published_assignment_rejects_a_noop_general_patch(): void
    {
        $admin = $this->userWithRole('admin');

        $id = $this->actingAs($admin)
            ->postJson('/api/v1/assignments', $this->payload())
            ->assertCreated()
            ->json('data.id');

        /** @var Assignment $assignment */
        $assignment = Assignment::query()->findOrFail($id);
        $assignment->diary()->firstOrFail()->update(['final_grade' => 85]);

        $this->actingAs($admin)
            ->patchJson("/api/v1/assignments/{$id}", [
                'institution_id' => $assignment->institution_id,
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'published_assignment_locked');
    }

    public function test_single_create_allows_same_institution_overlap_with_warnings(): void
    {
        $admin = $this->userWithRole('admin');

        $firstId = $this->actingAs($admin)
            ->postJson('/api/v1/assignments', $this->payload())
            ->assertCreated()
            ->json('data.id');

        $diaryId = Assignment::query()->findOrFail($firstId)->diary()->value('id');

        $this->actingAs($admin)
            ->postJson('/api/v1/assignments', $this->payload([
                'order_id' => Order::factory()->create()->id,
                'starts_on' => '2026-01-26',
                'ends_on' => '2026-02-08',
            ]))
            ->assertCreated()
            ->assertJsonPath('meta.warnings.0.student_id', $this->student->id)
            ->assertJsonPath('meta.warnings.0.reason', 'overlap_same_institution')
            ->assertJsonPath('meta.warnings.0.diary_id', $diaryId);

        $this->assertDatabaseCount('assignments', 2);
    }

    public function test_single_create_allows_another_institution_overlap_with_warnings(): void
    {
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->postJson('/api/v1/assignments', $this->payload())
            ->assertCreated();

        $this->actingAs($admin)
            ->postJson('/api/v1/assignments', $this->payload([
                'order_id' => Order::factory()->create()->id,
                'institution_id' => Institution::factory()->create()->id,
                'starts_on' => '2026-01-26',
                'ends_on' => '2026-02-08',
            ]))
            ->assertCreated()
            ->assertJsonPath('meta.warnings.0.student_id', $this->student->id)
            ->assertJsonPath('meta.warnings.0.reason', 'overlap_other_institution');

        $this->assertDatabaseCount('assignments', 2);
    }

    public function test_single_create_allows_a_non_overlapping_period(): void
    {
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->postJson('/api/v1/assignments', $this->payload())
            ->assertCreated();

        $this->actingAs($admin)
            ->postJson('/api/v1/assignments', $this->payload([
                'order_id' => Order::factory()->create()->id,
                'starts_on' => '2026-02-02',
                'ends_on' => '2026-02-15',
            ]))
            ->assertCreated();

        $this->assertDatabaseCount('assignments', 2);
    }

    public function test_update_can_move_into_a_same_institution_overlap(): void
    {
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->postJson('/api/v1/assignments', $this->payload())
            ->assertCreated();

        $secondInstitution = Institution::factory()->create();
        $secondId = $this->actingAs($admin)
            ->postJson('/api/v1/assignments', $this->payload([
                'order_id' => Order::factory()->create()->id,
                'institution_id' => $secondInstitution->id,
            ]))
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($admin)
            ->patchJson("/api/v1/assignments/{$secondId}", [
                'institution_id' => $this->institution->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.institution.id', $this->institution->id);

        $this->assertDatabaseHas('assignments', [
            'id' => $secondId,
            'institution_id' => $this->institution->id,
        ]);
    }

    public function test_blocked_tutor_cannot_be_assigned_on_create(): void
    {
        $this->tutor->forceFill(['status' => 'blocked'])->save();

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/assignments', $this->payload())
            ->assertStatus(422)
            ->assertJsonValidationErrors('tutor_id');

        $this->assertDatabaseCount('assignments', 0);
    }

    public function test_blocked_tutor_cannot_replace_the_tutor(): void
    {
        $admin = $this->userWithRole('admin');
        $blocked = $this->userWithRole('teacher');
        $blocked->forceFill(['status' => 'blocked'])->save();

        $id = $this->actingAs($admin)
            ->postJson('/api/v1/assignments', $this->payload())
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($admin)
            ->patchJson("/api/v1/assignments/{$id}", ['tutor_id' => $blocked->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors('tutor_id');

        $this->assertDatabaseHas('assignments', [
            'id' => $id,
            'tutor_id' => $this->tutor->id,
        ]);
    }

    public function test_unchanged_blocked_tutor_allows_editing_other_fields(): void
    {
        $admin = $this->userWithRole('admin');

        $id = $this->actingAs($admin)
            ->postJson('/api/v1/assignments', $this->payload())
            ->assertCreated()
            ->json('data.id');

        $this->tutor->forceFill(['status' => 'blocked'])->save();

        $newInstitution = Institution::factory()->create();

        $this->actingAs($admin)
            ->patchJson("/api/v1/assignments/{$id}", [
                'institution_id' => $newInstitution->id,
                'tutor_id' => $this->tutor->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.institution.id', $newInstitution->id);

        $newOrder = Order::factory()->create();

        $this->actingAs($admin)
            ->patchJson("/api/v1/assignments/{$id}", [
                'order_id' => $newOrder->id,
                'tutor_id' => $this->tutor->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.order.id', $newOrder->id);
    }

    public function test_bulk_rejects_a_blocked_tutor(): void
    {
        $this->tutor->forceFill(['status' => 'blocked'])->save();

        $payload = [
            'order_id' => $this->order->id,
            'institution_id' => $this->institution->id,
            'tutor_id' => $this->tutor->id,
            'starts_on' => '2026-01-19',
            'ends_on' => '2026-02-01',
            'student_ids' => [$this->student->id],
        ];

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/assignments/bulk/preview', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors('tutor_id');

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/assignments/bulk', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors('tutor_id');

        $this->assertDatabaseCount('assignments', 0);
    }

    public function test_bulk_service_rechecks_a_blocked_tutor(): void
    {
        $admin = $this->userWithRole('admin');
        $this->tutor->forceFill(['status' => 'blocked'])->save();

        $this->expectException(ValidationException::class);

        try {
            app(BulkAssignmentService::class)->create([
                'order_id' => $this->order->id,
                'institution_id' => $this->institution->id,
                'tutor_id' => $this->tutor->id,
                'starts_on' => '2026-01-19',
                'ends_on' => '2026-02-01',
                'student_ids' => [$this->student->id],
            ], $admin, false);
        } finally {
            $this->assertDatabaseCount('assignments', 0);
        }
    }
}
