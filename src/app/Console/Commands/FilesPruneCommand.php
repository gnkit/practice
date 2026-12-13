<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Diary;
use App\Models\DiaryWeek;
use App\Models\ImportBatch;
use App\Models\Order;
use App\Models\ReportExport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

final class FilesPruneCommand extends Command
{
    /** @var string */
    protected $signature = 'files:prune
        {--days=7 : Only remove files older than this many days}
        {--dry-run : List matching files without deleting them}';

    /** @var string */
    protected $description = 'Remove private files that no database row references';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $cutoff = now()->subDays($days)->getTimestamp();
        $dryRun = (bool) $this->option('dry-run');

        $referenced = [];

        foreach (Order::query()->get(['document_path', 'generated_docx_path', 'generated_pdf_path']) as $order) {
            foreach ([$order->document_path, $order->generated_docx_path, $order->generated_pdf_path] as $path) {
                if ($path !== null) {
                    $referenced[(string) $path] = true;
                }
            }
        }

        foreach (DiaryWeek::query()->whereNotNull('report_path')->pluck('report_path') as $path) {
            $referenced[(string) $path] = true;
        }

        foreach (Diary::query()->whereNotNull('school_characteristic_path')->pluck('school_characteristic_path') as $path) {
            $referenced[(string) $path] = true;
        }

        foreach (ImportBatch::query()->whereNotNull('file_path')->pluck('file_path') as $path) {
            $referenced[(string) $path] = true;
        }

        foreach (ReportExport::query()->whereNotNull('path')->pluck('path') as $path) {
            $referenced[(string) $path] = true;
        }

        $paths = [];

        foreach (['orders', 'diaries', 'imports', 'report-exports'] as $directory) {
            foreach (Storage::disk('local')->allFiles($directory) as $path) {
                if (isset($referenced[$path])) {
                    continue;
                }

                $modified = Storage::disk('local')->lastModified($path);

                if ($modified > $cutoff) {
                    continue;
                }

                $paths[] = $path;
            }
        }

        if ($dryRun) {
            foreach ($paths as $path) {
                $this->line($path);
            }

            $this->info(sprintf(
                'Orphan files: %d (dry run, nothing deleted; older than %d days)',
                count($paths),
                $days,
            ));

            return self::SUCCESS;
        }

        foreach ($paths as $path) {
            Storage::disk('local')->delete($path);
        }

        $this->info(sprintf(
            'Orphan files pruned: %d (older than %d days)',
            count($paths),
            $days,
        ));

        Log::info('Private file orphan prune completed.', [
            'deleted' => count($paths),
            'days' => $days,
        ]);

        return self::SUCCESS;
    }
}
