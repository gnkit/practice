<?php

declare(strict_types=1);

namespace App\Notifications;

final class SlaOverdueNotification extends PracticeNotification
{
    /**
     * @param  array<string, mixed>  $params
     */
    public function __construct(array $params, string $url, string $dedupeKey)
    {
        parent::__construct('notifications.slaOverdue', $params, $url, $dedupeKey);
    }
}
