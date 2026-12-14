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
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class OrderDocumentTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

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
            'body' => 'Практика 2026 жылғы 19 қаңтардан 2026 жылғы 1 мамыр аралығына ұйымдастырылсын:',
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

        // Date+number line sits on the letterhead rule under «БҰЙЫРЫҚ» in
        // configured kk format — «___ жыл № ___» for a numberless draft, with
        // no slash before the number (the sample's «№ /582» is not kept).
        $documentXml = $this->zipEntryXml($order, 'word/document.xml');
        $this->assertStringContainsString('___ жыл № ___', $documentXml);
        $this->assertStringNotContainsString('№ /', $documentXml);
        $this->assertStringNotContainsString('от ___', $documentXml);
        // Section body is free text printed verbatim (no placeholders).
        $this->assertStringContainsString('Практика 2026 жылғы 19 қаңтардан', $documentXml);
        $this->assertStringNotContainsString('{period}', $documentXml);
    }

    public function test_signed_docx_has_no_watermark_shape(): void
    {
        Storage::fake('local');
        config(['orders.pdf_enabled' => false]);

        $order = Order::factory()->create([
            'status' => OrderStatus::Signed,
            'number' => '582',
            'registered_at' => '2025-12-09',
            'signatory_label' => 'Басқарма Төрағасы-Ректорының у.м.а. С. Орынбаев',
        ]);

        app(OrderDocumentService::class)->generateNow($order->refresh());

        $this->assertStringNotContainsString('<v:shape', $this->headerXml($order->refresh()));
        // Verbal date per Правила п. 21: «9 желтоқсан 2025 жыл № 582».
        $documentXml = $this->zipEntryXml($order->refresh(), 'word/document.xml');
        $this->assertStringContainsString('9 желтоқсан 2025 жыл № 582', $documentXml);
        // University practice: the signatory line is bold (all sample orders).
        $paragraphs = preg_match_all('/<w:p[ >].*?<\/w:p>/s', $documentXml, $matches) === false
            ? []
            : $matches[0];
        $signatoryParagraph = null;
        foreach ($paragraphs as $paragraph) {
            if (str_contains($paragraph, 'С. Орынбаев')) {
                $signatoryParagraph = $paragraph;
                break;
            }
        }
        $this->assertNotNull($signatoryParagraph);
        $this->assertStringContainsString('<w:b', (string) $signatoryParagraph);
    }

    public function test_pdf_preview_is_served_inline_to_order_viewer(): void
    {
        Storage::fake('local');
        $order = Order::factory()->create(['document_status' => OrderDocumentStatus::Ready]);
        $order->forceFill([
            'generated_pdf_path' => "orders/{$order->id}/order-{$order->id}.pdf",
            'generated_at' => now(),
        ])->save();
        $this->assertNotNull($order->generated_pdf_path);
        Storage::disk('local')->put($order->generated_pdf_path, '%PDF-preview');

        $response = $this->actingAs($this->userWithRole('admin'))
            ->get("/api/v1/orders/{$order->id}/document/pdf/preview");

        $response->assertOk();
        $this->assertStringContainsString('inline', (string) $response->headers->get('Content-Disposition'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'order.document_previewed']);
    }

    public function test_pdf_preview_returns_404_without_generated_pdf(): void
    {
        Storage::fake('local');
        $order = Order::factory()->create();

        $this->actingAs($this->userWithRole('admin'))
            ->get("/api/v1/orders/{$order->id}/document/pdf/preview")
            ->assertNotFound();
    }

    public function test_detail_marks_document_stale_after_content_edit(): void
    {
        Storage::fake('local');
        $order = Order::factory()->create(['document_status' => OrderDocumentStatus::Ready]);
        $section = OrderSection::factory()->create(['order_id' => $order->id]);
        $order->forceFill(['generated_at' => now()->subHour()])->save();
        DB::table('order_sections')->where('id', $section->id)
            ->update(['updated_at' => now()]);

        $this->actingAs($this->userWithRole('admin'))
            ->getJson("/api/v1/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.document_stale', true)
            ->assertJsonPath('data.has_pdf', false);

        DB::table('order_sections')->where('id', $section->id)
            ->update(['updated_at' => now()->subHours(2)]);
        DB::table('orders')->where('id', $order->id)
            ->update(['updated_at' => now()->subHours(2)]);

        $this->actingAs($this->userWithRole('admin'))
            ->getJson("/api/v1/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.document_stale', false);
    }

    private function zipEntryXml(Order $order, string $entry): string
    {
        $this->assertNotNull($order->generated_docx_path);

        $zip = new \ZipArchive;
        $opened = $zip->open(Storage::disk('local')->path($order->generated_docx_path));
        $this->assertTrue($opened === true || $opened === 0);

        $content = $zip->getFromName($entry);
        $zip->close();

        $this->assertIsString($content);

        return $content;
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
