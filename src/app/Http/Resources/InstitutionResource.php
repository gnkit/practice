<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Institution;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Institution */
class InstitutionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Institution $institution */
        $institution = $this->resource;

        return [
            'id' => $institution->id,
            'name' => $institution->name,
            'name_ru' => $institution->name,
            'bin' => $institution->bin,
            'region' => $institution->region,
            'address' => $institution->address,
            'can_delete' => ($request->user()?->can('orders.manage') ?? false)
                && (int) $institution->getAttribute('assignments_count') === 0
                && (int) $institution->getAttribute('users_count') === 0,
            'created_at' => $institution->created_at?->toIso8601String(),
        ];
    }
}
