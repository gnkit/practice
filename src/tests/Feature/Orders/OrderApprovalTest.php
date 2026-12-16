<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use App\Enums\OrderStatus;
use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Group;
use App\Models\Institution;
use App\Models\Order;
use App\Models\OrderApproval;
use App\Models\OrderGroup;
use App\Models\OrderGroupStudent;
use App\Models\OrderSection;
use App\Models\Role;
use App\Models\User;
use App\Notifications\OrderWorkflowNotification;
use App\Services\Orders\OrderApprovalRoute;
use App\Services\Orders\OrderApprovalService;
use App\Services\Orders\OrderDocumentService;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class OrderApprovalTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    private Faculty $faculty;

    private Department $department;

    private User $staff;

    private User $head;

    private User $dean;

    private User $office;

    private User $rector;

    private User $viceRector;

    private User $teacher;

    private User $student;

    private Institution $institution;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->faculty = Faculty::factory()->create();
        $this->department = Department::factory()->create(['faculty_id' => $this->faculty->id]);
        $this->staff = $this->userWithRole('department_staff', [
            'faculty_id' => $this->faculty->id,
            'department_id' => $this->department->id,
        ]);
        $this->head = $this->userWithRole('department_head', [
            'faculty_id' => $this->faculty->id,
            'department_id' => $this->department->id,
        ]);
        $this->dean = $this->userWithRole('dean', ['faculty_id' => $this->faculty->id]);
        $this->office = $this->userWithRole('academic_office');
        $this->rector = $this->userWithRole('rector');
        $this->viceRector = $this->userWithRole('vice_rector');
        $this->teacher = $this->userWithRole('teacher');
        $this->student = $this->userWithRole('student', [
            'faculty_id' => $this->faculty->id,
            'department_id' => $this->department->id,
        ]);
        $this->institution = Institution::factory()->create();
    }

    /**
     * @param  list<array{role: string, user_id: int|null}>  $route
     */
    private function order(array $route, array $overrides = []): Order
    {
        $order = Order::factory()->create(array_merge([
            'faculty_id' => $this->faculty->id,
            'department_id' => $this->department->id,
            'author_id' => $this->staff->id,
            'title' => 'Заголовок приказа',
            'preamble' => 'БҰЙЫРАМЫН:',
            'signatory_label' => 'Ректор',
            'academic_year' => '2025-2026',
            'approval_route' => $route,
        ], $overrides));

        $section = OrderSection::factory()->create([
            'order_id' => $order->id,
            'number_label' => '1',
            'body' => 'Практика',
            'starts_on' => '2026-01-19',
            'ends_on' => '2026-05-01',
        ]);
        $group = OrderGroup::factory()->create([
            'order_section_id' => $section->id,
            'group_id' => Group::factory()->create()->id,
        ]);
        OrderGroupStudent::factory()->create([
            'order_group_id' => $group->id,
            'student_id' => $this->student->id,
            'institution_id' => $this->institution->id,
            'tutor_id' => $this->teacher->id,
            'place_label' => 'Школа',
            'supervisor_label' => 'Учитель',
        ]);

        return $order->refresh();
    }

    /** @return list<array{role: string, user_id: int}> */
    private function fullRoute(bool $withViceRector = false): array
    {
        $steps = [
            ['role' => 'department_head', 'user_id' => $this->head->id],
            ['role' => 'dean', 'user_id' => $this->dean->id],
        ];

        if ($withViceRector) {
            $steps[] = ['role' => 'vice_rector', 'user_id' => $this->viceRector->id];
        }

        $steps[] = ['role' => 'academic_office', 'user_id' => $this->office->id];
        $steps[] = ['role' => 'rector', 'user_id' => $this->rector->id];

        return $steps;
    }

    public function test_full_chain_walks_head_dean_office_rector_to_signed(): void
    {
        $order = $this->order($this->fullRoute());

        $this->actingAs($this->staff)
            ->postJson("/api/v1/orders/{$order->id}/submit")
            ->assertOk()
            ->assertJsonPath('data.status', 'on_approval')
            ->assertJsonPath('data.approval_round', 1)
            ->assertJsonPath('data.current_approver_role', 'department_head');

        $this->assertDatabaseCount('order_approvals', 4);

        $this->actingAs($this->head)
            ->postJson("/api/v1/orders/{$order->id}/approve", ['comment' => 'ok'])
            ->assertOk()
            ->assertJsonPath('data.status', 'on_approval')
            ->assertJsonPath('data.current_approver_role', 'dean');

        $this->actingAs($this->dean)
            ->postJson("/api/v1/orders/{$order->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.current_approver_role', 'academic_office');

        $this->actingAs($this->office)
            ->postJson("/api/v1/orders/{$order->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.can_sign', false);

        $this->actingAs($this->rector)
            ->postJson("/api/v1/orders/{$order->id}/sign", [
                'number' => '700',
                'registered_at' => '2026-12-16',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'signed')
            ->assertJsonPath('data.number', '700');

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'signed']);
        $this->assertDatabaseCount('order_approvals', 4);
    }

    public function test_disabled_vice_rector_is_absent_and_previous_enabled_step_signs(): void
    {
        $route = [
            ['role' => 'department_head', 'user_id' => $this->head->id],
            ['role' => 'dean', 'user_id' => $this->dean->id],
            ['role' => 'academic_office', 'user_id' => $this->office->id],
        ];
        $order = $this->order($route);

        $this->actingAs($this->staff)->postJson("/api/v1/orders/{$order->id}/submit")->assertOk();
        $this->assertDatabaseMissing('order_approvals', ['role' => 'vice_rector']);

        $this->actingAs($this->head)->postJson("/api/v1/orders/{$order->id}/approve")->assertOk();
        $this->actingAs($this->dean)->postJson("/api/v1/orders/{$order->id}/approve")->assertOk();

        $this->assertSame(OrderStatus::Approved, $order->fresh()->status);

        $this->actingAs($this->office)
            ->postJson("/api/v1/orders/{$order->id}/sign", [
                'number' => '701',
                'registered_at' => '2026-12-16',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'signed');
    }

    public function test_only_signer_route_goes_straight_to_approved(): void
    {
        $order = $this->order([
            ['role' => 'rector', 'user_id' => $this->rector->id],
        ]);

        $this->actingAs($this->staff)
            ->postJson("/api/v1/orders/{$order->id}/submit")
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $this->actingAs($this->rector)
            ->postJson("/api/v1/orders/{$order->id}/sign", [
                'number' => '702',
                'registered_at' => '2026-12-16',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'signed');
    }

    public function test_orders_register_is_not_an_alternative_signer_when_rector_is_last(): void
    {
        $order = $this->order($this->fullRoute());
        $this->actingAs($this->staff)->postJson("/api/v1/orders/{$order->id}/submit")->assertOk();
        OrderApproval::query()
            ->where('order_id', $order->id)
            ->whereIn('role', ['department_head', 'dean', 'academic_office'])
            ->update(['decision' => 'approved', 'decided_at' => now()]);
        $order->forceFill(['status' => OrderStatus::Approved])->save();

        $this->actingAs($this->office)
            ->postJson("/api/v1/orders/{$order->id}/sign", [
                'number' => '703',
                'registered_at' => '2026-12-16',
            ])
            ->assertForbidden();
    }

    public function test_wrong_user_and_wrong_step_are_rejected(): void
    {
        $order = $this->order($this->fullRoute(true));
        $this->actingAs($this->staff)->postJson("/api/v1/orders/{$order->id}/submit")->assertOk();

        $this->actingAs($this->dean)
            ->postJson("/api/v1/orders/{$order->id}/approve")
            ->assertForbidden();

        $this->actingAs($this->viceRector)
            ->postJson("/api/v1/orders/{$order->id}/approve")
            ->assertForbidden();

        $this->actingAs($this->student)
            ->postJson("/api/v1/orders/{$order->id}/approve")
            ->assertForbidden();
    }

    public function test_return_by_an_assigned_approver_and_resubmit_opens_next_round(): void
    {
        $order = $this->order($this->fullRoute());
        $this->actingAs($this->staff)->postJson("/api/v1/orders/{$order->id}/submit")->assertOk();

        $this->actingAs($this->head)
            ->postJson("/api/v1/orders/{$order->id}/return", ['comment' => 'Исправьте состав'])
            ->assertOk()
            ->assertJsonPath('data.status', 'draft');

        $this->actingAs($this->staff)
            ->postJson("/api/v1/orders/{$order->id}/submit")
            ->assertOk()
            ->assertJsonPath('data.approval_round', 2)
            ->assertJsonPath('data.current_approver_role', 'department_head');

        $this->assertSame(2, OrderApproval::query()->where('order_id', $order->id)->max('round'));
        $this->assertDatabaseHas('order_approvals', [
            'order_id' => $order->id,
            'round' => 1,
            'step' => 1,
            'decision' => 'returned',
        ]);
    }

    public function test_return_by_a_future_step_approver_marks_the_current_pending_row(): void
    {
        $order = $this->order($this->fullRoute());
        $this->actingAs($this->staff)->postJson("/api/v1/orders/{$order->id}/submit")->assertOk();

        $this->actingAs($this->dean)
            ->postJson("/api/v1/orders/{$order->id}/return", ['comment' => 'Нужно уточнить состав'])
            ->assertOk()
            ->assertJsonPath('data.status', 'draft');

        $this->assertDatabaseHas('order_approvals', [
            'order_id' => $order->id,
            'round' => 1,
            'step' => 1,
            'role' => 'department_head',
            'decision' => 'returned',
            'user_id' => $this->head->id,
            'acted_by_id' => $this->dean->id,
            'comment' => 'Нужно уточнить состав',
        ]);
    }

    public function test_return_requires_a_five_character_comment(): void
    {
        $order = $this->order($this->fullRoute());
        $this->actingAs($this->staff)->postJson("/api/v1/orders/{$order->id}/submit")->assertOk();

        $this->actingAs($this->head)
            ->postJson("/api/v1/orders/{$order->id}/return", ['comment' => 'no'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('comment');
    }

    public function test_author_withdraws_on_approval_without_reason(): void
    {
        $order = $this->order($this->fullRoute());
        $this->actingAs($this->staff)->postJson("/api/v1/orders/{$order->id}/submit")->assertOk();

        $this->actingAs($this->staff)
            ->postJson("/api/v1/orders/{$order->id}/withdraw")
            ->assertOk()
            ->assertJsonPath('data.status', 'draft');

        $this->assertDatabaseCount('order_approvals', 4);
        $this->assertDatabaseMissing('order_approvals', ['order_id' => $order->id, 'decision' => 'pending']);

        $this->actingAs($this->staff)
            ->postJson("/api/v1/orders/{$order->id}/submit")
            ->assertOk()
            ->assertJsonPath('data.approval_round', 2);
    }

    public function test_reopen_is_allowed_only_to_academic_office_and_admin(): void
    {
        $order = $this->order($this->fullRoute());
        $this->actingAs($this->staff)->postJson("/api/v1/orders/{$order->id}/submit")->assertOk();
        OrderApproval::query()->where('order_id', $order->id)->update([
            'decision' => 'approved',
            'decided_at' => now(),
        ]);
        $order->forceFill(['status' => OrderStatus::Approved])->save();

        $this->actingAs($this->staff)
            ->postJson("/api/v1/orders/{$order->id}/reopen", ['reason' => 'Нужно исправить'])
            ->assertForbidden();

        $this->actingAs($this->office)
            ->postJson("/api/v1/orders/{$order->id}/reopen", ['reason' => 'no'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reason');

        $this->actingAs($this->office)
            ->postJson("/api/v1/orders/{$order->id}/reopen", ['reason' => 'Нужно исправить'])
            ->assertOk()
            ->assertJsonPath('data.status', 'draft');

        $this->actingAs($this->staff)
            ->postJson("/api/v1/orders/{$order->id}/submit")
            ->assertOk()
            ->assertJsonPath('data.approval_round', 2);
    }

    public function test_admin_reverts_signature_one_step_and_re_sign_works(): void
    {
        $order = $this->order([
            ['role' => 'rector', 'user_id' => $this->rector->id],
        ]);
        $this->actingAs($this->staff)->postJson("/api/v1/orders/{$order->id}/submit")->assertOk();
        $this->actingAs($this->rector)
            ->postJson("/api/v1/orders/{$order->id}/sign", [
                'number' => '710',
                'registered_at' => '2026-12-16',
            ])
            ->assertOk();

        $this->actingAs($this->office)
            ->postJson("/api/v1/orders/{$order->id}/revert-sign")
            ->assertForbidden();

        $this->actingAs($this->head)
            ->postJson("/api/v1/orders/{$order->id}/revert-sign")
            ->assertForbidden();

        $admin = $this->userWithRole('admin');
        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/revert-sign")
            ->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.number', '710');

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'approved']);
        $this->assertDatabaseHas('order_approvals', [
            'order_id' => $order->id,
            'round' => 1,
            'decision' => 'pending',
            'acted_by_id' => null,
            'acted_by_name' => null,
            'decided_at' => null,
            'comment' => null,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'order.signature_reverted',
        ]);

        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/revert-sign")
            ->assertForbidden();

        $this->actingAs($this->rector)
            ->postJson("/api/v1/orders/{$order->id}/sign", [
                'number' => '711',
                'registered_at' => '2026-12-17',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'signed')
            ->assertJsonPath('data.number', '711');

        $this->assertDatabaseCount('order_approvals', 1);
        $this->assertDatabaseCount('assignments', 0);
    }

    public function test_reopen_is_rejected_with_assignments_and_clears_the_number_draft(): void
    {
        $order = $this->order([
            ['role' => 'rector', 'user_id' => $this->rector->id],
        ]);
        $this->actingAs($this->staff)->postJson("/api/v1/orders/{$order->id}/submit")->assertOk();
        $this->actingAs($this->rector)
            ->postJson("/api/v1/orders/{$order->id}/sign", [
                'number' => '720',
                'registered_at' => '2026-12-16',
            ])
            ->assertOk();

        $assignment = Assignment::factory()->create([
            'order_id' => $order->id,
            'student_id' => $this->student->id,
            'institution_id' => $this->institution->id,
            'tutor_id' => $this->teacher->id,
        ]);

        $admin = $this->userWithRole('admin');
        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/revert-sign")
            ->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.number', '720');

        $this->actingAs($this->office)
            ->postJson("/api/v1/orders/{$order->id}/reopen", ['reason' => 'Нужно исправить'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'order_has_assignments');

        $this->assertSame(OrderStatus::Approved, $order->fresh()->status);
        $this->assertSame('720', $order->fresh()->number);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'order.reopened']);

        $assignment->delete();

        $this->actingAs($this->office)
            ->postJson("/api/v1/orders/{$order->id}/reopen", ['reason' => 'Нужно исправить'])
            ->assertOk()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.number', null)
            ->assertJsonPath('data.registered_at', null);

        /** @var AuditLog $audit */
        $audit = AuditLog::query()
            ->where('action', 'order.reopened')
            ->where('entity_id', $order->id)
            ->latest('id')
            ->firstOrFail();

        $this->assertSame('720', $audit->before['number'] ?? null);
        $this->assertSame('2026-12-16', $audit->before['registered_at'] ?? null);
        $this->assertSame('Нужно исправить', $audit->after['reason'] ?? null);

        $this->actingAs($this->staff)
            ->postJson("/api/v1/orders/{$order->id}/submit")
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $this->actingAs($this->rector)
            ->postJson("/api/v1/orders/{$order->id}/sign", [
                'number' => '721',
                'registered_at' => '2026-12-17',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'signed')
            ->assertJsonPath('data.number', '721');
    }

    public function test_sign_with_a_number_taken_concurrently_returns_a_validation_error(): void
    {
        $first = $this->order([
            ['role' => 'rector', 'user_id' => $this->rector->id],
        ]);
        $second = $this->order([
            ['role' => 'rector', 'user_id' => $this->rector->id],
        ]);
        $originalNumber = $second->number;

        $this->actingAs($this->staff)->postJson("/api/v1/orders/{$first->id}/submit")->assertOk();
        $this->actingAs($this->staff)->postJson("/api/v1/orders/{$second->id}/submit")->assertOk();

        $this->actingAs($this->rector)
            ->postJson("/api/v1/orders/{$first->id}/sign", [
                'number' => '801',
                'registered_at' => '2026-12-16',
            ])
            ->assertOk();

        try {
            app(OrderApprovalService::class)->sign($second, $this->rector, [
                'number' => '801',
                'registered_at' => '2026-12-16',
            ]);

            $this->fail('Expected a validation error for the duplicate number.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('number', $exception->errors());
        }

        $this->assertSame(OrderStatus::Approved, $second->fresh()->status);
        $this->assertSame($originalNumber, $second->fresh()->number);
        $this->assertNull($second->fresh()->registered_at);
        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'order.signed',
            'entity_id' => $second->id,
        ]);
        $this->assertDatabaseHas('order_approvals', [
            'order_id' => $second->id,
            'decision' => 'pending',
        ]);
    }

    public function test_submit_route_validation_rejects_bad_routes(): void
    {
        $withoutSteps = $this->order([]);
        $this->actingAs($this->staff)
            ->postJson("/api/v1/orders/{$withoutSteps->id}/submit")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('approval_route');

        $wrongRole = $this->order([
            ['role' => 'rector', 'user_id' => $this->teacher->id],
        ]);
        $this->actingAs($this->staff)
            ->postJson("/api/v1/orders/{$wrongRole->id}/submit")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('approval_route.0.user_id');

        $missingDept = $this->order($this->fullRoute(), ['department_id' => null]);
        $this->actingAs($this->userWithRole('admin'))
            ->postJson("/api/v1/orders/{$missingDept->id}/submit")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('department_id');
    }

    public function test_document_prints_approval_sheet_and_signer_blocks(): void
    {
        Storage::fake('local');
        config(['orders.pdf_enabled' => false]);

        $order = $this->order($this->fullRoute(), ['locale' => 'ru']);
        $this->actingAs($this->staff)->postJson("/api/v1/orders/{$order->id}/submit")->assertOk();
        $this->actingAs($this->head)->postJson("/api/v1/orders/{$order->id}/approve")->assertOk();
        $this->actingAs($this->dean)->postJson("/api/v1/orders/{$order->id}/approve")->assertOk();
        $this->actingAs($this->office)->postJson("/api/v1/orders/{$order->id}/approve")->assertOk();
        $this->actingAs($this->rector)->postJson("/api/v1/orders/{$order->id}/sign", [
            'number' => '720',
            'registered_at' => '2026-12-16',
        ])->assertOk();

        $order = $order->refresh();
        app(OrderDocumentService::class)->generateNow($order);
        $path = Storage::disk('local')->path($order->refresh()->generated_docx_path);

        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($path) === true);
        $xml = (string) $zip->getFromName('word/document.xml');
        $zip->close();

        $this->assertStringContainsString('Согласовано', $xml);
        $this->assertStringContainsString('Подписано', $xml);
        $this->assertStringContainsString($this->head->full_name, $xml);
        $this->assertStringContainsString($this->rector->full_name, $xml);
        $this->assertStringNotContainsString('Заведующий кафедрой', $xml);
    }

    public function test_pending_me_filter_lists_only_the_actor_step_orders(): void
    {
        $mine = $this->order($this->fullRoute());
        $this->actingAs($this->staff)->postJson("/api/v1/orders/{$mine->id}/submit")->assertOk();

        $other = $this->order([
            ['role' => 'rector', 'user_id' => $this->rector->id],
        ]);
        $this->actingAs($this->staff)->postJson("/api/v1/orders/{$other->id}/submit")->assertOk();

        $response = $this->actingAs($this->head)
            ->getJson('/api/v1/orders?filter[pending_me]=1')
            ->assertOk();

        $ids = array_column($response->json('data'), 'id');
        $this->assertContains($mine->id, $ids);
        $this->assertNotContains($other->id, $ids);
    }

    public function test_pending_me_shows_future_steps_but_approval_is_inactive_until_the_turn(): void
    {
        $order = $this->order($this->fullRoute());
        $this->actingAs($this->staff)->postJson("/api/v1/orders/{$order->id}/submit")->assertOk();

        $response = $this->actingAs($this->dean)
            ->getJson('/api/v1/orders?filter[pending_me]=1')
            ->assertOk();
        $row = collect($response->json('data'))->firstWhere('id', $order->id);

        $this->assertNotNull($row);
        $this->assertFalse($row['can_approve']);
        $this->assertTrue($row['can_return']);

        $this->actingAs($this->dean)
            ->postJson("/api/v1/orders/{$order->id}/approve")
            ->assertForbidden();

        $this->actingAs($this->staff)
            ->getJson('/api/v1/orders?filter[pending_me]=1')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_pending_me_includes_the_signer_after_approval(): void
    {
        $order = $this->order($this->fullRoute());
        $this->actingAs($this->staff)->postJson("/api/v1/orders/{$order->id}/submit")->assertOk();
        OrderApproval::query()
            ->where('order_id', $order->id)
            ->whereIn('role', ['department_head', 'dean', 'academic_office'])
            ->update(['decision' => 'approved', 'decided_at' => now()]);
        $order->forceFill(['status' => OrderStatus::Approved])->save();

        $response = $this->actingAs($this->rector)
            ->getJson('/api/v1/orders?filter[pending_me]=1')
            ->assertOk();

        $ids = array_column($response->json('data'), 'id');
        $this->assertContains($order->id, $ids);
    }

    public function test_null_route_uses_config_defaults_and_requires_approvers(): void
    {
        $order = $this->order([], ['approval_route' => null]);

        $this->actingAs($this->staff)
            ->postJson("/api/v1/orders/{$order->id}/submit")
            ->assertUnprocessable()
            ->assertJsonPath('code', 'approver_required')
            ->assertJsonValidationErrors('approval_route.0.user_id');
    }

    public function test_explicit_empty_route_is_rejected_on_save_and_submit(): void
    {
        $order = $this->order($this->fullRoute());

        $this->actingAs($this->staff)
            ->putJson("/api/v1/orders/{$order->id}", ['approval_route' => []])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'no_approval_steps')
            ->assertJsonValidationErrors('approval_route');

        $order->forceFill(['approval_route' => []])->save();

        $this->actingAs($this->staff)
            ->postJson("/api/v1/orders/{$order->id}/submit")
            ->assertUnprocessable()
            ->assertJsonPath('code', 'no_approval_steps');
    }

    public function test_readiness_returns_aggregated_codes_and_does_not_block_on_blocked_tutor(): void
    {
        $order = $this->order($this->fullRoute(), ['academic_year' => null]);

        $response = $this->actingAs($this->staff)
            ->postJson("/api/v1/orders/{$order->id}/submit")
            ->assertUnprocessable();

        $codes = array_column($response->json('readiness'), 'code');
        $this->assertContains('academic_year_required', $codes);
        $response->assertJsonPath('code', 'academic_year_required');

        $ready = $this->order($this->fullRoute());
        $this->teacher->forceFill(['status' => 'blocked'])->save();

        $this->actingAs($this->staff)
            ->postJson("/api/v1/orders/{$ready->id}/submit")
            ->assertOk()
            ->assertJsonPath('data.status', 'on_approval');
    }

    public function test_route_validation_codes_and_inactive_or_out_of_scope_approver(): void
    {
        $duplicate = $this->order([
            ['role' => 'rector', 'user_id' => $this->rector->id],
            ['role' => 'rector', 'user_id' => $this->viceRector->id],
        ]);
        $this->actingAs($this->staff)
            ->putJson("/api/v1/orders/{$duplicate->id}", ['approval_route' => [
                ['role' => 'rector', 'user_id' => $this->rector->id],
                ['role' => 'rector', 'user_id' => $this->viceRector->id],
            ]])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'approval_step_duplicate');

        $outOfScope = $this->order([], ['approval_route' => null]);
        $otherFaculty = Faculty::factory()->create();
        $otherDean = $this->userWithRole('dean', ['faculty_id' => $otherFaculty->id]);

        $this->actingAs($this->staff)
            ->putJson("/api/v1/orders/{$outOfScope->id}", ['approval_route' => [
                ['role' => 'dean', 'user_id' => $otherDean->id],
            ]])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'approver_out_of_scope');

        $this->head->forceFill(['status' => 'blocked'])->save();

        $this->actingAs($this->staff)
            ->putJson("/api/v1/orders/{$outOfScope->id}", ['approval_route' => [
                ['role' => 'department_head', 'user_id' => $this->head->id],
            ]])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'approver_invalid');
    }

    public function test_approval_route_rejects_a_role_without_orders_approve_permission(): void
    {
        $order = $this->order([], ['approval_route' => null]);
        $role = Role::findByName('dean', 'web');
        $role->revokePermissionTo('orders.approve');

        $this->actingAs($this->staff)
            ->putJson("/api/v1/orders/{$order->id}", ['approval_route' => [
                ['role' => 'dean', 'user_id' => $this->dean->id],
            ]])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'approver_permission_missing')
            ->assertJsonValidationErrors('approval_route.0.user_id');

        $ready = $this->order([
            ['role' => 'dean', 'user_id' => $this->dean->id],
        ]);

        $response = $this->actingAs($this->staff)
            ->postJson("/api/v1/orders/{$ready->id}/submit")
            ->assertUnprocessable();

        $codes = array_column($response->json('readiness'), 'code');
        $this->assertContains('approver_permission_missing', $codes);
    }

    public function test_approval_sheet_prints_pending_rows_blank_and_names_after_decision(): void
    {
        Storage::fake('local');
        config(['orders.pdf_enabled' => false]);

        $order = $this->order($this->fullRoute(), ['locale' => 'ru']);
        $this->actingAs($this->staff)->postJson("/api/v1/orders/{$order->id}/submit")->assertOk();

        $xml = $this->docxXml($order->refresh());
        $this->assertStringContainsString('Согласовано', $xml);
        $this->assertStringNotContainsString($this->head->full_name, $xml);
        $this->assertStringNotContainsString($this->rector->full_name, $xml);

        $this->actingAs($this->head)->postJson("/api/v1/orders/{$order->id}/approve")->assertOk();
        $xml = $this->docxXml($order->refresh());
        $this->assertStringContainsString($this->head->full_name, $xml);
        $this->assertStringNotContainsString($this->dean->full_name, $xml);
    }

    public function test_intermediate_approval_marks_generated_document_stale(): void
    {
        Storage::fake('local');
        config(['orders.pdf_enabled' => false]);

        $order = $this->order($this->fullRoute());
        $this->actingAs($this->staff)->postJson("/api/v1/orders/{$order->id}/submit")->assertOk();

        app(OrderDocumentService::class)->generateNow($order->refresh());
        $this->actingAs($this->head)->getJson("/api/v1/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.document_stale', false);

        $this->travel(2)->seconds();
        $this->actingAs($this->head)->postJson("/api/v1/orders/{$order->id}/approve")->assertOk();

        $this->actingAs($this->head)->getJson("/api/v1/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.document_stale', true);
    }

    public function test_notifications_follow_the_workflow_matrix(): void
    {
        Notification::fake();

        $order = $this->order($this->fullRoute());
        $this->actingAs($this->staff)->postJson("/api/v1/orders/{$order->id}/submit")->assertOk();

        Notification::assertSentTo($this->head, OrderWorkflowNotification::class);
        Notification::assertNotSentTo($this->staff, OrderWorkflowNotification::class);

        $this->actingAs($this->head)->postJson("/api/v1/orders/{$order->id}/approve")->assertOk();
        Notification::assertSentTo($this->dean, OrderWorkflowNotification::class);

        $this->actingAs($this->dean)->postJson("/api/v1/orders/{$order->id}/approve")->assertOk();
        $this->actingAs($this->office)->postJson("/api/v1/orders/{$order->id}/approve")->assertOk();

        Notification::assertSentTo($this->rector, OrderWorkflowNotification::class);
        Notification::assertSentTo($this->staff, OrderWorkflowNotification::class);
        Notification::assertSentTo($this->office, OrderWorkflowNotification::class);

        $this->actingAs($this->rector)->postJson("/api/v1/orders/{$order->id}/sign", [
            'number' => '730',
            'registered_at' => '2026-12-16',
        ])->assertOk();

        Notification::assertSentTo($this->staff, OrderWorkflowNotification::class);
    }

    public function test_admin_override_is_audited_and_printed_with_actual_actor(): void
    {
        Storage::fake('local');
        config(['orders.pdf_enabled' => false]);

        $order = $this->order($this->fullRoute(), ['locale' => 'ru']);
        $this->actingAs($this->staff)->postJson("/api/v1/orders/{$order->id}/submit")->assertOk();

        $admin = $this->userWithRole('admin');
        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/approve", ['comment' => 'override'])
            ->assertOk();

        $log = AuditLog::query()
            ->where('action', 'order.approved')
            ->where('entity_id', $order->id)
            ->latest('id')
            ->firstOrFail();
        $this->assertTrue($log->after['override'] ?? false);

        $xml = $this->docxXml($order->refresh());
        $this->assertStringContainsString($admin->full_name, $xml);
        $this->assertStringNotContainsString($this->head->full_name, $xml);
    }

    public function test_snapshot_names_survive_profile_rename(): void
    {
        Storage::fake('local');
        config(['orders.pdf_enabled' => false]);

        $order = $this->order($this->fullRoute(), ['locale' => 'ru']);
        $oldHeadName = $this->head->full_name;
        $this->actingAs($this->staff)->postJson("/api/v1/orders/{$order->id}/submit")->assertOk();

        $this->assertDatabaseHas('order_approvals', [
            'order_id' => $order->id,
            'round' => 1,
            'step' => 1,
            'user_name' => $oldHeadName,
        ]);

        $this->actingAs($this->head)->postJson("/api/v1/orders/{$order->id}/approve")->assertOk();
        $this->assertDatabaseHas('order_approvals', [
            'order_id' => $order->id,
            'round' => 1,
            'step' => 1,
            'decision' => 'approved',
            'user_name' => $oldHeadName,
            'acted_by_name' => $oldHeadName,
        ]);

        $this->head->forceFill(['last_name' => 'Изменённый'])->save();
        $this->assertNotSame($oldHeadName, $this->head->fresh()->full_name);

        $detail = $this->actingAs($this->head)->getJson("/api/v1/orders/{$order->id}")
            ->assertOk()
            ->json('data');
        $this->assertSame($oldHeadName, $detail['approvals'][0]['user_name']);
        $this->assertSame($oldHeadName, $detail['approvals'][0]['acted_by_name']);

        $xml = $this->docxXml($order->refresh());
        $this->assertStringContainsString($oldHeadName, $xml);
        $this->assertStringNotContainsString($this->head->fresh()->full_name, $xml);
    }

    public function test_route_errors_are_aggregated_on_submit(): void
    {
        $order = $this->order([
            ['role' => 'department_head', 'user_id' => null],
            ['role' => 'dean', 'user_id' => $this->teacher->id],
            ['role' => 'rector', 'user_id' => null],
        ], ['department_id' => null, 'faculty_id' => null]);

        $response = $this->actingAs($this->userWithRole('admin'))
            ->postJson("/api/v1/orders/{$order->id}/submit")
            ->assertUnprocessable();

        $codes = array_column($response->json('readiness'), 'code');
        $this->assertContains('department_required_for_head', $codes);
        $this->assertContains('faculty_required_for_dean', $codes);
        $this->assertContains('approver_invalid', $codes);
        $this->assertContains('approver_required', $codes);
    }

    public function test_wrong_actor_gets_403_before_request_validation(): void
    {
        $order = $this->order($this->fullRoute());
        $this->actingAs($this->staff)->postJson("/api/v1/orders/{$order->id}/submit")->assertOk();

        $this->actingAs($this->dean)
            ->postJson("/api/v1/orders/{$order->id}/approve", ['comment' => str_repeat('x', 501)])
            ->assertForbidden();

        OrderApproval::query()
            ->where('order_id', $order->id)
            ->whereIn('role', ['department_head', 'dean', 'academic_office'])
            ->update(['decision' => 'approved', 'decided_at' => now()]);
        $order->forceFill(['status' => OrderStatus::Approved])->save();
        Order::factory()->create(['number' => '740']);

        $this->actingAs($this->office)
            ->postJson("/api/v1/orders/{$order->id}/sign", [
                'number' => '740',
                'registered_at' => '2026-12-16',
            ])
            ->assertForbidden();
    }

    public function test_stale_instance_rechecks_current_step_without_double_commit(): void
    {
        $order = $this->order($this->fullRoute());
        $this->actingAs($this->staff)->postJson("/api/v1/orders/{$order->id}/submit")->assertOk();

        $service = app(OrderApprovalService::class);
        $staleOne = Order::query()->findOrFail($order->id);
        $staleTwo = Order::query()->findOrFail($order->id);

        $service->approve($staleOne, $this->head, 'ok');

        try {
            $service->approve($staleTwo, $this->head, 'again');
            $this->fail('Expected the stale actor to be rejected at step 2.');
        } catch (AuthorizationException) {
            // expected: step 1 already approved, current step is dean
        }

        $this->assertSame(1, OrderApproval::query()
            ->where('order_id', $order->id)
            ->where('round', 1)
            ->where('step', 1)
            ->where('decision', 'approved')
            ->count());
        $this->assertSame(OrderStatus::OnApproval, $order->fresh()->status);
        $this->assertSame('dean', app(OrderApprovalRoute::class)
            ->currentPendingRow($order->fresh())?->role);
    }

    public function test_withdraw_reopen_revert_and_sign_override_notify_recipients(): void
    {
        Notification::fake();

        $order = $this->order($this->fullRoute());
        $this->actingAs($this->staff)->postJson("/api/v1/orders/{$order->id}/submit")->assertOk();

        $this->actingAs($this->staff)->postJson("/api/v1/orders/{$order->id}/withdraw")->assertOk();
        Notification::assertSentTo($this->head, OrderWorkflowNotification::class, function (OrderWorkflowNotification $notification): bool {
            return $notification->toDatabase($this->head)['key'] === 'notifications.orderWithdrawn';
        });

        $this->actingAs($this->staff)->postJson("/api/v1/orders/{$order->id}/submit")->assertOk();
        foreach (['department_head', 'dean'] as $role) {
            $userId = match ($role) {
                'department_head' => $this->head->id,
                'dean' => $this->dean->id,
            };
            $this->actingAs(User::query()->findOrFail($userId))
                ->postJson("/api/v1/orders/{$order->id}/approve")
                ->assertOk();
        }
        $this->actingAs($this->office)->postJson("/api/v1/orders/{$order->id}/approve")->assertOk();
        $this->actingAs($this->office)
            ->postJson("/api/v1/orders/{$order->id}/reopen", ['reason' => 'Нужно исправить'])
            ->assertOk();
        Notification::assertSentTo($this->staff, OrderWorkflowNotification::class, function (OrderWorkflowNotification $notification): bool {
            return $notification->toDatabase($this->staff)['key'] === 'notifications.orderReopened';
        });

        $this->actingAs($this->staff)->postJson("/api/v1/orders/{$order->id}/submit")->assertOk();
        $this->actingAs($this->head)->postJson("/api/v1/orders/{$order->id}/approve")->assertOk();
        $this->actingAs($this->dean)->postJson("/api/v1/orders/{$order->id}/approve")->assertOk();
        $this->actingAs($this->office)->postJson("/api/v1/orders/{$order->id}/approve")->assertOk();
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/sign", [
                'number' => '750',
                'registered_at' => '2026-12-16',
            ])
            ->assertOk();
        Notification::assertSentTo($this->rector, OrderWorkflowNotification::class, function (OrderWorkflowNotification $notification): bool {
            return $notification->toDatabase($this->rector)['key'] === 'notifications.orderSigned';
        });

        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/revert-sign")
            ->assertOk();
        Notification::assertSentTo($this->rector, OrderWorkflowNotification::class, function (OrderWorkflowNotification $notification): bool {
            return $notification->toDatabase($this->rector)['key'] === 'notifications.orderReverted';
        });
    }

    private function docxXml(Order $order): string
    {
        app(OrderDocumentService::class)->generateNow($order);
        $path = Storage::disk('local')->path($order->refresh()->generated_docx_path);

        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($path) === true);
        $xml = (string) $zip->getFromName('word/document.xml');
        $zip->close();

        return $xml;
    }
}
