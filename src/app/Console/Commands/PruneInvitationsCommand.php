<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\UserInvitation;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Only used invitations are retained for the audit window. A pending or
 * expired invitation is left alone: it still records that a link was issued,
 * and it cannot be accepted after expires_at.
 */
final class PruneInvitationsCommand extends Command
{
    /** @var string */
    protected $signature = 'invitations:prune
        {--days= : Override retention days}
        {--dry-run : Count matching invitations without deleting them}';

    /** @var string */
    protected $description = 'Delete used invitations older than the retention period';

    public function handle(): int
    {
        $days = $this->retentionDays();

        if ($days === null) {
            return self::FAILURE;
        }

        $cutoff = now()->subDays($days);
        $query = UserInvitation::query()
            ->whereNotNull('used_at')
            ->where('used_at', '<', $cutoff);

        if ((bool) $this->option('dry-run')) {
            $this->info(sprintf(
                'Used invitations matching retention: %d (dry run, nothing deleted; cutoff %s)',
                $query->count(),
                $cutoff->toDateTimeString(),
            ));

            return self::SUCCESS;
        }

        $deleted = $query->delete();

        $this->info(sprintf(
            'Used invitations pruned: deleted=%d (cutoff %s)',
            $deleted,
            $cutoff->toDateTimeString(),
        ));

        Log::info('Invitation retention prune completed.', [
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
            $days = (int) config('reports.retention.invitations_days');

            if ($days < 1) {
                $this->error('reports.retention.invitations_days must be a positive integer.');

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
