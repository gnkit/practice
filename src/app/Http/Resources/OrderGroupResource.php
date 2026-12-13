<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\OrderGroup;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin OrderGroup */
class OrderGroupResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var OrderGroup $group */
        $group = $this->resource;

        return [
            'id' => $group->id,
            'sort_order' => $group->sort_order,
            'group_id' => $group->group_id,
            'group_label' => $group->group_label,
            'program' => $this->whenLoaded('group', fn () => $group->group->program === null ? null : [
                'id' => $group->group->program->id,
                'code' => $group->group->program->code,
                'name' => $group->group->program->name_ru,
            ]),
            'students' => OrderGroupStudentResource::collection($this->whenLoaded('students')),
        ];
    }
}
