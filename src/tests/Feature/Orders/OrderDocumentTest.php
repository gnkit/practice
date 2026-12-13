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
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OrderDocumentTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_builds_a_docx_from_composition(): void
    {
        Storage::fake('local');
        config(['orders.pdf_enabled' => false]);

        $order = Order::factory()->create([
            'status' => OrderStatus::Draft,
            'number' => null,
            'registered_at' => null,
            'title' => 'Дене шынықтыру факультетінің студенттерін практикаға жіберу туралы',
            'preamble' => 'БҰЙЫРАМЫН:',
            'signatory_label' => 'Ректор',
        ]);

        $section = OrderSection::factory()->create([
            'order_id' => $order->id,
            'number_label' => '1',
            'body' => 'Практика {period} мерзімінде ұйымдастырылсын:',
        ]);

        $group = OrderGroup::factory()->create([
            'order_section_id' => $section->id,
            'group_id' => Group::factory()->create()->id,
            'group_label' => '6В01405-25/1 мемлекеттік грант негізінде қазақ тобы',
        ]);

        $student = User::factory()->create();
        $institution = Institution::factory()->create();

        OrderGroupStudent::factory()->create([
            'order_group_id' => $group->id,
            'student_id' => $student->id,
            'institution_id' => $institution->id,
            'place_label' => 'Тараз қаласы, № 5 мектеп-гимназиясы',
            'supervisor_label' => 'Кудебаева З.Н., п.ғ.к., доцент',
        ]);

        app(OrderDocumentService::class)->generateNow($order->refresh());

        $order->refresh();
        $this->assertSame(OrderDocumentStatus::Ready, $order->document_status);
        $this->assertNotNull($order->generated_docx_path);
        Storage::disk('local')->assertExists($order->generated_docx_path);

        // Draft watermark is a page-anchored background shape in the header,
        // not flowing header text (which would shift body margins).
        $headerXml = $this->headerXml($order);
        $this->assertStringContainsString('<v:shape', $headerXml);
        $this->assertStringContainsString('v:imagedata', $headerXml);
        $this->assertStringNotContainsString('>ПРОЕКТ<', $headerXml);
    }

    public function test_signed_docx_has_no_watermark_shape(): void
    {
        Storage::fake('local');
        config(['orders.pdf_enabled' => false]);

        $order = Order::factory()->create([
            'status' => OrderStatus::Signed,
            'number' => '582',
        ]);

        app(OrderDocumentService::class)->generateNow($order->refresh());

        $this->assertStringNotContainsString('<v:shape', $this->headerXml($order->refresh()));
    }

    private function headerXml(Order $order): string
    {
        $this->assertNotNull($order->generated_docx_path);

        $zip = new \ZipArchive;
        $opened = $zip->open(Storage::disk('local')->path($order->generated_docx_path));
        $this->assertTrue($opened === true || $opened === 0);

        $xml = '';
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (is_string($name) && preg_match('#^word/header\d*\.xml$#', $name) === 1) {
                $content = $zip->getFromIndex($i);
                $xml .= is_string($content) ? $content : '';
            }
        }
        $zip->close();

        return $xml;
    }
}
