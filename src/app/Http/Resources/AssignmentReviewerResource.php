<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\AssignmentReviewer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AssignmentReviewer */
class AssignmentReviewerResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var AssignmentReviewer $reviewer */
        $reviewer = $this->resource;

        return [
            'id' => $reviewer->id,
            'user_id' => $reviewer->user_id,
            'user' => $this->whenLoaded('user', fn (): array => [
                'id' => $reviewer->user->id,
                'full_name' => $reviewer->user->fullName(),
                'iin' => $reviewer->user->iin,
            ]),
            'label' => $reviewer->label,
            'reviewer_name' => $reviewer->reviewer_name,
            'reviewer_position' => $reviewer->reviewer_position,
            'reviewer_degree' => $reviewer->reviewer_degree,
            'reviewer_organization' => $reviewer->reviewer_organization,
            'status' => $reviewer->status,
            'grade' => $reviewer->grade,
            'comment' => $reviewer->comment,
            'graded_at' => $reviewer->graded_at?->toIso8601String(),
        ];
    }
}
