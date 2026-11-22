<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\ImportBatch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ImportBatch */
class ImportBatchResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var ImportBatch $batch */
        $batch = $this->resource;

        return [
            'id' => $batch->id,
            'type' => $batch->type,
            'file_name' => $batch->file_name,
            'status' => $batch->status,
            'counts' => $batch->counts,
            'rows' => $batch->rows,
            'created_at' => $batch->created_at?->toIso8601String(),
            'created_by' => $batch->creator?->fullName(),
        ];
    }
}
