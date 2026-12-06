<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DashboardResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var array{
         *     role: string|null,
         *     family: string,
         *     card: array<string, int|float|string|null>
         * } $dashboard
         */
        $dashboard = $this->resource;

        return [
            'role' => $dashboard['role'],
            'family' => $dashboard['family'],
            'card' => $dashboard['card'],
        ];
    }
}
