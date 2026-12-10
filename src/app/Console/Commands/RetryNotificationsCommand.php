<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\NotificationOutbox;
use App\Models\User;
use App\Notifications\PracticeNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;
use Throwable;

final class RetryNotificationsCommand extends Command
{
    /** @var string */
    protected $signature = 'notifications:retry-outbox';

    /** @var string */
    protected $description = 'Retry notifications that failed after their domain transaction committed';

    public function handle(): int
    {
        $processed = 0;

        NotificationOutbox::query()
            ->where('status', 'pending')
            ->where(static function ($query): void {
                $query->whereNull('next_attempt_at')
                    ->orWhere('next_attempt_at', '<=', now());
            })
            ->chunkById(500, function ($rows) use (&$processed): void {
                foreach ($rows as $row) {
                    $this->attempt($row);
                    $processed++;
                }
            });

        $this->info(sprintf('Notification retries processed: %d', $processed));

        return self::SUCCESS;
    }

    private function attempt(NotificationOutbox $outbox): void
    {
        /** @var class-string<PracticeNotification>|null $class */
        $class = $outbox->notification_class;

        $user = User::query()->find($outbox->notifiable_id);

        if ($user === null || $class === null || ! is_subclass_of($class, PracticeNotification::class)) {
            $outbox->forceFill(['status' => 'failed'])->save();

            return;
        }

        /** @var array<string, mixed> $payload */
        $payload = $outbox->payload;
        $arguments = [
            $payload['params'] ?? [],
            (string) ($payload['url'] ?? ''),
        ];

        if (isset($payload['dedupe_key'])) {
            $arguments[] = (string) $payload['dedupe_key'];
        }

        try {
            /** @var PracticeNotification $notification */
            $notification = new $class(...$arguments);
            Notification::send([$user], $notification);

            $outbox->forceFill([
                'status' => 'sent',
                'error' => null,
            ])->save();
        } catch (Throwable $exception) {
            $attempts = $outbox->attempts + 1;

            $outbox->forceFill([
                'status' => $attempts >= 3 ? 'failed' : 'pending',
                'attempts' => $attempts,
                'error' => mb_substr($exception->getMessage(), 0, 500),
                'next_attempt_at' => now()->addMinutes($attempts * 5),
            ])->save();
        }
    }
}
