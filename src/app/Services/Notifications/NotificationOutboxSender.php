<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Enums\NotificationOutboxStatus;
use App\Models\NotificationOutbox;
use App\Models\User;
use App\Notifications\PracticeNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Delivers one outbox row. Shared by the post-commit job and the hourly
 * `notifications:retry-outbox` command, so both paths behave identically.
 */
final class NotificationOutboxSender
{
    public function attempt(NotificationOutbox $outbox): void
    {
        // Atomic claim: the post-commit job and the hourly retry command may
        // both see the same pending row. Only one of them may send it.
        $claimed = NotificationOutbox::query()
            ->whereKey($outbox->getKey())
            ->where('status', NotificationOutboxStatus::Pending->value)
            ->update([
                'status' => NotificationOutboxStatus::Sending,
                'updated_at' => now(),
            ]);

        if ($claimed !== 1) {
            return;
        }

        $outbox->refresh();

        /** @var class-string<PracticeNotification>|null $class */
        $class = $outbox->notification_class;

        $user = User::query()->find($outbox->notifiable_id);

        if ($user === null || $class === null || ! is_subclass_of($class, PracticeNotification::class)) {
            $outbox->forceFill(['status' => NotificationOutboxStatus::Failed])->save();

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
                'status' => NotificationOutboxStatus::Sent,
                'error' => null,
            ])->save();
        } catch (UniqueConstraintViolationException) {
            $this->mergeDuplicate($outbox, $user, $payload);
        } catch (Throwable $exception) {
            $this->scheduleRetry($outbox, $exception);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function mergeDuplicate(NotificationOutbox $outbox, User $user, array $payload): void
    {
        $dedupeKey = $payload['dedupe_key'] ?? null;

        if (is_string($dedupeKey)) {
            $existing = DatabaseNotification::query()
                ->where('notifiable_type', User::class)
                ->where('notifiable_id', $user->id)
                ->where('dedupe_key', $dedupeKey)
                ->first();

            $existing?->forceFill([
                'data' => $payload,
                'read_at' => null,
            ])->save();
        }

        $outbox->forceFill(['status' => NotificationOutboxStatus::Sent, 'error' => null])->save();
    }

    private function scheduleRetry(NotificationOutbox $outbox, Throwable $exception): void
    {
        $attempts = $outbox->attempts + 1;

        $outbox->forceFill([
            'status' => $attempts >= 3 ? NotificationOutboxStatus::Failed : NotificationOutboxStatus::Pending,
            'attempts' => $attempts,
            'error' => mb_substr($exception->getMessage(), 0, 500),
            'next_attempt_at' => now()->addMinutes($attempts * 5),
        ])->save();

        Log::warning('Notification delivery queued for retry.', [
            'notification' => $outbox->notification_class,
            'user_id' => $outbox->notifiable_id,
        ]);
    }
}
