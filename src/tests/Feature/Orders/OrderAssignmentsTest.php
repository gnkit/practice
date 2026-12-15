<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use App\Enums\OrderStatus;
use App\Models\Assignment;
use App\Models\Diary;
use App\Models\Group;
use App\Models\Institution;
use App\Models\Order;
use App\Models\OrderGroup;
use App\Models\OrderGroupStudent;
use App\Models\OrderSection;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesReportData;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class OrderAssignmentsTest extends TestCase
{
    use CreatesReportData;
    use CreatesUsers;
    use RefreshDatabase;

    private Institution $institution;

    private User $tutor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $this->institution = Institution::factory()->create();
        $this->tutor = $this->userWithRole('teacher');
    }

    private function signedOrder(array $attributes = []): Order
    {
        return Order::factory()->create(array_merge([
            'status' => OrderStatus::Signed,
        ], $attributes));
    }

    /**
     * @param  list<User>  $students
     * @return array{0: OrderSection, 1: OrderGroup}
     */
    private function addSection(
        Order $order,
        array $students,
        Institution $institution,
        User $tutor,
        ?string $startsOn = '2026-01-19',
        ?string $endsOn = '2026-02-01',
    ): array {
        $number = $order->sections()->count() + 1;

        $section = OrderSection::factory()->create([
            'order_id' => $order->id,
            'sort_order' => $number,
            'number_label' => (string) $number,
            'starts_on' => $startsOn,
            'ends_on' => $endsOn,
        ]);

        $group = OrderGroup::factory()->create([
            'order_section_id' => $section->id,
            'group_id' => Group::factory()->create()->id,
        ]);

        foreach ($students as $index => $student) {
            OrderGroupStudent::factory()->create([
                'order_group_id' => $group->id,
                'row_no' => $index + 1,
                'student_id' => $student->id,
                'institution_id' => $institution->id,
                'tutor_id' => $tutor->id,
            ]);
        }

        return [$section, $group];
    }

    public function test_preview_reports_rows_without_writing(): void
    {
        $order = $this->signedOrder();
        $students = [$this->userWithRole('student'), $this->userWithRole('student')];
        [$section] = $this->addSection($order, $students, $this->institution, $this->tutor);

        $this->actingAs($this->userWithRole('admin'))
            ->postJson("/api/v1/orders/{$order->id}/assignments/preview", [
                'section_id' => $section->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.summary.create', 2)
            ->assertJsonPath('data.summary.weeks', 2)
            ->assertJsonPath('data.students.0.status', 'create')
            ->assertJsonPath('data.students.0.starts_on', '2026-01-19')
            ->assertJsonPath('data.students.0.ends_on', '2026-02-01');

        $this->assertDatabaseCount('assignments', 0);
        $this->assertDatabaseCount('diaries', 0);
    }

    public function test_apply_creates_assignments_diaries_weeks_and_audit(): void
    {
        $order = $this->signedOrder();
        $students = [$this->userWithRole('student'), $this->userWithRole('student')];
        $this->addSection($order, $students, $this->institution, $this->tutor);

        $this->actingAs($this->userWithRole('admin'))
            ->postJson("/api/v1/orders/{$order->id}/assignments")
            ->assertCreated()
            ->assertJsonPath('data.summary.create', 2)
            ->assertJsonPath('data.summary.weeks', 2)
            ->assertJsonPath('data.remaining', 0)
            ->assertJsonCount(2, 'data.created');

        $this->assertDatabaseCount('assignments', 2);
        $this->assertDatabaseCount('diaries', 2);
        $this->assertDatabaseCount('diary_weeks', 4);
        $this->assertDatabaseHas('diary_reviewers', ['user_id' => $this->tutor->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'assignment.created']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'diary.created']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'order.assignments_created']);

        $this->assertDatabaseHas('assignments', [
            'order_id' => $order->id,
            'student_id' => $students[0]->id,
            'institution_id' => $this->institution->id,
            'tutor_id' => $this->tutor->id,
        ]);
    }

    public function test_second_run_skips_already_assigned_rows(): void
    {
        $order = $this->signedOrder();
        $students = [$this->userWithRole('student'), $this->userWithRole('student')];
        $this->addSection($order, $students, $this->institution, $this->tutor);
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/assignments")
            ->assertCreated();

        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/assignments/preview")
            ->assertOk()
            ->assertJsonPath('data.summary.create', 0)
            ->assertJsonPath('data.summary.skip', 2)
            ->assertJsonPath('data.students.0.reason', 'already_assigned');

        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/assignments")
            ->assertCreated()
            ->assertJsonPath('data.summary.create', 0)
            ->assertJsonPath('data.remaining', 0);

        $this->assertDatabaseCount('assignments', 2);
    }

    public function test_fallback_fields_are_no_longer_accepted(): void
    {
        // Spec 123: rows always carry place and tutor, so the dialog
        // fallback is gone from the contract entirely.
        $order = $this->signedOrder();
        $student = $this->userWithRole('student');
        $this->addSection($order, [$student], $this->institution, $this->tutor);
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/assignments/preview", [
                'institution_id' => $this->institution->id,
                'tutor_id' => $this->tutor->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['institution_id', 'tutor_id']);
    }

    public function test_a_section_without_dates_is_skipped(): void
    {
        $order = $this->signedOrder();
        $student = $this->userWithRole('student');
        $this->addSection($order, [$student], $this->institution, $this->tutor, null, null);

        $this->actingAs($this->userWithRole('admin'))
            ->postJson("/api/v1/orders/{$order->id}/assignments/preview")
            ->assertOk()
            ->assertJsonPath('data.students.0.status', 'skip')
            ->assertJsonPath('data.students.0.reason', 'section_dates_missing');
    }

    public function test_a_duplicate_student_in_two_groups_is_created_once(): void
    {
        $order = $this->signedOrder();
        $student = $this->userWithRole('student');
        $this->addSection($order, [$student], $this->institution, $this->tutor);
        $this->addSection($order, [$student], $this->institution, $this->tutor);

        $this->actingAs($this->userWithRole('admin'))
            ->postJson("/api/v1/orders/{$order->id}/assignments/preview")
            ->assertOk()
            ->assertJsonPath('data.summary.create', 1)
            ->assertJsonPath('data.summary.skip', 1)
            ->assertJsonPath('data.students.1.reason', 'already_assigned');

        $this->actingAs($this->userWithRole('admin'))
            ->postJson("/api/v1/orders/{$order->id}/assignments")
            ->assertCreated()
            ->assertJsonPath('data.summary.create', 1);

        $this->assertDatabaseCount('assignments', 1);
    }

    public function test_overlaps_are_warnings_and_still_created(): void
    {
        $order = $this->signedOrder();
        $student = $this->userWithRole('student');
        $this->addSection($order, [$student], $this->institution, $this->tutor);

        $otherOrder = Order::factory()->create();
        $existing = Assignment::factory()->create([
            'order_id' => $otherOrder->id,
            'student_id' => $student->id,
            'institution_id' => $this->institution->id,
            'tutor_id' => $this->tutor->id,
        ]);
        Diary::factory()->create([
            'assignment_id' => $existing->id,
            'starts_on' => '2026-01-19',
            'ends_on' => '2026-02-01',
        ]);

        $this->actingAs($this->userWithRole('admin'))
            ->postJson("/api/v1/orders/{$order->id}/assignments/preview")
            ->assertOk()
            ->assertJsonPath('data.students.0.status', 'warning')
            ->assertJsonPath('data.students.0.reason', 'overlap_same_institution');

        $this->actingAs($this->userWithRole('admin'))
            ->postJson("/api/v1/orders/{$order->id}/assignments")
            ->assertCreated()
            ->assertJsonPath('data.summary.create', 1)
            ->assertJsonPath('data.summary.warning', 1);

        $this->assertDatabaseCount('assignments', 2);
    }

    public function test_draft_order_is_rejected_with_409(): void
    {
        $order = Order::factory()->create();
        $this->addSection($order, [$this->userWithRole('student')], $this->institution, $this->tutor);
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/assignments/preview")
            ->assertStatus(409)
            ->assertJsonPath('code', 'order_not_signed');

        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/assignments")
            ->assertStatus(409)
            ->assertJsonPath('code', 'order_not_signed');
    }

    public function test_actor_without_permission_is_forbidden(): void
    {
        $order = $this->signedOrder();
        $this->addSection($order, [$this->userWithRole('student')], $this->institution, $this->tutor);

        $this->actingAs($this->userWithRole('dean'))
            ->postJson("/api/v1/orders/{$order->id}/assignments/preview")
            ->assertForbidden();
    }

    public function test_out_of_scope_students_are_skipped_without_pii(): void
    {
        [$facultyA, $departmentA, , $groupA] = $this->academicUnit('Факультет А');
        [$facultyB, $departmentB, , $groupB] = $this->academicUnit('Факультет Б');

        $studentA = $this->reportStudent($facultyA, $departmentA, $groupA, 'Студент А');
        $studentB = $this->reportStudent($facultyB, $departmentB, $groupB, 'Студент Б');

        $order = $this->signedOrder(['faculty_id' => $facultyA->id]);
        $this->addSection($order, [$studentA, $studentB], $this->institution, $this->tutor);

        $dean = $this->userWithRole('dean', ['faculty_id' => $facultyA->id]);

        $this->actingAs($dean)
            ->postJson("/api/v1/orders/{$order->id}/assignments/preview")
            ->assertOk()
            ->assertJsonPath('data.summary.create', 1)
            ->assertJsonPath('data.summary.skip', 1)
            ->assertJsonPath('data.students.1.reason', 'out_of_scope')
            ->assertJsonPath('data.students.1.student', null);
    }

    public function test_planner_codes_cover_non_student_inactive_and_inactive_tutor(): void
    {
        $order = $this->signedOrder();
        $teacherRow = $this->userWithRole('teacher');
        $blockedStudent = $this->userWithRole('student', ['status' => 'blocked']);
        $student = $this->userWithRole('student');
        $blockedTutor = $this->userWithRole('teacher', ['status' => 'blocked']);

        $this->addSection($order, [$teacherRow], $this->institution, $this->tutor);
        $this->addSection($order, [$blockedStudent], $this->institution, $this->tutor);
        $this->addSection($order, [$student], $this->institution, $blockedTutor);

        $this->actingAs($this->userWithRole('admin'))
            ->postJson("/api/v1/orders/{$order->id}/assignments/preview")
            ->assertOk()
            ->assertJsonPath('data.students.0.reason', 'not_a_student')
            ->assertJsonPath('data.students.0.student', null)
            ->assertJsonPath('data.students.1.reason', 'inactive_student')
            ->assertJsonPath('data.students.1.student', null)
            ->assertJsonPath('data.students.2.reason', 'tutor_not_active');
    }

    public function test_duplicate_student_creates_a_later_complete_row_after_a_skipped_one(): void
    {
        $order = $this->signedOrder();
        $student = $this->userWithRole('student');

        // First row has a blocked tutor and is skipped; the second row for
        // the same student is complete and must still create it.
        $blockedTutor = $this->userWithRole('teacher');
        $blockedTutor->forceFill(['status' => 'blocked'])->save();
        $this->addSection($order, [$student], $this->institution, $blockedTutor);
        $this->addSection($order, [$student], $this->institution, $this->tutor);

        $this->actingAs($this->userWithRole('admin'))
            ->postJson("/api/v1/orders/{$order->id}/assignments/preview")
            ->assertOk()
            ->assertJsonPath('data.students.0.reason', 'tutor_not_active')
            ->assertJsonPath('data.students.1.status', 'create');

        $this->actingAs($this->userWithRole('admin'))
            ->postJson("/api/v1/orders/{$order->id}/assignments")
            ->assertCreated()
            ->assertJsonPath('data.summary.create', 1);

        $this->assertDatabaseCount('assignments', 1);
    }

    public function test_overlap_reason_prefers_same_institution_when_other_overlaps_exist(): void
    {
        $order = $this->signedOrder();
        $student = $this->userWithRole('student');
        $this->addSection($order, [$student], $this->institution, $this->tutor);

        $otherInstitution = Institution::factory()->create();

        // Created first (lower id), so a naive "first overlap" lookup would
        // report the other institution.
        foreach ([$otherInstitution, $this->institution] as $institution) {
            $existing = Assignment::factory()->create([
                'order_id' => Order::factory()->create()->id,
                'student_id' => $student->id,
                'institution_id' => $institution->id,
                'tutor_id' => $this->tutor->id,
            ]);
            Diary::factory()->create([
                'assignment_id' => $existing->id,
                'starts_on' => '2026-01-19',
                'ends_on' => '2026-02-01',
            ]);
        }

        $this->actingAs($this->userWithRole('admin'))
            ->postJson("/api/v1/orders/{$order->id}/assignments/preview")
            ->assertOk()
            ->assertJsonPath('data.students.0.status', 'warning')
            ->assertJsonPath('data.students.0.reason', 'overlap_same_institution');
    }

    public function test_out_of_scope_actor_cannot_read_the_signed_state(): void
    {
        [$facultyA] = $this->academicUnit('Факультет А');
        [$facultyB] = $this->academicUnit('Факультет Б');

        $signed = $this->signedOrder(['faculty_id' => $facultyA->id]);
        $this->addSection($signed, [$this->userWithRole('student')], $this->institution, $this->tutor);

        $draft = Order::factory()->create(['faculty_id' => $facultyA->id]);
        $this->addSection($draft, [$this->userWithRole('student')], $this->institution, $this->tutor);

        $dean = $this->userWithRole('dean', ['faculty_id' => $facultyB->id]);

        // Both are 403: a foreign actor must not learn draft vs signed from a
        // 409 `order_not_signed`.
        $this->actingAs($dean)
            ->postJson("/api/v1/orders/{$signed->id}/assignments/preview")
            ->assertForbidden();

        $this->actingAs($dean)
            ->postJson("/api/v1/orders/{$draft->id}/assignments/preview")
            ->assertForbidden();

        $this->actingAs($dean)
            ->postJson("/api/v1/orders/{$draft->id}/assignments")
            ->assertForbidden();

        // Scope runs before validation: a foreign order with an invalid
        // section id must not answer 422 first.
        $this->actingAs($dean)
            ->postJson("/api/v1/orders/{$signed->id}/assignments/preview", [
                'section_id' => 999999,
            ])
            ->assertForbidden();
    }

    public function test_apply_weeks_is_the_longest_section_range_not_a_sum(): void
    {
        $order = $this->signedOrder();
        // 7 days → 1 week; 14 days → 2 weeks.
        $this->addSection($order, [$this->userWithRole('student')], $this->institution, $this->tutor, '2026-01-19', '2026-01-25');
        $this->addSection($order, [$this->userWithRole('student')], $this->institution, $this->tutor, '2026-02-02', '2026-02-15');

        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/assignments/preview")
            ->assertOk()
            ->assertJsonPath('data.summary.weeks', 2);

        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/assignments")
            ->assertCreated()
            ->assertJsonPath('data.summary.weeks', 2);
    }

    public function test_apply_is_batched_at_one_hundred_ready_rows(): void
    {
        $order = $this->signedOrder();
        $students = [];

        for ($i = 0; $i < 101; $i++) {
            $students[] = $this->userWithRole('student');
        }

        $this->addSection(
            $order,
            $students,
            $this->institution,
            $this->tutor,
            '2026-01-19',
            '2026-01-25',
        );

        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/assignments")
            ->assertCreated()
            ->assertJsonPath('data.summary.create', 100)
            ->assertJsonPath('data.remaining', 1);

        $this->assertDatabaseCount('assignments', 100);

        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/assignments")
            ->assertCreated()
            ->assertJsonPath('data.summary.create', 1)
            ->assertJsonPath('data.remaining', 0);

        $this->assertDatabaseCount('assignments', 101);
        $this->assertDatabaseCount('diaries', 101);
    }
}
