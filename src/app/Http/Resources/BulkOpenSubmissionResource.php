<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\DiaryWeek;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Result of the bulk submission-window extension (093).
 *
 * @property array{opened: int, weeks: list<DiaryWeek>, skipped: list<array{diary_id: int, reason: string}>} $resource
 */
class BulkOpenSubmissionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var array{opened: int, weeks: list<DiaryWeek>, skipped: list<array{diary_id: int, reason: string}>} $result */
        $result = $this->resource;

        return [
            'opened' => $result['opened'],
            'weeks' => DiaryWeekResource::collection($result['weeks'])->resolve(),
            'skipped' => $result['skipped'],
        ];
    }
}
