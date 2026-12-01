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
            'can_update' => $request->user()?->can('update', $assignment) ?? false,
            'can_delete' => $request->user()?->can('delete', $assignment) ?? false,
            'created_at' => $assignment->created_at?->toIso8601String(),
        ];
    }
}
