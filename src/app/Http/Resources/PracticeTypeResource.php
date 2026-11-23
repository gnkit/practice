<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\PracticeType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PracticeType */
class PracticeTypeResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var PracticeType $type */
        $type = $this->resource;

        return [
            'id' => $type->id,
            'name' => $type->name_en ?: $type->name_kz ?: $type->name_ru,
            'name_ru' => $type->name_ru,
            'name_kz' => $type->name_kz,
            'name_en' => $type->name_en,
            'created_at' => $type->created_at?->toIso8601String(),
        ];
    }
}
