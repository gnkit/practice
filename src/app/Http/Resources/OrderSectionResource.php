<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\OrderSection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin OrderSection */
class OrderSectionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var OrderSection $section */
        $section = $this->resource;

        return [
            'id' => $section->id,
            'sort_order' => $section->sort_order,
            'number_label' => $section->number_label,
            'body' => $section->body,
            'starts_on' => $section->starts_on?->toDateString(),
            'ends_on' => $section->ends_on?->toDateString(),
            'groups' => OrderGroupResource::collection($this->whenLoaded('groups')),
        ];
    }
}
