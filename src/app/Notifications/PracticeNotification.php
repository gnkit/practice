<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Database-only notification. `data` carries an i18n key and params; no
 * localized text is stored, because users have no locale column.
 */
abstract class PracticeNotification extends Notification
{
    /**
     * @param  array<string, mixed>  $params
     */
    public function __construct(
        public readonly string $key,
        public readonly array $params,
        public readonly string $url,
        protected readonly ?string $dedupeKey = null,
    ) {}

    /**
     * Database only: no email, push, SMS or chat channels are ever used.
     *
     * @return list<string>
     */
    public function via(mixed $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(mixed $notifiable): array
    {
        $data = [
            'key' => $this->key,
            'params' => $this->params,
            'url' => $this->url,
        ];

        if ($this->dedupeKey !== null) {
            $data['dedupe_key'] = $this->dedupeKey;
        }

        return $data;
    }
}
