<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\ReportExport;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Report exports are a delivery artifact: the report can be rebuilt, so the
 * xlsx and its row are removed after the retention window. Deletion is
 * bounded and the file is removed after the row commit; an orphan left by a
 * crash is picked up by `files:prune`.
 */
final class PruneReportExportsCommand extends Command
{
    /** @var string */
    protected $signature = 'reports:prune
        {--days= : Override retention days}
        {--dry-run : Count matching exports without deleting them}';

    /** @var string */
    protected $description = 'Delete completed report exports older than the retention period';

    public function handle(): int
    {
        $days = $this->retentionDays();

        if ($days === null) {
            return self::FAILURE;
        }

        $cutoff = now()->subDays($days);
        $query = ReportExport::query()->where('created_at', '<', $cutoff);

        if ((bool) $this->option('dry-run')) {
            $this->info(sprintf(
                'Report exports matching retention: %d (dry run, nothing deleted; cutoff %s)',
                $query->count(),
                $cutoff->toDateTimeString(),
            ));

            return self::SUCCESS;
        }

        $deleted = 0;
        /** @var list<string> $paths */
        $paths = [];

        $query->orderBy('id')->chunkById(200, static function (Collection $chunk) use (&$deleted, &$paths): void {
            foreach ($chunk as $export) {
                if ($export->path !== null) {
                    $paths[] = $export->path;
                }
            }

            $deleted += $chunk->count();

            ReportExport::query()->whereKey($chunk->modelKeys())->delete();
        });

        $paths = array_values(array_unique($paths));

        if ($paths !== []) {
            Storage::disk('local')->delete($paths);
        }

        $this->info(sprintf(
            'Report exports pruned: deleted=%d, files=%d (cutoff %s)',
            $deleted,
            count($paths),
            $cutoff->toDateTimeString(),
        ));

        Log::info('Report export retention prune completed.', [
            'deleted' => $deleted,
            'files' => count($paths),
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
            $days = (int) config('reports.retention.exports_days');

            if ($days < 1) {
                $this->error('reports.retention.exports_days must be a positive integer.');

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
