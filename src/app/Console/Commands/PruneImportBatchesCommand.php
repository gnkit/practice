<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\ImportBatchStatus;
use App\Models\ImportBatch;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Unfinished import previews keep row-level PII (full IIN, name, email) until
 * they are committed. A committed batch keeps totals only and is never
 * touched. This command removes abandoned previews and their uploaded files.
 */
final class PruneImportBatchesCommand extends Command
{
    /** @var string */
    protected $signature = 'imports:prune
        {--days= : Override retention days}
        {--dry-run : Count matching batches without deleting them}';

    /** @var string */
    protected $description = 'Delete unfinished import previews older than the retention period';

    public function handle(): int
    {
        $days = $this->retentionDays();

        if ($days === null) {
            return self::FAILURE;
        }

        $cutoff = now()->subDays($days);
        $query = ImportBatch::query()
            ->where('status', '!=', ImportBatchStatus::Committed->value)
            ->where('created_at', '<', $cutoff);

        if ((bool) $this->option('dry-run')) {
            $this->info(sprintf(
                'Import previews matching retention: %d (dry run, nothing deleted; cutoff %s)',
                $query->count(),
                $cutoff->toDateTimeString(),
            ));

            return self::SUCCESS;
        }

        $deleted = 0;
        /** @var list<string> $paths */
        $paths = [];

        $query->orderBy('id')->chunkById(500, static function (Collection $chunk) use (&$deleted, &$paths): void {
            // A batch may be committed between the outer select and this
            // callback. Re-check status under the delete so a committed batch
            // and its file are never removed.
            $stale = ImportBatch::query()
                ->whereIn('id', $chunk->modelKeys())
                ->where('status', '!=', ImportBatchStatus::Committed->value)
                ->get(['id', 'file_path']);

            foreach ($stale as $batch) {
                if ($batch->file_path !== null) {
                    $paths[] = $batch->file_path;
                }
            }

            $deleted += $stale->count();

            if ($stale->isNotEmpty()) {
                ImportBatch::query()->whereKey($stale->modelKeys())->delete();
            }
        });

        foreach (array_values(array_unique($paths)) as $path) {
            Storage::disk('local')->delete($path);
        }

        $this->info(sprintf(
            'Import previews pruned: deleted=%d, files=%d (cutoff %s)',
            $deleted,
            count(array_unique($paths)),
            $cutoff->toDateTimeString(),
        ));

        Log::info('Import preview retention prune completed.', [
            'deleted' => $deleted,
            'files' => count(array_unique($paths)),
            'days' => $days,
            'cutoff' => $cutoff->toDateTimeString(),
        ]);

        return self::SUCCESS;
    }

    private function retentionDays(): ?int
    {
        $option = $this->option('days');

        if ($this->input->hasParameterOption('--days') && $option === null) {
            $this->error('The --days option must be a positive integer.');

            return null;
        }

        if ($option === null) {
            $days = (int) config('imports.retention_days');

            if ($days < 1) {
                $this->error('imports.retention_days must be a positive integer.');

                return null;
            }

            return $days;
        }

        $raw = trim((string) $option);

        if ($raw === '' || ! ctype_digit($raw) || (int) $raw < 1) {
            $this->error('The --days option must be a positive integer.');

            return null;
        }

        return (int) $raw;
    }
}
