<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $notification_class
 * @property string $notifiable_type
 * @property int $notifiable_id
 * @property array<string, mixed> $payload
 * @property string $status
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
            'attempts' => 'integer',
            'next_attempt_at' => 'datetime',
        ];
    }
}
