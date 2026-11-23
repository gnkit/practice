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
                'full_name' => $reviewer->user->fullName() !== ''
                    ? $reviewer->user->fullName()
                    : (string) $reviewer->user->name,
                'iin' => $reviewer->user->iin,
            ]),
        ];
    }
}
