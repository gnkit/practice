<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\ImportBatch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ImportBatch */
class ImportBatchResource extends JsonResource
{
    public bool $withRows = false;

    public function withRows(bool $withRows = true): static
    {
        $this->withRows = $withRows;

        return $this;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var ImportBatch $batch */
        $batch = $this->resource;
        $rows = $batch->rows ?? [];

        return [
            'id' => $batch->id,
            'type' => $batch->type,
            'file_name' => $batch->file_name,
            'status' => $batch->status,
            'counts' => $batch->counts,
            'error' => $batch->error,
            'rows_total' => count($rows),
            'rows_truncated' => count($rows) > 500,
            'rows' => $this->withRows ? $this->publicRows($batch) : null,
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

        $publicRows = array_map(static function (array $row): array {
            if (isset($row['data']) && is_array($row['data'])) {
                unset($row['data']['present_fields']);
            }

            return $row;
        }, $batch->rows);

        return array_slice($publicRows, 0, 500);
    }
}
