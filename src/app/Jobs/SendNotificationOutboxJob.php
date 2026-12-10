<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\NotificationOutboxStatus;
use App\Models\NotificationOutbox;
use App\Services\Notifications\NotificationOutboxSender;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Delivers the outbox rows created by the domain transaction. Rows exist
 * before the commit, so a crash between commit and dispatch is covered by the
 * hourly `notifications:retry-outbox` command.
 */
final class SendNotificationOutboxJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    /**
     * @param  list<int>  $ids
     */
    public function __construct(public readonly array $ids) {}

    public function handle(NotificationOutboxSender $sender): void
    {
        NotificationOutbox::query()
            ->whereIn('id', $this->ids)
            ->where('status', NotificationOutboxStatus::Pending->value)
            ->orderBy('id')
            ->get()
            ->each(static fn (NotificationOutbox $outbox) => $sender->attempt($outbox));
    }
}
