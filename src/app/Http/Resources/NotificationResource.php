<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Notifications\DatabaseNotification;

/** @mixin DatabaseNotification */
class NotificationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var DatabaseNotification $notification */
        $notification = $this->resource;

        /** @var array{key?: string, params?: array<string, mixed>, url?: string} $data */
        $data = $notification->data;

        return [
            'id' => (string) $notification->id,
            'key' => (string) ($data['key'] ?? ''),
            'params' => $data['params'] ?? [],
            'url' => (string) ($data['url'] ?? ''),
            'read_at' => $notification->read_at?->toIso8601String(),
            'created_at' => $notification->created_at?->toIso8601String(),
        ];
    }
}
