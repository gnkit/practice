<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use App\Enums\OrderDocumentStatus;
use App\Enums\OrderStatus;
use App\Models\Group;
use App\Models\Institution;
use App\Models\Order;
use App\Models\OrderGroup;
use App\Models\OrderGroupStudent;
use App\Models\OrderSection;
use App\Models\User;
use App\Services\Orders\OrderDocumentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OrderDocumentRetryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        config([
            'orders.pdf_enabled' => true,
            'orders.pdf_attempts' => 2,
            'orders.gotenberg_url' => 'http://gotenberg:3000',
        ]);
    }

    private function order(): Order
    {
        $order = Order::factory()->create([
            'status' => OrderStatus::Draft,
            'number' => null,
            'registered_at' => null,
            'title' => 'Оқу практикасы туралы',
            'preamble' => 'БҰЙЫРАМЫН:',
            'signatory_label' => 'Ректор',
        ]);

        $section = OrderSection::factory()->create([
            'order_id' => $order->id,
            'number_label' => '1',
            'body' => 'Практика 2026 жылғы 19 қаңтардан 2026 жылғы 1 мамыр аралығына ұйымдастырылсын:',
        ]);

        $group = OrderGroup::factory()->create([
            'order_section_id' => $section->id,
            'group_id' => Group::factory()->create()->id,
            'group_label' => '6В01405-25/1 топ',
        ]);

        OrderGroupStudent::factory()->create([
            'order_group_id' => $group->id,
            'student_id' => User::factory()->create()->id,
            'institution_id' => Institution::factory()->create()->id,
            'place_label' => 'Тараз қаласы, № 5 мектеп-гимназиясы',
            'supervisor_label' => 'Кудебаева З.Н., п.ғ.к., доцент',
        ]);

        return $order;
    }

    public function test_pdf_conversion_retries_after_a_transient_failure(): void
    {
        Http::fakeSequence()
            ->push('down', 503)
            ->push('%PDF-1.4 fake', 200);

        $order = $this->order();

        app(OrderDocumentService::class)->generateNow($order->refresh());

        $order->refresh();

        $this->assertSame(OrderDocumentStatus::Ready, $order->document_status);
        $this->assertNotNull($order->generated_pdf_path);
        Storage::disk('local')->assertExists($order->generated_pdf_path);
        Http::assertSentCount(2);
    }

    public function test_pdf_failure_marks_the_document_failed_after_the_attempts(): void
    {
        Http::fake(['*' => Http::response('down', 503)]);

        $order = $this->order();

        try {
            app(OrderDocumentService::class)->generateNow($order->refresh());
            $this->fail('Expected the converter failure to bubble up.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('after 2 attempts', $exception->getMessage());
        }

        $order->refresh();

        $this->assertSame(OrderDocumentStatus::Failed, $order->document_status);
        $this->assertNotNull($order->document_error);
        Http::assertSentCount(2);
    }
}
