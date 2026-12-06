<?php

declare(strict_types=1);

namespace App\Notifications;

final class WeekSubmittedNotification extends PracticeNotification
{
    /**
     * @param  array<string, mixed>  $params
     */
    public function __construct(array $params, string $url)
    {
        parent::__construct('notifications.weekSubmitted', $params, $url);
    }
}
