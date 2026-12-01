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
            'has_document' => $order->document_path !== null,
            'assignments_count' => (int) $order->getAttribute('assignments_count'),
            'can_delete' => ($request->user()?->can('orders.manage') ?? false)
                && (int) $order->getAttribute('assignments_total_count') === 0,
            'periods' => OrderPeriodResource::collection($this->whenLoaded('periods')),
            'created_at' => $order->created_at?->toIso8601String(),
        ];
    }
}
