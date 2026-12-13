<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use App\Models\Assignment;
use App\Models\Diary;
use App\Models\Institution;
use App\Models\Order;
use App\Models\User;
use App\Support\DataScope;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesReportData;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class ScopedWriteTest extends TestCase
{
    use CreatesReportData;
    use CreatesUsers;
    use RefreshDatabase;

    private User $admin;

    private User $tutor;

    private User $studentA;

    private User $studentB;

    private User $staffA;

    private User $staffB;

    private User $deanA;

    private Order $orderA;

    private Order $orderB;

    private Order $orderStaffA;

    private Institution $institution;

    private Diary $diaryA;

    private Diary $diaryB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        [$facultyA, $departmentA, , $groupA] = $this->academicUnit('Факультет А');
        [$facultyB, $departmentB, , $groupB] = $this->academicUnit('Факультет Б');

        $this->admin = $this->userWithRole('admin');
        $this->tutor = $this->userWithRole('teacher');
        $this->studentA = $this->reportStudent($facultyA, $departmentA, $groupA, 'Студент А');
        $this->studentB = $this->reportStudent($facultyB, $departmentB, $groupB, 'Студент Б');

        $this->staffA = $this->userWithRole('department_staff', ['department_id' => $departmentA->id]);
        $this->staffB = $this->userWithRole('department_staff', ['department_id' => $departmentB->id]);
        $this->deanA = $this->userWithRole('dean', ['faculty_id' => $facultyA->id]);

        $this->institution = Institution::factory()->create(['name' => 'ТОО Основная']);
        $this->orderA = Order::factory()->create([
            'number' => 'A-1',
            'faculty_id' => $facultyA->id,
            'department_id' => $departmentA->id,
        ]);
        $this->orderB = Order::factory()->create([
            'number' => 'B-1',
            'faculty_id' => $facultyB->id,
            'department_id' => $departmentB->id,
        ]);
        $this->orderStaffA = Order::factory()->create([
            'number' => 'A-2',
            'faculty_id' => $facultyA->id,
            'department_id' => $departmentA->id,
        ]);

        $this->diaryA = $this->reportDiary(
            $this->studentA,
            $this->tutor,
            order: $this->orderA,
            institution: $this->institution,
        );
        $this->diaryB = $this->reportDiary(
            $this->studentB,
            $this->tutor,
            order: $this->orderB,
            institution: $this->institution,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function assignmentPayload(int $studentId): array
    {
        return [
            'order_id' => $this->orderStaffA->id,
            'student_id' => $studentId,
            'institution_id' => $this->institution->id,
            'tutor_id' => $this->tutor->id,
            'starts_on' => '2026-03-02',
            'ends_on' => '2026-03-15',
        ];
    }

    public function test_department_staff_creates_and_manages_orders(): void
    {
        $id = $this->actingAs($this->staffA)
            ->postJson('/api/v1/orders', ['number' => 'S-1'])
            ->assertCreated()
            ->assertJsonPath('data.can_delete', true)
            ->json('data.id');

        $this->actingAs($this->staffA)
            ->getJson('/api/v1/orders')
            ->assertOk()
            ->assertJsonFragment(['id' => $id, 'number' => 'S-1']);

        $this->actingAs($this->staffA)
            ->patchJson("/api/v1/orders/{$id}", ['number' => 'S-2'])
            ->assertOk()
            ->assertJsonPath('data.number', 'S-2');

        $this->assertDatabaseHas('audit_logs', ['action' => 'order.created']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'order.updated']);

        $this->actingAs($this->staffA)
            ->deleteJson("/api/v1/orders/{$id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('orders', ['id' => $id]);
    }

    public function test_department_staff_cannot_create_an_order_for_another_department(): void
    {
        $this->actingAs($this->staffA)
            ->postJson('/api/v1/orders', [
                'type' => 'direction',
                'department_id' => $this->staffB->department_id,
                'academic_year' => '2025-2026',
                'title' => 'Тест',
                'preamble' => 'БҰЙЫРАМЫН:',
                'signatory_label' => 'Ректор',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('department_id');
    }

    public function test_order_write_is_scoped_and_denied_for_foreign_departments(): void
    {
        $this->actingAs($this->staffA)
            ->patchJson("/api/v1/orders/{$this->orderB->id}", ['number' => 'B-2'])
            ->assertForbidden();

        $this->actingAs($this->deanA)
            ->postJson('/api/v1/orders', ['number' => 'DEAN-1'])
            ->assertForbidden();

        $this->actingAs($this->deanA)
            ->patchJson("/api/v1/orders/{$this->orderB->id}", ['number' => 'B-3'])
            ->assertForbidden();

        $reader = $this->userWithPermissions(['orders.view']);

        $this->actingAs($reader)
            ->postJson('/api/v1/orders', ['number' => 'READER-1'])
            ->assertForbidden();

        $this->actingAs($reader)
            ->patchJson("/api/v1/orders/{$this->orderB->id}", ['number' => 'B-4'])
            ->assertForbidden();
    }

    public function test_view_all_does_not_grant_order_write(): void
    {
        $reader = $this->userWithPermissions(['orders.view', 'orders.view_all']);

        $this->actingAs($reader)
            ->getJson("/api/v1/orders/{$this->orderB->id}")
            ->assertOk();

        $this->actingAs($reader)
            ->patchJson("/api/v1/orders/{$this->orderB->id}", ['number' => 'B-2'])
            ->assertForbidden();

        $this->actingAs($reader)
            ->postJson('/api/v1/orders', ['number' => 'READER-1'])
            ->assertForbidden();
    }

    public function test_institutions_are_a_shared_staff_reference(): void
    {
        $id = $this->actingAs($this->staffA)
            ->postJson('/api/v1/institutions', ['name' => 'ТОО Новая'])
            ->assertCreated()
            ->assertJsonPath('data.can_delete', true)
            ->json('data.id');

        $this->actingAs($this->staffB)
            ->patchJson("/api/v1/institutions/{$id}", ['name' => 'ТОО Обновлённая'])
            ->assertOk()
            ->assertJsonPath('data.name', 'ТОО Обновлённая');

        $this->assertDatabaseHas('audit_logs', ['action' => 'institution.created']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'institution.updated']);

        $this->actingAs($this->deanA)
            ->patchJson("/api/v1/institutions/{$id}", ['name' => 'ТОО Декана'])
            ->assertForbidden();

        $reader = $this->userWithPermissions(['orders.view']);

        $this->actingAs($reader)
            ->patchJson("/api/v1/institutions/{$id}", ['name' => 'ТОО Читателя'])
            ->assertForbidden();

        $this->actingAs($this->staffA)
            ->deleteJson("/api/v1/institutions/{$this->institution->id}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'reference_in_use');
    }

    public function test_assignments_are_scoped_by_student_department(): void
    {
        $id = $this->actingAs($this->staffA)
            ->postJson('/api/v1/assignments', $this->assignmentPayload($this->studentA->id))
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($this->staffA)
            ->postJson('/api/v1/assignments', $this->assignmentPayload($this->studentB->id))
            ->assertForbidden();

        $this->actingAs($this->staffA)
            ->patchJson("/api/v1/assignments/{$id}", ['institution_id' => Institution::factory()->create()->id])
            ->assertOk();

        $this->actingAs($this->staffA)
            ->patchJson("/api/v1/assignments/{$this->diaryB->assignment_id}", [
                'institution_id' => $this->institution->id,
            ])
            ->assertForbidden();

        $this->actingAs($this->staffA)
            ->deleteJson("/api/v1/assignments/{$this->diaryB->assignment_id}")
            ->assertForbidden();

        $this->actingAs($this->staffA)
            ->deleteJson("/api/v1/assignments/{$id}")
            ->assertNoContent();
    }

    public function test_assignment_edits_are_open_after_activity_but_delete_is_admin_only(): void
    {
        $assignment = Assignment::query()->findOrFail($this->diaryA->assignment_id);

        $this->reportWeek($this->diaryA, 1, 'submitted');

        $this->actingAs($this->staffA)
            ->patchJson("/api/v1/assignments/{$assignment->id}", [
                'institution_id' => Institution::factory()->create()->id,
            ])
            ->assertOk();

        $this->actingAs($this->staffA)
            ->patchJson("/api/v1/assignments/{$assignment->id}", [
                'starts_on' => '2026-01-05',
                'ends_on' => '2026-01-25',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['starts_on', 'ends_on']);

        $this->actingAs($this->staffA)
            ->deleteJson("/api/v1/assignments/{$assignment->id}")
            ->assertForbidden()
            ->assertJsonPath('code', 'assignment_locked');

        $this->actingAs($this->admin)
            ->patchJson("/api/v1/assignments/{$assignment->id}", [
                'institution_id' => Institution::factory()->create()->id,
            ])
            ->assertOk();

        $this->actingAs($this->admin)
            ->deleteJson("/api/v1/assignments/{$assignment->id}")
            ->assertNoContent();
    }

    public function test_blocked_tutor_does_not_block_scoped_assignment_edits(): void
    {
        $assignment = Assignment::query()->findOrFail($this->diaryA->assignment_id);

        $this->tutor->forceFill(['status' => 'blocked'])->save();

        $this->actingAs($this->staffA)
            ->patchJson("/api/v1/assignments/{$assignment->id}", [
                'institution_id' => Institution::factory()->create()->id,
                'tutor_id' => $this->tutor->id,
            ])
            ->assertOk();

        $blockedReplacement = $this->userWithRole('teacher');
        $blockedReplacement->forceFill(['status' => 'blocked'])->save();

        $this->actingAs($this->staffA)
            ->patchJson("/api/v1/assignments/{$assignment->id}", [
                'tutor_id' => $blockedReplacement->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('tutor_id');

        $this->assertDatabaseHas('assignments', [
            'id' => $assignment->id,
            'tutor_id' => $this->tutor->id,
        ]);
    }

    public function test_bulk_assignment_skips_out_of_scope_students(): void
    {
        $order = Order::factory()->create([
            'number' => 'C-1',
            'faculty_id' => $this->staffA->faculty_id,
            'department_id' => $this->staffA->department_id,
        ]);

        $payload = [
            'order_id' => $order->id,
            'institution_id' => $this->institution->id,
            'tutor_id' => $this->tutor->id,
            'starts_on' => '2026-05-04',
            'ends_on' => '2026-05-17',
            'student_ids' => [$this->studentA->id, $this->studentB->id],
        ];

        $preview = $this->actingAs($this->staffA)
            ->postJson('/api/v1/assignments/bulk/preview', $payload)
            ->assertOk()
            ->json('data');

        $this->assertSame(1, $preview['summary']['create']);
        $this->assertSame(1, $preview['summary']['skip']);
        $this->assertSame('out_of_scope', $preview['students'][1]['reason']);

        $result = $this->actingAs($this->staffA)
            ->postJson('/api/v1/assignments/bulk', $payload)
            ->assertCreated()
            ->json('data');

        $this->assertCount(1, $result['created']);
        $this->assertSame('out_of_scope', $result['skipped'][0]['reason']);
        $this->assertDatabaseMissing('assignments', [
            'order_id' => $order->id,
            'student_id' => $this->studentB->id,
        ]);
    }

    public function test_diary_actions_are_scoped_to_the_department(): void
    {
        $managerA = $this->userWithPermissions(
            ['diaries.view', 'diaries.manage'],
            ['department_id' => $this->staffA->department_id],
        );

        $weekA = $this->reportWeek($this->diaryA, 1, 'submitted');
        $weekB = $this->reportWeek($this->diaryB, 1, 'submitted');

        $this->actingAs($managerA)
            ->postJson("/api/v1/diary-weeks/{$weekA->id}/check", ['reviewer_comment' => 'Ок'])
            ->assertOk();

        $this->actingAs($managerA)
            ->postJson("/api/v1/diary-weeks/{$weekB->id}/check", ['reviewer_comment' => 'Чужой'])
            ->assertForbidden();

        $external = $this->userWithRole('external_reviewer');

        $this->actingAs($managerA)
            ->postJson("/api/v1/diaries/{$this->diaryA->id}/reviewers", ['user_id' => $external->id])
            ->assertCreated();

        $this->actingAs($managerA)
            ->postJson("/api/v1/diaries/{$this->diaryB->id}/reviewers", ['user_id' => $external->id])
            ->assertForbidden();

        $this->actingAs($managerA)
            ->getJson("/api/v1/diaries/{$this->diaryA->id}")
            ->assertOk()
            ->assertJsonPath('data.can_manage', true);
    }

    public function test_resources_expose_write_flags(): void
    {
        $empty = Order::factory()->create([
            'number' => 'EMPTY-1',
            'faculty_id' => $this->staffA->faculty_id,
            'department_id' => $this->staffA->department_id,
        ]);

        $this->actingAs($this->staffA)
            ->getJson("/api/v1/orders/{$empty->id}")
            ->assertOk()
            ->assertJsonPath('data.can_delete', true);

        $this->actingAs($this->staffA)
            ->getJson("/api/v1/orders/{$this->orderA->id}")
            ->assertOk()
            ->assertJsonPath('data.can_delete', false);

        $this->actingAs($this->staffA)
            ->getJson('/api/v1/assignments')
            ->assertOk()
            ->assertJsonPath('data.0.can_update', true)
            ->assertJsonPath('data.0.can_delete', true);

        $this->actingAs($this->staffA)
            ->getJson("/api/v1/institutions/{$this->institution->id}")
            ->assertOk()
            ->assertJsonPath('data.can_delete', false);
    }

    public function test_write_predicates_ignore_view_all(): void
    {
        $this->grantRolePermission($this->deanA, [
            'users.view_all',
            'diaries.view_all',
            'orders.view_all',
        ]);

        $this->assertTrue(DataScope::canViewUser($this->deanA, $this->studentB));
        $this->assertFalse(DataScope::canManageStudent($this->deanA, $this->studentB));
        $this->assertTrue(DataScope::canViewDiary($this->deanA, $this->diaryB));
        $this->assertFalse(DataScope::canManageDiary($this->deanA, $this->diaryB));

        $this->assertTrue(DataScope::isGlobalAdmin($this->admin));
        $this->assertTrue(DataScope::canManageStudent($this->admin, $this->studentB));
        $this->assertTrue(DataScope::hasWritePlacement($this->staffA));
        $this->assertFalse(DataScope::hasWritePlacement($this->userWithRole('teacher')));
    }
}
