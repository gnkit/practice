<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Order;
use Illuminate\Http\Request;

/** @mixin Order */
class OrderDetailResource extends OrderResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Order $order */
        $order = $this->resource;

        return array_merge(parent::toArray($request), [
            'preamble' => $order->preamble,
            'basis' => $order->basis,
            'signatory_label' => $order->signatory_label,
            'controller_label' => $order->controller_label,
            'sections' => OrderSectionResource::collection($this->whenLoaded('sections')),
        ]);
    }
}
