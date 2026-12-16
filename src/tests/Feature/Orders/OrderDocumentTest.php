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
use App\Services\Orders\OrderCompositionService;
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

    public function test_on_approval_and_approved_orders_have_no_watermark(): void
    {
        Storage::fake('local');
        config(['orders.pdf_enabled' => false]);

        foreach ([OrderStatus::OnApproval, OrderStatus::Approved] as $status) {
            $order = Order::factory()->create([
                'status' => $status,
                'title' => 'Заголовок',
                'preamble' => 'БҰЙЫРАМЫН:',
                'signatory_label' => 'Ректор',
            ]);

            app(OrderDocumentService::class)->generateNow($order->refresh());

            $this->assertStringNotContainsString('<v:shape', $this->headerXml($order->refresh()));
        }
    }

    public function test_ru_order_uses_russian_table_headers_and_programme_row(): void
    {
        Storage::fake('local');
        config(['orders.pdf_enabled' => false]);

        $order = Order::factory()->create([
            'locale' => 'ru',
            'status' => OrderStatus::Signed,
            'number' => '900',
            'registered_at' => '2025-12-09',
            'title' => 'О направлении на практику',
            'preamble' => 'ПРИКАЗЫВАЮ:',
            'signatory_label' => 'Ректор',
        ]);
        $section = OrderSection::factory()->create(['order_id' => $order->id]);
        $group = OrderGroup::factory()->create([
            'order_section_id' => $section->id,
            'group_label' => '6B01405-25/1 русская группа',
            'program_label_kk' => '6B01405 – Бастапқы әскери дайындық',
            'program_label_ru' => '6B01405 – Начальная военная подготовка',
        ]);
        OrderGroupStudent::factory()->create([
            'order_group_id' => $group->id,
            'place_label' => 'Школа № 5',
            'supervisor_label' => 'Иванов И.И., доцент',
        ]);

        app(OrderDocumentService::class)->generateNow($order->refresh());

        $documentXml = $this->zipEntryXml($order->refresh(), 'word/document.xml');
        $this->assertStringContainsString('ФИО студента', $documentXml);
        $this->assertStringContainsString('Место прохождения практики', $documentXml);
        $this->assertStringContainsString('6B01405 – Начальная военная подготовка', $documentXml);
        $this->assertStringContainsString('6B01405-25/1 русская группа', $documentXml);
        $this->assertStringNotContainsString('Студенттердің аты-жөні', $documentXml);
    }

    public function test_kk_order_keeps_the_kazakh_headers(): void
    {
        Storage::fake('local');
        config(['orders.pdf_enabled' => false]);

        $order = Order::factory()->create([
            'locale' => 'kk',
            'status' => OrderStatus::Signed,
            'number' => '901',
            'registered_at' => '2025-12-09',
            'title' => 'Практикаға жіберу туралы',
            'preamble' => 'БҰЙЫРАМЫН:',
            'signatory_label' => 'Ректор',
        ]);
        $section = OrderSection::factory()->create(['order_id' => $order->id]);
        $group = OrderGroup::factory()->create(['order_section_id' => $section->id]);
        OrderGroupStudent::factory()->create(['order_group_id' => $group->id]);

        app(OrderDocumentService::class)->generateNow($order->refresh());

        $documentXml = $this->zipEntryXml($order->refresh(), 'word/document.xml');
        $this->assertStringContainsString('Студенттердің аты-жөні', $documentXml);
        $this->assertStringNotContainsString('ФИО студента', $documentXml);
    }

    public function test_programme_snapshot_survives_a_later_programme_rename(): void
    {
        Storage::fake('local');
        config(['orders.pdf_enabled' => false]);

        $admin = $this->userWithRole('admin');
        $order = Order::factory()->create([
            'locale' => 'ru',
            'title' => 'Заголовок',
            'preamble' => 'БҰЙЫРАМЫН:',
            'signatory_label' => 'Ректор',
        ]);
        $section = OrderSection::factory()->create(['order_id' => $order->id]);
        $group = Group::factory()->create();
        $program = $group->program;
        $this->assertNotNull($program);
        $program->update(['name_ru' => 'Исходная программа', 'name_kk' => 'Бастапқы бағдарлама']);
        $student = $this->userWithRole('student');

        app(OrderCompositionService::class)->addGroup($order, $section, [
            'group_id' => $group->id,
            'blocks' => [[
                'student_ids' => [$student->id],
                'institution_id' => Institution::factory()->create()->id,
                'place_label' => 'Место',
                'tutor_id' => $this->userWithRole('teacher')->id,
                'supervisor_label' => 'Руководитель',
            ]],
        ], $admin);

        $program->update(['name_ru' => 'Переименованная программа', 'name_kk' => 'Өзгертілген бағдарлама']);

        app(OrderDocumentService::class)->generateNow($order->refresh());

        $documentXml = $this->zipEntryXml($order->refresh(), 'word/document.xml');
        $this->assertStringContainsString('Исходная программа', $documentXml);
        $this->assertStringNotContainsString('Переименованная программа', $documentXml);
    }

    public function test_unnumbered_section_prints_without_a_number_prefix(): void
    {
        Storage::fake('local');
        config(['orders.pdf_enabled' => false]);

        $order = Order::factory()->create([
            'title' => 'Заголовок',
            'preamble' => 'БҰЙЫРАМЫН:',
            'signatory_label' => 'Ректор',
        ]);
        OrderSection::factory()->create([
            'order_id' => $order->id,
            'number_label' => null,
            'body' => 'Текст без номера',
        ]);

        app(OrderDocumentService::class)->generateNow($order->refresh());

        $documentXml = $this->zipEntryXml($order->refresh(), 'word/document.xml');
        $this->assertStringContainsString('Текст без номера', $documentXml);
        $this->assertStringNotContainsString('. Текст без номера', $documentXml);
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
