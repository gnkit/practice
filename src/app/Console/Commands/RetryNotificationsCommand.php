<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\NotificationOutboxStatus;
use App\Models\NotificationOutbox;
use App\Services\Notifications\NotificationOutboxSender;
use Illuminate\Console\Command;

final class RetryNotificationsCommand extends Command
{
    /** @var string */
    protected $signature = 'notifications:retry-outbox';

    /** @var string */
    protected $description = 'Retry notifications that were not delivered after their domain transaction committed';

    public function handle(NotificationOutboxSender $sender): int
    {
        $processed = 0;

        // Recover rows whose worker died after claiming them.
        $recovered = NotificationOutbox::query()
            ->where('status', NotificationOutboxStatus::Sending->value)
            ->where('updated_at', '<', now()->subMinutes(15))
            ->update([
                'status' => NotificationOutboxStatus::Pending->value,
                'next_attempt_at' => null,
            ]);

        NotificationOutbox::query()
            ->where('status', NotificationOutboxStatus::Pending->value)
            ->where(static function ($query): void {
                $query->whereNull('next_attempt_at')
                    ->orWhere('next_attempt_at', '<=', now());
            })
            ->chunkById(500, function ($rows) use (&$processed, $sender): void {
                foreach ($rows as $row) {
                    $sender->attempt($row);
                    $processed++;
                }
            });

        $this->info(sprintf(
            'Notification retries processed: %d (stale recovered: %d)',
            $processed,
            $recovered,
        ));

        return self::SUCCESS;
    }
}
