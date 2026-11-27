<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Department;
use App\Support\LocalizedName;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Department */
class DepartmentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Department $department */
        $department = $this->resource;

        return [
            'id' => $department->id,
            'name' => LocalizedName::resolve($department->name_ru, $department->name_kk, $department->name_en),
            'name_ru' => $department->name_ru,
            'name_kk' => $department->name_kk,
            'name_en' => $department->name_en,
            'faculty_id' => $department->faculty_id,
            'faculty' => $this->whenLoaded('faculty', fn (): array => [
                'id' => $department->faculty->id,
                'name' => LocalizedName::resolve(
                    $department->faculty->name_ru,
                    $department->faculty->name_kk,
                    $department->faculty->name_en,
                ),
            ]),
            'created_at' => $department->created_at?->toIso8601String(),
            'updated_at' => $department->updated_at?->toIso8601String(),
        ];
    }
}
