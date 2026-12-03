<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\ProgramGroup;
use App\Support\LocalizedName;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ProgramGroup */
class ProgramGroupResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var ProgramGroup $programGroup */
        $programGroup = $this->resource;

        return [
            'id' => $programGroup->id,
            'name' => LocalizedName::resolve(
                $programGroup->name_ru,
                $programGroup->name_kk,
                $programGroup->name_en,
            ),
            'name_ru' => $programGroup->name_ru,
            'name_kk' => $programGroup->name_kk,
            'name_en' => $programGroup->name_en,
            'code' => $programGroup->code,
            'department_id' => $programGroup->department_id,
            'department' => $this->whenLoaded('department', function () use ($programGroup): ?array {
                $department = $programGroup->department;

                if ($department === null) {
                    return null;
                }

                return [
                    'id' => $department->id,
                    'name' => LocalizedName::resolve(
                        $department->name_ru,
                        $department->name_kk,
                        $department->name_en,
                    ),
                ];
            }),
            'created_at' => $programGroup->created_at?->toIso8601String(),
            'updated_at' => $programGroup->updated_at?->toIso8601String(),
        ];
    }
}
