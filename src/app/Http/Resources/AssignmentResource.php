<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Assignment;
use App\Models\User;
use App\Support\DataScope;
use App\Support\DiaryActivity;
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

        $diary = $assignment->diary;
        $locked = $diary !== null && DiaryActivity::hasActivity($diary);
        $published = $diary !== null && $diary->final_grade !== null;

        /** @var User|null $user */
        $user = $request->user();
        $admin = $user !== null && DataScope::isGlobalAdmin($user);

        $canUpdate = $user?->can('update', $assignment) ?? false;
        $canDelete = $user?->can('delete', $assignment) ?? false;
        $canChangeTutor = $user?->can('changeTutor', $assignment) ?? false;

        return [
            'id' => $assignment->id,
            'order' => $this->whenLoaded('order', fn (): array => [
                'id' => $assignment->order->id,
                'number' => $assignment->order->number,
            ]),
            'student' => $this->whenLoaded('student', fn (): array => [
                'id' => $assignment->student->id,
                'full_name' => $assignment->student->full_name,
                'iin' => $assignment->student->iin,
            ]),
            'institution' => $this->whenLoaded('institution', fn (): array => [
                'id' => $assignment->institution->id,
                'name' => $assignment->institution->name,
            ]),
            'tutor' => $this->whenLoaded('tutor', fn (): array => [
                'id' => $assignment->tutor->id,
                'full_name' => $assignment->tutor->full_name,
                'iin' => $assignment->tutor->iin,
            ]),
            'starts_on' => $diary?->starts_on->toDateString(),
            'ends_on' => $diary?->ends_on->toDateString(),
            'is_locked' => $locked,
            'can_update' => $canUpdate && ! $published,
            'can_delete' => $canDelete && (! $locked || $admin),
            'can_change_tutor' => $canChangeTutor,
            'created_at' => $assignment->created_at?->toIso8601String(),
        ];
    }
}
