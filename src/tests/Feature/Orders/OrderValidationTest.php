<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use App\Enums\OrderDocumentStatus;
use App\Enums\OrderStatus;
use App\Jobs\GenerateOrderDocument;
use App\Models\Institution;
use App\Models\Order;
use App\Models\OrderGroup;
use App\Models\OrderGroupStudent;
use App\Models\OrderSection;
use App\Models\User;
use App\Services\Orders\OrderValidationService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\ApprovesOrders;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class OrderValidationTest extends TestCase
{
    use ApprovesOrders;
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_it_reports_missing_contract_and_busy_student_as_warnings(): void
    {
        $order = Order::factory()->create();
        $section = OrderSection::factory()->create([
            'order_id' => $order->id,
            'starts_on' => '2026-03-01',
            'ends_on' => '2026-03-15',
        ]);
        $group = OrderGroup::factory()->create(['order_section_id' => $section->id]);
        $student = User::factory()->create();
        $institution = Institution::factory()->create();

        OrderGroupStudent::factory()->create([
            'order_group_id' => $group->id,
            'student_id' => $student->id,
            'institution_id' => $institution->id,
            'place_label' => 'Место',
            'supervisor_label' => 'Руководитель',
        ]);

        $warnings = app(OrderValidationService::class)->warnings($order->fresh());
        $this->assertSame(['contract_missing'], array_column($warnings, 'code'));
        $this->assertSame($institution->name, $warnings[0]['institution_name']);
        $this->assertSame($student->full_name, $warnings[0]['student_name']);

        $other = Order::factory()->create(['status' => OrderStatus::Signed]);
        $otherSection = OrderSection::factory()->create([
            'order_id' => $other->id,
            'starts_on' => '2026-03-01',
            'ends_on' => '2026-03-15',
        ]);
        $otherGroup = OrderGroup::factory()->create(['order_section_id' => $otherSection->id]);
        OrderGroupStudent::factory()->create([
            'order_group_id' => $otherGroup->id,
            'student_id' => $student->id,
            'institution_id' => $institution->id,
            'place_label' => 'Место',
            'supervisor_label' => 'Руководитель',
        ]);

        $codes = array_column(app(OrderValidationService::class)->warnings($order->fresh()), 'code');
        $this->assertContains('student_busy', $codes);
    }

    private function readyOrder(OrderStatus $status = OrderStatus::Draft): Order
    {
        $order = Order::factory()->create([
            'status' => $status,
            'title' => 'Заголовок',
            'preamble' => 'БҰЙЫРАМЫН:',
            'signatory_label' => 'Ректор',
        ]);
        $section = OrderSection::factory()->create([
            'order_id' => $order->id,
            'starts_on' => '2026-01-19',
            'ends_on' => '2026-05-01',
        ]);
        $group = OrderGroup::factory()->create(['order_section_id' => $section->id]);
        OrderGroupStudent::factory()->create([
            'order_group_id' => $group->id,
            'student_id' => User::factory()->create()->id,
            'institution_id' => Institution::factory()->create()->id,
            'place_label' => 'Место',
            'supervisor_label' => 'Руководитель',
        ]);

        return $order->refresh();
    }

    public function test_it_rejects_generation_for_an_empty_order(): void
    {
        $order = Order::factory()->create();

        $this->expectException(ValidationException::class);

        app(OrderValidationService::class)->assertCanGenerate($order);
    }

    public function test_generation_is_allowed_for_every_order_status(): void
    {
        Queue::fake();
        $admin = $this->userWithRole('admin');

        foreach (OrderStatus::cases() as $status) {
            $order = $this->readyOrder($status);

            $this->actingAs($admin)
                ->postJson("/api/v1/orders/{$order->id}/document/generate")
                ->assertStatus(202)
                ->assertJsonPath('data.status', 'queued');

            $this->assertSame(OrderDocumentStatus::Queued, $order->refresh()->document_status);
        }

        Queue::assertPushed(GenerateOrderDocument::class, count(OrderStatus::cases()));
    }

    public function test_generation_over_the_row_limit_returns_422_without_queueing(): void
    {
        Queue::fake();
        config(['orders.max_rows' => 0]);
        $admin = $this->userWithRole('admin');
        $order = $this->readyOrder();

        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/document/generate")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('order')
            ->assertJsonPath('errors.order.0', __('messages.orders.document_too_large'));

        Queue::assertNothingPushed();
        $this->assertSame(OrderDocumentStatus::None, $order->refresh()->document_status);
    }

    public function test_signing_an_order_with_an_empty_section_returns_422(): void
    {
        $admin = $this->userWithRole('admin');
        $order = Order::factory()->create([
            'title' => 'Заголовок',
            'preamble' => 'БҰЙЫРАМЫН:',
            'signatory_label' => 'Ректор',
        ]);
        OrderSection::factory()->create([
            'order_id' => $order->id,
            'number_label' => '1',
            'body' => null,
        ]);
        $this->readyToSign($order, $admin);

        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/sign", [
                'number' => '582',
                'registered_at' => '2025-12-19',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('sections');

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => OrderStatus::Approved->value]);
    }

    public function test_a_text_only_unnumbered_section_can_be_signed(): void
    {
        $admin = $this->userWithRole('admin');
        $order = Order::factory()->create([
            'title' => 'Заголовок',
            'preamble' => 'БҰЙЫРАМЫН:',
            'signatory_label' => 'Ректор',
        ]);
        OrderSection::factory()->create([
            'order_id' => $order->id,
            'number_label' => null,
            'body' => 'Бұйрықтың орындалуын қадағалау деканға жүктелсін.',
        ]);
        $this->readyToSign($order, $admin);

        $this->actingAs($admin)
            ->postJson("/api/v1/orders/{$order->id}/sign", [
                'number' => '583',
                'registered_at' => '2025-12-19',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'signed');
    }

    public function test_warnings_stay_under_a_bounded_query_count(): void
    {
        $order = Order::factory()->create();
        $section = OrderSection::factory()->create([
            'order_id' => $order->id,
            'starts_on' => '2026-03-01',
            'ends_on' => '2026-03-15',
        ]);
        $group = OrderGroup::factory()->create(['order_section_id' => $section->id]);
        $institution = Institution::factory()->create(['quota' => 100]);
        $students = User::factory()->count(20)->create();

        foreach ($students as $student) {
            OrderGroupStudent::factory()->create([
                'order_group_id' => $group->id,
                'student_id' => $student->id,
                'institution_id' => $institution->id,
                'place_label' => 'Место',
                'supervisor_label' => 'Руководитель',
            ]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();

        app(OrderValidationService::class)->warnings($order->fresh());

        $this->assertLessThan(10, count(DB::getQueryLog()));
        DB::disableQueryLog();
    }
}
