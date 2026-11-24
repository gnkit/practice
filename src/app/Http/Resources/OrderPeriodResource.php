<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\OrderPeriod;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin OrderPeriod */
class OrderPeriodResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var OrderPeriod $period */
        $period = $this->resource;

        return [
            'id' => $period->id,
            'starts_on' => $period->starts_on?->format('Y-m-d'),
            'ends_on' => $period->ends_on?->format('Y-m-d'),
        ];
    }
}
