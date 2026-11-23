<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Order */
class OrderResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Order $order */
        $order = $this->resource;

        return [
            'id' => $order->id,
            'number' => $order->number,
            'order_date' => $order->order_date->toDateString(),
            'faculty_id' => $order->faculty_id,
            'faculty' => $this->whenLoaded('faculty', fn (): ?array => $order->faculty === null ? null : [
                'id' => $order->faculty->id,
                'name' => $order->faculty->name_ru,
            ]),
            'default_starts_on' => $order->default_starts_on?->toDateString(),
            'default_ends_on' => $order->default_ends_on?->toDateString(),
            'has_document' => $order->document_path !== null,
            'assignments_count' => (int) $order->getAttribute('assignments_count'),
            'created_at' => $order->created_at?->toIso8601String(),
        ];
    }
}
