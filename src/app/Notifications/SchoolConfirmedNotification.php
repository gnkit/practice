<?php

declare(strict_types=1);

namespace App\Notifications;

final class SchoolConfirmedNotification extends PracticeNotification
{
    /**
     * @param  array<string, mixed>  $params
     */
    public function __construct(array $params, string $url)
    {
        parent::__construct('notifications.schoolConfirmed', $params, $url);
    }
}
