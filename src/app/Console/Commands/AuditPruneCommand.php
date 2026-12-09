<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\AuditLog;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;

final class AuditPruneCommand extends Command
{
    /** @var string */
    protected $signature = 'audit:prune
        {--days= : Override retention days}
        {--dry-run : Count matching rows without deleting them}';

    /** @var string */
    protected $description = 'Delete audit log rows older than the retention period';

    public function handle(): int
    {
        $days = $this->retentionDays();

        if ($days === null) {
            return self::FAILURE;
        }

        $cutoff = now()->subDays($days);
        $query = AuditLog::query()->where('created_at', '<', $cutoff);

        if ((bool) $this->option('dry-run')) {
            $this->info(sprintf(
                'Audit logs matching retention: %d (dry run, nothing deleted; cutoff %s)',
                $query->count(),
                $cutoff->toDateTimeString(),
            ));

            return self::SUCCESS;
        }

        $deleted = 0;

        $query->orderBy('id')->chunkById(500, static function (Collection $chunk) use (&$deleted): void {
            $deleted += $chunk->count();

            AuditLog::query()->whereKey($chunk->modelKeys())->delete();
        });

        $this->info(sprintf(
            'Audit logs pruned: deleted=%d (cutoff %s)',
            $deleted,
            $cutoff->toDateTimeString(),
        ));

        Log::info('Audit log retention prune completed.', [
            'deleted' => $deleted,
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
            $days = (int) config('audit.retention_days');

            if ($days < 1) {
                $this->error('audit.retention_days must be a positive integer.');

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
