<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\DiaryReviewerKind;
use App\Models\DiaryReviewer;
use App\Models\User;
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
            && ($user->can('diaries.manage')
                || $user->can('diaries.regrade')
                || $user->can('orders.view'));

        $isOwn = $user !== null && $reviewer->user_id === $user->id;
        $isStudent = $user?->hasRole('student') ?? false;

        $kind = DiaryReviewerKind::for($reviewer);

        return [
            'id' => $reviewer->id,
            'role' => $kind->value,
            'role_label' => $kind->label(),
            'grade' => $seesAll || $isOwn ? $reviewer->grade : null,
            'can_grade' => $user?->can('grade', $reviewer) ?? false,
            'can_regrade' => $user?->can('regrade', $reviewer) ?? false,
            'user' => $this->whenLoaded('user', function () use ($reviewer, $seesAll, $isStudent): array {
                $payload = [
                    'id' => $reviewer->user->id,
                    'full_name' => $reviewer->user->full_name,
                ];

                // A student sees the reviewer's name but never their IIN.
                if ($seesAll || ! $isStudent) {
                    $payload['iin'] = $reviewer->user->iin;
                }

                return $payload;
            }),
        ];
    }
}
