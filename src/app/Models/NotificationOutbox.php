<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\NotificationOutboxStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $notification_class
 * @property string $notifiable_type
 * @property int $notifiable_id
 * @property array<string, mixed> $payload
 * @property NotificationOutboxStatus $status
 * @property int $attempts
 * @property string|null $error
 * @property Carbon|null $next_attempt_at
 */
#[Fillable([
    'notification_class',
    'notifiable_type',
    'notifiable_id',
    'payload',
    'status',
    'attempts',
    'error',
    'next_attempt_at',
])]
class NotificationOutbox extends Model
{
    /** @var string */
    protected $table = 'notification_outbox';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'status' => NotificationOutboxStatus::class,
            'attempts' => 'integer',
            'next_attempt_at' => 'datetime',
        ];
    }
}
