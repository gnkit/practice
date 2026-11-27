<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Group;
use App\Support\LocalizedName;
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
            'name' => LocalizedName::resolve($group->name_ru, $group->name_kk, $group->name_en),
            'name_ru' => $group->name_ru,
            'name_kk' => $group->name_kk,
            'name_en' => $group->name_en,
            'code' => $group->code,
            'course' => $group->course,
            'language' => $group->language,
            'program_id' => $group->program_id,
            'program' => $this->whenLoaded('program', fn (): array => [
                'id' => $group->program->id,
                'code' => $group->program->code,
                'name' => LocalizedName::resolve(
                    $group->program->name_ru,
                    $group->program->name_kk,
                    $group->program->name_en,
                ),
            ]),
            'created_at' => $group->created_at?->toIso8601String(),
            'updated_at' => $group->updated_at?->toIso8601String(),
        ];
    }
}
