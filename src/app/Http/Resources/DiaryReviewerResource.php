<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\DiaryReviewer;
use App\Models\User;
use App\Support\DiaryReviewerRoles;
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

        /** @var User|null $user */
        $user = $request->user();

        $seesAll = $user !== null
            && ($user->can('diaries.manage') || $user->can('orders.view'));

        $isOwn = $user !== null && $reviewer->user_id === $user->id;

        $role = $reviewer->user !== null
            ? DiaryReviewerRoles::forUser($reviewer->user)
            : 'other';

        return [
            'id' => $reviewer->id,
            'role' => $role,
            'role_label' => DiaryReviewerRoles::label($role),
            'grade' => $seesAll || $isOwn ? $reviewer->grade : null,
            'can_grade' => $user?->can('grade', $reviewer) ?? false,
            'can_regrade' => $user?->can('regrade', $reviewer) ?? false,
            'user' => $this->whenLoaded('user', fn (): array => [
                'id' => $reviewer->user->id,
                'full_name' => $reviewer->user->full_name,
                'iin' => $reviewer->user->iin,
            ]),
        ];
    }
}
