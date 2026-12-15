<?php

declare(strict_types=1);

namespace App\Notifications;

/** Database-only notification for the order approval workflow. */
final class OrderWorkflowNotification extends PracticeNotification
{
    /**
     * @param  array{key: string, order_id: int, number: string}  $params
     */
    public function __construct(array $params, string $url)
    {
        parent::__construct($params['key'], $params, $url);
    }
}
