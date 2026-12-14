<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\PracticeType;
use App\Support\LocalizedName;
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
            'code' => $type->code,
            'name' => LocalizedName::resolve($type->name_ru, $type->name_kk, $type->name_en),
            'name_ru' => $type->name_ru,
            'name_kk' => $type->name_kk,
            'name_en' => $type->name_en,
            'created_at' => $type->created_at?->toIso8601String(),
            'updated_at' => $type->updated_at?->toIso8601String(),
        ];
    }
}
