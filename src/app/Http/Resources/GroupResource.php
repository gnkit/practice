<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Group;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Group */
class GroupResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Group $group */
        $group = $this->resource;

        return [
            'id' => $group->id,
            'name' => $group->name_en ?: $group->name_kz ?: $group->name_ru,
            'name_ru' => $group->name_ru,
            'name_kz' => $group->name_kz,
            'name_en' => $group->name_en,
            'code' => $group->code,
            'course' => $group->course,
            'language' => $group->language,
            'program_id' => $group->program_id,
            'program' => $this->whenLoaded('program', fn (): array => [
                'id' => $group->program->id,
                'code' => $group->program->code,
                'name' => $group->program->name_en ?: $group->program->name_kz ?: $group->program->name_ru,
            ]),
            'created_at' => $group->created_at?->toIso8601String(),
            'updated_at' => $group->updated_at?->toIso8601String(),
        ];
    }
}
