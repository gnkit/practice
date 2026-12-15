<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\OrderApproval;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin OrderApproval */
class OrderApprovalResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var OrderApproval $row */
        $row = $this->resource;

        return [
            'id' => $row->id,
            'round' => $row->round,
            'step' => $row->step,
            'role' => $row->role,
            'decision' => $row->decision,
            'user_id' => $row->user_id,
            'user_name' => $row->user_name ?? $row->user?->full_name,
            'acted_by_id' => $row->acted_by_id,
            'acted_by_name' => $row->acted_by_name ?? $row->actedBy?->full_name,
            'comment' => $row->comment,
            'decided_at' => $row->decided_at?->toIso8601String(),
        ];
    }
}
