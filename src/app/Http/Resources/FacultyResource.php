<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Faculty;
use App\Support\LocalizedName;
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
            'name' => LocalizedName::resolve($faculty->name_ru, $faculty->name_kk, $faculty->name_en),
            'name_ru' => $faculty->name_ru,
            'name_kk' => $faculty->name_kk,
            'name_en' => $faculty->name_en,
            'created_at' => $faculty->created_at?->toIso8601String(),
            'updated_at' => $faculty->updated_at?->toIso8601String(),
        ];
    }
}
