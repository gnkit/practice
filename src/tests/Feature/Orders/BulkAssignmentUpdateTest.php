<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use App\Models\Assignment;
use App\Models\Diary;
use App\Models\DiaryReviewer;
use App\Models\Institution;
use App\Models\Order;
use App\Models\User;
use App\Services\Assignments\BulkAssignmentUpdateService;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesReportData;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class BulkAssignmentUpdateTest extends TestCase
{
    use CreatesReportData;
    use CreatesUsers;
    use RefreshDatabase;

    private Institution $institution;

    private Institution $otherInstitution;

    private User $tutor;

    private User $otherTutor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $this->institution = Institution::factory()->create();
        $this->otherInstitution = Institution::factory()->create();
        $this->tutor = $this->userWithRole('teacher');
        $this->otherTutor = $this->userWithRole('teacher');
    }

    /**
     * @return array{0: Assignment, 1: Diary}
     */
    private function assignment(
        ?User $student = null,
        ?User $tutor = null,
        ?Institution $institution = null,
        ?Order $order = null,
    ): array {
        $student ??= $this->userWithRole('student');

        $assignment = Assignment::factory()->create([
            'order_id' => ($order ?? Order::factory()->create())->id,
            'student_id' => $student->id,
            'institution_id' => ($institution ?? $this->institution)->id,
            'tutor_id' => ($tutor ?? $this->tutor)->id,
        ]);

        $diary = Diary::factory()->create([
            'assignment_id' => $assignment->id,
            'starts_on' => '2026-01-19',
            'ends_on' => '2026-02-01',
        ]);

        DiaryReviewer::query()->create([
            'diary_id' => $diary->id,
            'user_id' => $assignment->tutor_id,
        ]);

        return [$assignment, $diary];
    }

    public function test_preview_reports_ready_without_writing(): void
    {
        [$assignment] = $this->assignment();

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/assignments/bulk-update/preview', [
                'ids' => [$assignment->id],
                'institution_id' => $this->otherInstitution->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.summary.ready', 1)
            ->assertJsonPath('data.summary.skipped', 0)
            ->assertJsonPath('data.assignments.0.status', 'ready');

        $this->assertDatabaseHas('assignments', [
            'id' => $assignment->id,
            'institution_id' => $this->institution->id,
        ]);
    }

    public function test_institution_update_is_applied(): void
    {
        [$assignment] = $this->assignment();

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/assignments/bulk-update', [
                'ids' => [$assignment->id],
                'institution_id' => $this->otherInstitution->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.summary.updated', 1)
            ->assertJsonPath('data.updated.0.institution_id', $this->otherInstitution->id)
            ->assertJsonPath('data.skipped', []);

        $this->assertDatabaseHas('assignments', [
            'id' => $assignment->id,
            'institution_id' => $this->otherInstitution->id,
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'assignment.updated']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'assignment.bulk_updated']);
    }

    public function test_tutor_update_syncs_the_reviewer(): void
    {
        [$assignment, $diary] = $this->assignment();

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/assignments/bulk-update', [
                'ids' => [$assignment->id],
                'tutor_id' => $this->otherTutor->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.summary.updated', 1);

        $this->assertDatabaseHas('assignments', [
            'id' => $assignment->id,
            'tutor_id' => $this->otherTutor->id,
        ]);
        $this->assertDatabaseHas('diary_reviewers', [
            'diary_id' => $diary->id,
            'user_id' => $this->otherTutor->id,
        ]);
        $this->assertDatabaseMissing('diary_reviewers', [
            'diary_id' => $diary->id,
            'user_id' => $this->tutor->id,
        ]);
    }

    public function test_noop_rows_are_skipped_without_a_write(): void
    {
        [$assignment] = $this->assignment();

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/assignments/bulk-update', [
                'ids' => [$assignment->id],
                'institution_id' => $this->institution->id,
                'tutor_id' => $this->tutor->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.summary.updated', 0)
            ->assertJsonPath('data.skipped.0.code', 'noop')
            ->assertJsonPath('data.skipped.0.status', 'skipped');
    }

    public function test_published_institution_change_is_skipped(): void
    {
        [$assignment, $diary] = $this->assignment();
        $diary->forceFill(['final_grade' => 85])->save();

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/assignments/bulk-update/preview', [
                'ids' => [$assignment->id],
                'institution_id' => $this->otherInstitution->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.assignments.0.status', 'skipped')
            ->assertJsonPath('data.assignments.0.code', 'published_locked');

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/assignments/bulk-update', [
                'ids' => [$assignment->id],
                'institution_id' => $this->otherInstitution->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.summary.updated', 0)
            ->assertJsonPath('data.skipped.0.code', 'published_locked');

        $this->assertDatabaseHas('assignments', [
            'id' => $assignment->id,
            'institution_id' => $this->institution->id,
        ]);
    }

    public function test_published_tutor_change_requires_reason_and_confirm(): void
    {
        [$assignment, $diary] = $this->assignment();
        $diary->forceFill(['final_grade' => 85])->save();
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->postJson('/api/v1/assignments/bulk-update/preview', [
                'ids' => [$assignment->id],
                'tutor_id' => $this->otherTutor->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.assignments.0.code', 'reason_required');

        $this->actingAs($admin)
            ->postJson('/api/v1/assignments/bulk-update/preview', [
                'ids' => [$assignment->id],
                'tutor_id' => $this->otherTutor->id,
                'reason' => 'Замена руководителя практики',
            ])
            ->assertOk()
            ->assertJsonPath('data.assignments.0.code', 'confirm_required');

        $this->actingAs($admin)
            ->postJson('/api/v1/assignments/bulk-update', [
                'ids' => [$assignment->id],
                'tutor_id' => $this->otherTutor->id,
                'reason' => 'Замена руководителя практики',
                'confirm' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.summary.updated', 1);

        $this->assertDatabaseHas('assignments', [
            'id' => $assignment->id,
            'tutor_id' => $this->otherTutor->id,
        ]);
        $this->assertDatabaseHas('diary_reviewers', [
            'diary_id' => $diary->id,
            'user_id' => $this->otherTutor->id,
        ]);
    }

    public function test_target_tutor_already_a_reviewer_is_skipped(): void
    {
        [$assignment, $diary] = $this->assignment();

        DiaryReviewer::query()->create([
            'diary_id' => $diary->id,
            'user_id' => $this->otherTutor->id,
        ]);

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/assignments/bulk-update/preview', [
                'ids' => [$assignment->id],
                'tutor_id' => $this->otherTutor->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.assignments.0.code', 'tutor_already_reviewer');
    }

    public function test_out_of_scope_assignment_is_skipped_without_pii(): void
    {
        [$facultyA, $departmentA, , $groupA] = $this->academicUnit('Факультет А');
        [$facultyB, $departmentB, , $groupB] = $this->academicUnit('Факультет Б');

        $studentA = $this->reportStudent($facultyA, $departmentA, $groupA, 'Студент А');
        [$assignment] = $this->assignment($studentA);

        $deanB = $this->userWithRole('dean', ['faculty_id' => $facultyB->id]);

        $this->actingAs($deanB)
            ->postJson('/api/v1/assignments/bulk-update/preview', [
                'ids' => [$assignment->id],
                'institution_id' => $this->otherInstitution->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.assignments.0.code', 'out_of_scope')
            ->assertJsonPath('data.assignments.0.student_name', null);
    }

    public function test_out_of_scope_orders_are_not_locked_by_the_batch(): void
    {
        [$facultyA, $departmentA, , $groupA] = $this->academicUnit('Факультет А');
        [$facultyB, $departmentB, , $groupB] = $this->academicUnit('Факультет Б');

        $localStudent = $this->reportStudent($facultyA, $departmentA, $groupA, 'Локальный');
        $foreignStudent = $this->reportStudent($facultyB, $departmentB, $groupB, 'Чужой');
        $localOrder = Order::factory()->create();
        $foreignOrder = Order::factory()->create();

        [$localAssignment] = $this->assignment($localStudent, null, null, $localOrder);
        [$foreignAssignment] = $this->assignment($foreignStudent, null, null, $foreignOrder);

        $staffA = $this->userWithRole('department_staff', [
            'faculty_id' => $facultyA->id,
            'department_id' => $departmentA->id,
        ]);

        /** @var list<list<mixed>> $orderLockBindings */
        $orderLockBindings = [];

        DB::listen(function (QueryExecuted $query) use (&$orderLockBindings): void {
            if (str_contains($query->sql, 'from `orders`')
                && str_contains(strtolower($query->sql), 'for update')) {
                $orderLockBindings[] = $query->bindings;
            }
        });

        $this->actingAs($staffA)
            ->postJson('/api/v1/assignments/bulk-update', [
                'ids' => [$localAssignment->id, $foreignAssignment->id],
                'institution_id' => $this->otherInstitution->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.summary.updated', 1)
            ->assertJsonPath('data.summary.skipped', 1);

        $lockedIds = [];

        foreach ($orderLockBindings as $bindings) {
            foreach ($bindings as $binding) {
                if (is_int($binding) || (is_string($binding) && ctype_digit($binding))) {
                    $lockedIds[] = (int) $binding;
                }
            }
        }

        $this->assertContains($localOrder->id, $lockedIds);
        $this->assertNotContains($foreignOrder->id, $lockedIds);
    }

    public function test_concurrently_deleted_assignment_is_a_per_row_not_found(): void
    {
        $order = Order::factory()->create();
        [$first] = $this->assignment(null, null, null, $order);
        [$second] = $this->assignment(null, null, null, $order);
        $deleted = false;

        DB::listen(function (QueryExecuted $query) use (&$deleted, $first): void {
            if (! $deleted
                && str_contains($query->sql, 'from `orders`')
                && str_contains(strtolower($query->sql), 'for update')) {
                $deleted = true;
                DB::table('assignments')->where('id', $first->id)->delete();
            }
        });

        $result = app(BulkAssignmentUpdateService::class)->apply([
            'ids' => [$first->id, $second->id],
            'institution_id' => $this->otherInstitution->id,
        ], $this->userWithRole('admin'));

        $this->assertTrue($deleted);
        $this->assertSame(1, $result['summary']['updated']);
        $this->assertSame(1, $result['summary']['skipped']);
        $this->assertSame('not_found', $result['skipped'][0]['code']);
        $this->assertSame('skipped', $result['skipped'][0]['status']);
        $this->assertDatabaseMissing('assignments', ['id' => $first->id]);
        $this->assertDatabaseHas('assignments', [
            'id' => $second->id,
            'institution_id' => $this->otherInstitution->id,
        ]);
    }

    public function test_missing_id_is_a_per_row_not_found(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/assignments/bulk-update/preview', [
                'ids' => [999999],
                'institution_id' => $this->otherInstitution->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.assignments.0.status', 'skipped')
            ->assertJsonPath('data.assignments.0.code', 'not_found');
    }

    public function test_published_tutor_change_with_unchanged_institution_is_applied(): void
    {
        [$assignment, $diary] = $this->assignment();
        $diary->forceFill(['final_grade' => 85])->save();

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/assignments/bulk-update', [
                'ids' => [$assignment->id],
                'institution_id' => $this->institution->id,
                'tutor_id' => $this->otherTutor->id,
                'reason' => 'Замена руководителя практики',
                'confirm' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.summary.updated', 1);

        $this->assertDatabaseHas('assignments', [
            'id' => $assignment->id,
            'institution_id' => $this->institution->id,
            'tutor_id' => $this->otherTutor->id,
        ]);
    }

    public function test_deleted_institution_is_a_per_row_skip_without_rolling_back(): void
    {
        [$first] = $this->assignment();
        [$second] = $this->assignment();

        // Simulates the institution disappearing between request validation
        // and apply: the service must skip per row, not fail the batch.
        $doomed = Institution::factory()->create();
        $doomed->delete();

        $result = app(BulkAssignmentUpdateService::class)->apply([
            'ids' => [$first->id, $second->id],
            'institution_id' => $doomed->id,
        ], $this->userWithRole('admin'));

        $this->assertSame(0, $result['summary']['updated']);
        $this->assertSame(2, $result['summary']['skipped']);
        $this->assertSame('invalid', $result['skipped'][0]['code']);
        $this->assertSame('skipped', $result['skipped'][0]['status']);

        $this->assertDatabaseHas('assignments', [
            'id' => $first->id,
            'institution_id' => $this->institution->id,
        ]);
        $this->assertDatabaseHas('assignments', [
            'id' => $second->id,
            'institution_id' => $this->institution->id,
        ]);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'assignment.bulk_updated']);
    }

    public function test_more_than_five_hundred_ids_is_rejected(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/assignments/bulk-update', [
                'ids' => range(1, 501),
                'institution_id' => $this->otherInstitution->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('ids');
    }

    public function test_dates_and_student_are_prohibited(): void
    {
        [$assignment] = $this->assignment();

        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/assignments/bulk-update/preview', [
                'ids' => [$assignment->id],
                'institution_id' => $this->otherInstitution->id,
                'starts_on' => '2026-01-01',
                'student_id' => $assignment->student_id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['starts_on', 'student_id']);
    }
}
