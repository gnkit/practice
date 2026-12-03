<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Program;
use App\Support\LocalizedName;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Program */
class ProgramResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Program $program */
        $program = $this->resource;

        return [
            'id' => $program->id,
            'name' => LocalizedName::resolve($program->name_ru, $program->name_kk, $program->name_en),
            'name_ru' => $program->name_ru,
            'name_kk' => $program->name_kk,
            'name_en' => $program->name_en,
            'code' => $program->code,
            'level' => $program->level,
            'department_id' => $program->department_id,
            'program_group_id' => $program->program_group_id,
            'program_group' => $this->whenLoaded('programGroup', fn (): ?array => $program->programGroup === null ? null : [
                'id' => $program->programGroup->id,
                'code' => $program->programGroup->code,
                'name' => LocalizedName::resolve(
                    $program->programGroup->name_ru,
                    $program->programGroup->name_kk,
                    $program->programGroup->name_en,
                ),
            ]),
            'department' => $this->whenLoaded('department', fn (): array => [
                'id' => $program->department->id,
                'name' => LocalizedName::resolve(
                    $program->department->name_ru,
                    $program->department->name_kk,
                    $program->department->name_en,
                ),
            ]),
            'created_at' => $program->created_at?->toIso8601String(),
            'updated_at' => $program->updated_at?->toIso8601String(),
        ];
    }
}
