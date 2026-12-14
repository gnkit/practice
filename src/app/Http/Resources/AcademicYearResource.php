<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\AcademicYear;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AcademicYear */
class AcademicYearResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var AcademicYear $year */
        $year = $this->resource;

        return [
            'id' => $year->id,
            'name' => $year->year,
            'year' => $year->year,
            'starts_on' => $year->starts_on?->toDateString(),
            'ends_on' => $year->ends_on?->toDateString(),
            'created_at' => $year->created_at?->toIso8601String(),
            'updated_at' => $year->updated_at?->toIso8601String(),
        ];
    }
}
