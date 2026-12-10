<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\ReportExportStatus;
use App\Models\ReportExport;
use App\Models\User;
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

        $user = $request->user();
        $canDownload = $user instanceof User
            && $user->can('reports.view')
            && $user->can('reports.export');

        return [
            'id' => $export->id,
            'report' => $export->report,
            'status' => $export->status,
            'rows' => $export->rows,
            'error' => $export->error,
            'download_url' => $export->status === ReportExportStatus::Completed && $canDownload
                ? '/api/v1/reports/exports/'.$export->id.'/download'
                : null,
            'created_at' => $export->created_at?->toIso8601String(),
        ];
    }
}
