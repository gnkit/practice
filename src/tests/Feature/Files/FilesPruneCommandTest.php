<?php

declare(strict_types=1);

namespace Tests\Feature\Files;

use App\Models\ImportBatch;
use App\Models\Order;
use App\Models\ReportExport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FilesPruneCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_removes_only_old_unreferenced_files(): void
    {
        Storage::fake('local');

        Storage::disk('local')->put('orders/keep.pdf', 'keep');
        Storage::disk('local')->put('orders/keep.docx', 'keep');
        Storage::disk('local')->put('orders/keep-export.pdf', 'keep');
        Storage::disk('local')->put('orders/orphan.pdf', 'orphan');
        Storage::disk('local')->put('orders/new-orphan.pdf', 'new');

        Order::factory()->create([
            'document_path' => 'orders/keep.pdf',
            'generated_docx_path' => 'orders/keep.docx',
            'generated_pdf_path' => 'orders/keep-export.pdf',
        ]);

        $orphanPath = Storage::disk('local')->path('orders/orphan.pdf');
        touch($orphanPath, now()->subDays(30)->getTimestamp());

        $this->assertSame(0, Artisan::call('files:prune', ['--days' => 7]));

        Storage::disk('local')->assertExists('orders/keep.pdf');
        Storage::disk('local')->assertExists('orders/keep.docx');
        Storage::disk('local')->assertExists('orders/keep-export.pdf');
        Storage::disk('local')->assertMissing('orders/orphan.pdf');
        Storage::disk('local')->assertExists('orders/new-orphan.pdf');
    }

    public function test_dry_run_keeps_files(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('orders/orphan.pdf', 'orphan');

        touch(
            Storage::disk('local')->path('orders/orphan.pdf'),
            now()->subDays(30)->getTimestamp(),
        );

        $this->assertSame(0, Artisan::call('files:prune', ['--dry-run' => true]));

        Storage::disk('local')->assertExists('orders/orphan.pdf');
    }

    public function test_import_files_are_pruned_only_when_unreferenced(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('imports/keep.xlsx', 'keep');
        Storage::disk('local')->put('imports/orphan.xlsx', 'orphan');

        ImportBatch::query()->create([
            'type' => 'students',
            'file_name' => 'keep.xlsx',
            'file_path' => 'imports/keep.xlsx',
            'status' => 'previewed',
        ]);

        touch(
            Storage::disk('local')->path('imports/orphan.xlsx'),
            now()->subDays(30)->getTimestamp(),
        );

        $this->assertSame(0, Artisan::call('files:prune', ['--days' => 7]));

        Storage::disk('local')->assertExists('imports/keep.xlsx');
        Storage::disk('local')->assertMissing('imports/orphan.xlsx');
    }

    public function test_report_export_files_are_pruned_only_when_unreferenced(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('report-exports/keep.xlsx', 'keep');
        Storage::disk('local')->put('report-exports/orphan.xlsx', 'orphan');

        ReportExport::query()->create([
            'user_id' => User::factory()->create()->id,
            'report' => 'performance',
            'path' => 'report-exports/keep.xlsx',
        ]);

        touch(
            Storage::disk('local')->path('report-exports/orphan.xlsx'),
            now()->subDays(30)->getTimestamp(),
        );

        $this->assertSame(0, Artisan::call('files:prune', ['--days' => 7]));

        Storage::disk('local')->assertExists('report-exports/keep.xlsx');
        Storage::disk('local')->assertMissing('report-exports/orphan.xlsx');
    }
}
