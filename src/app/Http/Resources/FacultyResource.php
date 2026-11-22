<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Faculty;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Faculty */
class FacultyResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Faculty $faculty */
        $faculty = $this->resource;

        return [
            'id' => $faculty->id,
            'name' => $faculty->name_en ?: $faculty->name_kz ?: $faculty->name_ru,
            'name_ru' => $faculty->name_ru,
            'name_kz' => $faculty->name_kz,
            'name_en' => $faculty->name_en,
            'created_at' => $faculty->created_at?->toIso8601String(),
            'updated_at' => $faculty->updated_at?->toIso8601String(),
        ];
    }
}
