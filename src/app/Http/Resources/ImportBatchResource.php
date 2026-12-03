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
            'rows' => $this->publicRows($batch),
            'created_at' => $batch->created_at?->toIso8601String(),
            'created_by' => $batch->creator?->full_name,
        ];
    }

    /**
     * @return list<array<string, mixed>>|null
     */
    private function publicRows(ImportBatch $batch): ?array
    {
        if ($batch->rows === null) {
            return null;
        }

        return array_map(static function (array $row): array {
            if (isset($row['data']) && is_array($row['data'])) {
                unset($row['data']['present_fields']);
            }

            return $row;
        }, $batch->rows);
    }
}
