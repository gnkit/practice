<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\DiaryWeekStatus;
use App\Models\DiaryWeek;
use App\Services\Diaries\WeekGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin DiaryWeek */
class DiaryWeekResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var DiaryWeek $week */
        $week = $this->resource;
        $diary = $week->diary;

        [$startsOn, $endsOn] = WeekGenerator::boundsFor(
            $diary->starts_on->toDateString(),
            $diary->ends_on->toDateString(),
            $week->number,
        );

        $isOverdue = $week->status === DiaryWeekStatus::Draft
            && CarbonImmutable::today()->gt($endsOn);

        $isLate = $week->submitted_at !== null
            && $week->submitted_at->toDateString() > $endsOn->toDateString();

        return [
            'id' => $week->id,
            'number' => $week->number,
            'starts_on' => $startsOn->toDateString(),
            'ends_on' => $endsOn->toDateString(),
            'status' => $week->status->value,
            'student_comment' => $week->student_comment,
            'reviewer_comment' => $week->reviewer_comment,
            'submitted_at' => $week->submitted_at?->toIso8601String(),
            'is_overdue' => $isOverdue,
            'is_late' => $isLate,
            'attachments' => AttachmentResource::collection($this->whenLoaded('attachments')),
        ];
    }
}
