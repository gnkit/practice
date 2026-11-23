<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Assignment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Assignment */
class AssignmentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Assignment $assignment */
        $assignment = $this->resource;

        return [
            'id' => $assignment->id,
            'section_label' => $assignment->section_label,
            'order' => $this->whenLoaded('order', fn (): array => [
                'id' => $assignment->order->id,
                'number' => $assignment->order->number,
                'order_date' => $assignment->order->order_date->toDateString(),
            ]),
            'student' => $this->whenLoaded('student', fn (): array => [
                'id' => $assignment->student->id,
                'full_name' => $assignment->student->fullName(),
                'iin' => $assignment->student->iin,
            ]),
            'practice_type' => $this->whenLoaded('practiceType', fn (): array => [
                'id' => $assignment->practiceType->id,
                'code' => $assignment->practiceType->code,
                'name' => $assignment->practiceType->name_ru,
            ]),
            'program_id' => $assignment->program_id,
            'program_code' => $assignment->program_code,
            'program_name' => $assignment->program_name,
            'group' => $this->whenLoaded('group', fn (): ?array => $assignment->group === null ? null : [
                'id' => $assignment->group->id,
                'code' => $assignment->group->code,
            ]),
            'group_name' => $assignment->group_name,
            'course' => $assignment->course,
            'language' => $assignment->language,
            'starts_on' => $assignment->starts_on->toDateString(),
            'ends_on' => $assignment->ends_on->toDateString(),
            'submission_deadline' => $assignment->submission_deadline?->toDateString(),
            'place_name' => $assignment->place_name,
            'institution' => $this->whenLoaded('institution', fn (): ?array => $assignment->institution === null ? null : [
                'id' => $assignment->institution->id,
                'name' => $assignment->institution->name,
            ]),
            'note' => $assignment->note,
            'status' => $assignment->status,
            'reviewers' => AssignmentReviewerResource::collection(
                $this->whenLoaded('reviewers'),
            ),
            'created_at' => $assignment->created_at?->toIso8601String(),
        ];
    }
}
