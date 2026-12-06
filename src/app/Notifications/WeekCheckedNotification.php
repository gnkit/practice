<?php

declare(strict_types=1);

namespace App\Notifications;

final class WeekCheckedNotification extends PracticeNotification
{
    /**
     * @param  array<string, mixed>  $params
     */
    public function __construct(array $params, string $url)
    {
        parent::__construct('notifications.weekChecked', $params, $url);
    }
}
