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
            // Institutions keep one name; the key stays present so the SPA
            // contract is identical to the other reference resources.
            'name_kk' => null,
            'name_en' => null,
            'bin' => $institution->bin,
            'region' => $institution->region,
            'address' => $institution->address,
            'contract_number' => $institution->contract_number,
            'contract_starts_on' => $institution->contract_starts_on?->toDateString(),
            'contract_ends_on' => $institution->contract_ends_on?->toDateString(),
            'quota' => $institution->quota,
            'can_delete' => ($request->user()?->can('orders.manage') ?? false)
                && (int) $institution->getAttribute('assignments_count') === 0
                && (int) $institution->getAttribute('users_count') === 0,
            'created_at' => $institution->created_at?->toIso8601String(),
        ];
    }
}
