<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\NotificationOutboxStatus;
use App\Models\NotificationOutbox;
use App\Notifications\SlaDigestNotification;
use Illuminate\Console\Command;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;

final class PruneNotificationsCommand extends Command
{
    /** @var string */
    protected $signature = 'notifications:prune
        {--sla-days=15 : Keep SLA digests for this many days}
        {--read-days=90 : Keep read event notifications for this many days}
        {--unread-days=180 : Keep unread event notifications for this many days}
        {--keep=100 : Keep at most this many newest notifications per user; 0 disables the cap}
        {--outbox-sent-days=7 : Keep delivered outbox rows for this many days}
        {--outbox-failed-days=30 : Keep failed outbox rows for this many days}';

    /** @var string */
    protected $description = 'Delete old in-app notifications and cap each user\'s history';

    /**
     * @var list<string>
     */
    private const LEGACY_SLA_TYPES = [
        'App\\Notifications\\SlaDueSoonNotification',
        'App\\Notifications\\SlaOverdueNotification',
    ];

    public function handle(): int
    {
        $now = now();
        $slaDays = max(1, (int) $this->option('sla-days'));
        $readDays = max(1, (int) $this->option('read-days'));
        $unreadDays = max(1, (int) $this->option('unread-days'));
        $keep = max(0, (int) $this->option('keep'));

        $slaTypes = [SlaDigestNotification::class, ...self::LEGACY_SLA_TYPES];

        $sla = DatabaseNotification::query()
            ->whereIn('type', $slaTypes)
            ->where('created_at', '<', $now->copy()->subDays($slaDays))
            ->delete();

        $read = DatabaseNotification::query()
            ->whereNotIn('type', $slaTypes)
            ->whereNotNull('read_at')
            ->where('created_at', '<', $now->copy()->subDays($readDays))
            ->delete();

        $unread = DatabaseNotification::query()
            ->whereNotIn('type', $slaTypes)
            ->whereNull('read_at')
            ->where('created_at', '<', $now->copy()->subDays($unreadDays))
            ->delete();

        $overCap = $keep > 0 ? $this->deleteOverCap($keep) : 0;

        $outboxSentDays = max(1, (int) $this->option('outbox-sent-days'));
        $outboxFailedDays = max(1, (int) $this->option('outbox-failed-days'));

        $outboxSent = NotificationOutbox::query()
            ->where('status', NotificationOutboxStatus::Sent->value)
            ->where('updated_at', '<', $now->copy()->subDays($outboxSentDays))
            ->delete();

        $outboxFailed = NotificationOutbox::query()
            ->where('status', NotificationOutboxStatus::Failed->value)
            ->where('updated_at', '<', $now->copy()->subDays($outboxFailedDays))
            ->delete();

        $this->info(sprintf(
            'Notifications pruned: sla=%d, read=%d, unread=%d, over_cap=%d, outbox_sent=%d, outbox_failed=%d',
            $sla,
            $read,
            $unread,
            $overCap,
            $outboxSent,
            $outboxFailed,
        ));

        return self::SUCCESS;
    }

    private function deleteOverCap(int $keep): int
    {
        // MySQL 8 window function: rank newest notifications per user and
        // delete everything after the first $keep. The outer derived table is
        // required because MySQL cannot delete from the table being ranked.
        return DB::delete(
            <<<'SQL'
                DELETE n FROM notifications n
                JOIN (
                    SELECT id FROM (
                        SELECT id,
                               ROW_NUMBER() OVER (
                                   PARTITION BY notifiable_type, notifiable_id
                                   ORDER BY created_at DESC, id DESC
                               ) AS rn
                        FROM notifications
                    ) ranked
                    WHERE ranked.rn > ?
                ) extra ON extra.id = n.id
            SQL,
            [$keep],
        );
    }
}
