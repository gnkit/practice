<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\DiaryWeekStatus;
use App\Models\Diary;
use App\Models\DiaryWeek;
use App\Services\Diaries\WeekGenerator;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Diary */
class DiaryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Diary $diary */
        $diary = $this->resource;

        return [
            'id' => $diary->id,
            'starts_on' => $diary->starts_on->toDateString(),
            'ends_on' => $diary->ends_on->toDateString(),
            'final_grade' => $diary->final_grade,
            'status' => $this->status($diary),
            'assignment' => $this->whenLoaded('assignment', fn (): array => [
                'id' => $diary->assignment->id,
                'order' => [
                    'id' => $diary->assignment->order->id,
                    'number' => $diary->assignment->order->number,
                ],
                'student' => [
                    'id' => $diary->assignment->student->id,
                    'full_name' => $diary->assignment->student->fullName() !== ''
                        ? $diary->assignment->student->fullName()
                        : (string) $diary->assignment->student->name,
                    'iin' => $diary->assignment->student->iin,
                ],
                'institution' => [
                    'id' => $diary->assignment->institution->id,
                    'name' => $diary->assignment->institution->name,
                ],
            ]),
            'weeks' => $this->weeks($diary),
            'reviewers' => DiaryReviewerResource::collection($this->whenLoaded('reviewers')),
            'created_at' => $diary->created_at?->toIso8601String(),
        ];
    }

    private function status(Diary $diary): string
    {
        if ($diary->final_grade !== null) {
            return 'graded';
        }

        $diary->loadMissing('weeks');

        $statuses = $diary->weeks->pluck('status');

        if ($statuses->isEmpty()) {
            return 'draft';
        }

        if ($statuses->every(fn (DiaryWeekStatus $status): bool => $status === DiaryWeekStatus::Checked)) {
            return 'checked';
        }

        $done = [DiaryWeekStatus::Submitted, DiaryWeekStatus::Checked];

        if ($statuses->every(fn (DiaryWeekStatus $status): bool => in_array($status, $done, true))) {
            return 'submitted';
        }

        if ($statuses->contains(fn (DiaryWeekStatus $status): bool => in_array($status, $done, true))) {
            return 'in_progress';
        }

        return 'draft';
    }

    /**
     * @return list<array<string, mixed>>|mixed
     */
    private function weeks(Diary $diary): mixed
    {
        return $this->whenLoaded('weeks', function () use ($diary): array {
            return $diary->weeks->map(function (DiaryWeek $week) use ($diary): array {
                [$startsOn, $endsOn] = WeekGenerator::boundsFor(
                    $diary->starts_on->toDateString(),
                    $diary->ends_on->toDateString(),
                    $week->number,
                );

                return [
                    'id' => $week->id,
                    'number' => $week->number,
                    'starts_on' => $startsOn->toDateString(),
                    'ends_on' => $endsOn->toDateString(),
                    'status' => $week->status->value,
                    'student_comment' => $week->student_comment,
                    'reviewer_comment' => $week->reviewer_comment,
                ];
            })->all();
        });
    }
}
