<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Program;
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
            'name' => $program->name_en ?: $program->name_kz ?: $program->name_ru,
            'name_ru' => $program->name_ru,
            'name_kz' => $program->name_kz,
            'name_en' => $program->name_en,
            'code' => $program->code,
            'level' => $program->level,
            'department_id' => $program->department_id,
            'department' => $this->whenLoaded('department', fn (): array => [
                'id' => $program->department->id,
                'name' => $program->department->name_en
                    ?: $program->department->name_kz
                    ?: $program->department->name_ru,
            ]),
            'created_at' => $program->created_at?->toIso8601String(),
            'updated_at' => $program->updated_at?->toIso8601String(),
        ];
    }
}
