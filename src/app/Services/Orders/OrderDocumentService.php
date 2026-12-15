<?php

declare(strict_types=1);

namespace App\Services\Orders;

use App\Enums\OrderDocumentStatus;
use App\Jobs\GenerateOrderDocument;
use App\Models\Order;
use App\Models\OrderApproval;
use App\Models\OrderGroup;
use App\Models\OrderSection;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\LocalizedPeriod;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpWord\Element\Header;
use PhpOffice\PhpWord\Element\Row;
use PhpOffice\PhpWord\Element\Section;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use Throwable;

/**
 * Builds the order DOCX and converts it to PDF through Gotenberg.
 *
 * The builder is deliberately tied to the university layout instead of a
 * generic template engine: 4 columns, merged group row, repeated header.
 */
final class OrderDocumentService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function queue(Order $order, User $actor): void
    {
        $order->forceFill([
            'document_status' => OrderDocumentStatus::Queued,
            'document_error' => null,
        ])->save();

        $this->audit->log($actor, 'order.document_requested', $order);

        GenerateOrderDocument::dispatch($order->id);
    }

    public function generateNow(Order $order): void
    {
        $order->loadMissing([
            'faculty',
            'sections.groups.group.program',
            'sections.groups.students.student',
            'sections.groups.students.institution',
            'approvals.user',
            'approvals.actedBy',
        ]);

        $rows = $order->sections->sum(fn (OrderSection $section): int => $section->groups->sum(
            fn ($group): int => $group->students->count(),
        ));

        if ($rows > (int) config('orders.max_rows', 5000)) {
            throw ValidationException::withMessages([
                'order' => __('messages.orders.document_too_large'),
            ]);
        }

        $order->forceFill(['document_status' => OrderDocumentStatus::Processing, 'document_error' => null])->save();

        $docxPath = null;

        try {
            $docxPath = $this->buildDocx($order);
            $pdfPath = $this->convertPdf($docxPath);

            $order->forceFill([
                'generated_docx_path' => $docxPath,
                'generated_pdf_path' => $pdfPath,
                'generated_at' => now(),
                'document_status' => OrderDocumentStatus::Ready,
                'document_error' => null,
            ])->save();

            $this->audit->log(null, 'order.document_generated', $order, [], [
                'docx' => $docxPath,
                'pdf' => $pdfPath,
            ]);
        } catch (Throwable $exception) {
            $order->forceFill([
                'generated_docx_path' => $docxPath,
                'document_status' => OrderDocumentStatus::Failed,
                'document_error' => __('messages.orders.document_failed'),
            ])->save();

            Log::warning('Order document generation failed', [
                'order_id' => $order->id,
                'error' => $exception->getMessage(),
            ]);

            throw $exception;
        }
    }

    public function buildDocx(Order $order): string
    {
        $phpWord = new PhpWord;
        $phpWord->setDefaultFontName('Times New Roman');
        $phpWord->setDefaultFontSize(14);

        $section = $phpWord->addSection([
            'paperSize' => 'A4',
            'orientation' => 'portrait',
            'marginLeft' => 1417,
            'marginRight' => 850,
            'marginTop' => 850,
            'marginBottom' => 850,
        ]);

        // The university letterhead (бланк) is printed separately: page 1
        // carries the date+number line on the бланк rule under «БҰЙЫРЫҚ» and
        // the body starts below the letterhead block. Later pages use the
        // regular header with the order number. Draft watermark is a
        // page-anchored background image in both headers (diagonal
        // «ПРОЕКТ»), not header text: it must not grow the header or shift
        // body margins/pagination versus a signed order. PhpWord writes the
        // VML shape size in points (17x12.75 cm = 482x361 pt).
        $watermarkImage = $order->status->value === 'draft'
            ? resource_path('orders/watermark-project.png')
            : null;
        $watermark = function ($header) use ($watermarkImage): void {
            if ($watermarkImage !== null) {
                $header->addWatermark($watermarkImage, [
                    'width' => 482,
                    'height' => 361,
                    'hPos' => 'center',
                    'hPosRelTo' => 'page',
                    'vPos' => 'center',
                    'vPosRelTo' => 'page',
                ]);
            }
        };

        $firstPageHeader = $section->addHeader(Header::FIRST);
        $watermark($firstPageHeader);

        $header = $section->addHeader();
        $watermark($header);
        if ($order->number !== null && $order->number !== '') {
            $headerLabel = $order->locale === 'ru' ? 'Приказ' : 'Бұйрық';
            $header->addText($headerLabel.' № '.$order->number, [
                'name' => 'Times New Roman',
                'size' => 10,
                'color' => '666666',
            ], ['alignment' => 'left']);
        }

        $addPageNumber = function ($footer): void {
            $footer->addPreserveText('{PAGE}', [
                'name' => 'Times New Roman',
                'size' => 10,
            ], ['alignment' => 'center']);
        };
        $addPageNumber($section->addFooter(Header::FIRST));
        $addPageNumber($section->addFooter());

        $number = $order->number ?? '___';
        $dateDigits = $order->registered_at?->format('d.m.Y') ?? '___';
        $dateWords = $order->registered_at === null
            ? '___'
            : LocalizedPeriod::date($order->registered_at, $order->locale);
        $formatKey = $order->locale === 'ru' ? 'number_date_format_ru' : 'number_date_format_kk';
        $numberDateLine = strtr(
            (string) config('orders.'.$formatKey, '{date} № {number}'),
            [
                '{date_digits}' => $dateDigits,
                '{date}' => $dateWords,
                '{number}' => $number,
            ],
        );
        // 850 twips = 15 mm top margin; push the line down to the бланк rule.
        $firstPageTopMm = (float) config('orders.first_page_top_mm', 46);
        $spaceBeforeTwips = (int) round(max(0.0, $firstPageTopMm - 15.0) * 56.7);
        $section->addText($numberDateLine, [], [
            'alignment' => 'left',
            'spaceBefore' => $spaceBeforeTwips,
            'spaceAfter' => 120,
        ]);

        $title = $order->title !== null && trim($order->title) !== ''
            ? $order->title
            : ($order->locale === 'ru'
                ? 'Приказ о направлении на практику'
                : 'Практикаға жіберу туралы бұйрық');

        // Заголовок к тексту: bold, from the left field edge (Правила п. 24).
        foreach (preg_split('/\R/u', $title) ?: [] as $line) {
            $section->addText($line, ['bold' => true], ['alignment' => 'left', 'spaceAfter' => 0]);
        }

        $section->addTextBreak(1);

        if ($order->preamble !== null && trim($order->preamble) !== '') {
            $section->addText($order->preamble, [], ['alignment' => 'both', 'spaceAfter' => 120]);
        }

        foreach ($order->sections as $orderSection) {
            $label = trim((string) $orderSection->number_label);
            // Section text is printed exactly as entered (spec 118/121): no
            // placeholder substitution. Section dates are data fields (checks
            // and assignments), not printed unless the staff member writes
            // them into the prose themselves.
            $body = trim((string) $orderSection->body);

            if ($body !== '') {
                $section->addText(
                    $label !== '' ? $label.'. '.$body : $body,
                    [],
                    ['alignment' => 'both', 'spaceAfter' => 80],
                );
            }

            foreach ($orderSection->groups as $group) {
                $this->addGroupTable($section, $group, $order);
            }
        }

        if ($order->basis !== null && trim($order->basis) !== '') {
            $section->addText($order->basis, [], ['alignment' => 'both', 'spaceAfter' => 120]);
        }

        if ($order->signatory_label !== null && trim($order->signatory_label) !== '') {
            $section->addTextBreak(1);
            $signatureAlignment = (string) config('orders.signature_alignment', 'left');
            // University practice (all sample orders): the whole signature
            // line is bold; the Rules mandate bold only for вид документа
            // and заголовок, so this follows the samples, not п. 20/24.
            $section->addText($order->signatory_label, ['bold' => true], [
                'alignment' => $signatureAlignment === 'right' ? 'right' : 'left',
            ]);
        }

        $this->addApprovalSheet($section, $order);

        $relative = 'orders/'.$order->id.'/order-'.$order->id.'.docx';
        $absolute = Storage::disk('local')->path($relative);
        Storage::disk('local')->makeDirectory(dirname($relative));

        IOFactory::createWriter($phpWord, 'Word2007')->save($absolute);

        return $relative;
    }

    private function addApprovalSheet(Section $section, Order $order): void
    {
        $order->loadMissing(['approvals.user', 'approvals.actedBy']);

        /** @var list<OrderApproval> $rows */
        $rows = $order->approvals
            ->sortBy([['round', 'asc'], ['step', 'asc']])
            ->groupBy('round')
            ->last()
            ?->sortBy('step')
            ->values()
            ->all() ?? [];

        if ($rows === []) {
            return;
        }

        $locale = $order->locale;
        $signerRow = $rows[count($rows) - 1];
        $approvalRows = array_slice($rows, 0, -1);
        $approvalRows = array_values(array_filter(
            $approvalRows,
            static fn ($row): bool => in_array($row->decision, ['pending', 'approved'], true),
        ));

        if ($approvalRows !== []) {
            $section->addTextBreak(1);
            $section->addText(__('messages.orders.approval.sheet_title', [], $locale), ['bold' => true]);
            foreach ($approvalRows as $row) {
                if ($row->decision === 'pending') {
                    // Pending approval steps print as an empty line on a draft
                    // preview (spec 119 D9); names are added only after a decision.
                    $section->addText('', [], ['spaceAfter' => 0]);

                    continue;
                }

                if ($row->decision !== 'approved') {
                    continue;
                }

                $approverName = $row->acted_by_name
                    ?? ($row->actedBy !== null ? $row->actedBy->full_name : null)
                    ?? $row->user_name
                    ?? ($row->user !== null ? $row->user->full_name : null)
                    ?? '';
                $line = trim(implode(' ', array_filter([
                    $row->decided_at?->format('d.m.Y H:i') ?? '',
                    $approverName,
                ])));
                $section->addText($line, [], ['spaceAfter' => 0]);
            }
        }

        $signerName = $signerRow->acted_by_name
            ?? ($signerRow->actedBy !== null ? $signerRow->actedBy->full_name : null)
            ?? $signerRow->user_name
            ?? ($signerRow->user !== null ? $signerRow->user->full_name : null)
            ?? '';
        $signerDate = $signerRow->decided_at?->format('d.m.Y H:i')
            ?? $order->registered_at?->format('d.m.Y H:i')
            ?? '';

        if ($signerRow->decision === 'approved' || $order->status->value === 'signed') {
            $section->addTextBreak(1);
            $section->addText(__('messages.orders.approval.signer_title', [], $locale), ['bold' => true]);
            $line = trim(implode(' ', array_filter([
                $signerDate,
                $signerName,
            ])));
            $section->addText($line, [], ['spaceAfter' => 0]);
        }
    }

    private function addGroupTable(Section $section, OrderGroup $group, Order $order): void
    {
        $table = $section->addTable([
            'borderSize' => 6,
            'borderColor' => '000000',
            'cellMargin' => 60,
        ]);

        $headerRow = $table->addRow(null, ['tblHeader' => true]);
        $headers = $order->locale === 'ru'
            ? [
                [600, '№'],
                [3300, 'ФИО студента'],
                [3000, 'Место прохождения практики'],
                [2700, 'ФИО руководителя, степень'],
            ]
            : [
                [600, '№'],
                [3300, 'Студенттердің аты-жөні'],
                [3000, 'Практика өтетін орны'],
                [2700, 'Жетекшінің аты-жөні, дәрежесі'],
            ];

        foreach ($headers as [$width, $text]) {
            $cell = $headerRow->addCell($width);
            $cell->addText($text, ['bold' => true], ['alignment' => 'center']);
        }

        $programLabel = $order->locale === 'ru'
            ? ($group->program_label_ru ?: $group->program_label_kk)
            : ($group->program_label_kk ?: $group->program_label_ru);

        if ($programLabel !== null && trim($programLabel) !== '') {
            $programRow = $table->addRow();
            $programCell = $programRow->addCell(9600, ['gridSpan' => 4]);
            $programCell->addText(trim($programLabel), ['bold' => true], ['alignment' => 'center']);
        }

        $groupRow = $table->addRow();
        $groupCell = $groupRow->addCell(9600, ['gridSpan' => 4]);
        $groupCell->addText($group->group_label, ['bold' => true], ['alignment' => 'center']);

        $index = 0;

        foreach ($group->students as $student) {
            $index++;
            $row = $table->addRow(null, ['cantSplit' => true]);

            $row->addCell(600)->addText((string) $index, [], ['alignment' => 'center']);
            $this->addMultilineCell($row, 3300, $student->student->full_name);
            $this->addMultilineCell($row, 3000, $student->place_label);
            $this->addMultilineCell($row, 2700, $student->supervisor_label);
        }
    }

    private function addMultilineCell(Row $row, int $width, string $value): void
    {
        $cell = $row->addCell($width);

        foreach (preg_split('/\R/u', trim($value)) ?: [''] as $line) {
            $cell->addText($line, [], ['spaceAfter' => 0]);
        }
    }

    private function convertPdf(string $docxPath): ?string
    {
        if (! (bool) config('orders.pdf_enabled', false)) {
            return null;
        }

        $contents = (string) Storage::disk('local')->get($docxPath);

        $url = rtrim((string) config('orders.gotenberg_url'), '/').'/forms/libreoffice/convert';

        $attempts = max(1, (int) config('orders.pdf_attempts', 2));
        $response = null;

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            $response = Http::timeout(120)
                ->attach('files', $contents, 'order.docx')
                ->post($url);

            if ($response->successful()) {
                break;
            }

            if ($attempt < $attempts) {
                sleep(1);
            }
        }

        if ($response === null || ! $response->successful()) {
            throw new \RuntimeException(
                'Gotenberg conversion failed: '.($response?->status() ?? 0).' after '.$attempts.' attempts',
            );
        }

        $relative = preg_replace('/\.docx$/i', '.pdf', $docxPath) ?? ($docxPath.'.pdf');
        Storage::disk('local')->put($relative, $response->body());

        return $relative;
    }

    public function deleteFiles(Order $order): void
    {
        foreach ([$order->document_path, $order->generated_docx_path, $order->generated_pdf_path] as $path) {
            if ($path !== null) {
                Storage::disk('local')->delete($path);
            }
        }
    }
}
