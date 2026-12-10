<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\ReportExport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ReportExport */
class ReportExportResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var ReportExport $export */
        $export = $this->resource;

        return [
            'id' => $export->id,
            'report' => $export->report,
            'status' => $export->status,
            'rows' => $export->rows,
            'error' => $export->error,
            'download_url' => $export->status === 'completed'
                ? '/api/v1/reports/exports/'.$export->id.'/download'
                : null,
            'created_at' => $export->created_at?->toIso8601String(),
        ];
    }
}
