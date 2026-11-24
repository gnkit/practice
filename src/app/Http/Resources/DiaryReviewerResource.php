<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\DiaryReviewer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin DiaryReviewer */
class DiaryReviewerResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var DiaryReviewer $reviewer */
        $reviewer = $this->resource;

        return [
            'id' => $reviewer->id,
            'role' => $reviewer->role->value,
            'grade' => $reviewer->grade,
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
