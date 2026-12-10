<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Reports;

use App\Exports\Reports\GradeSheetExport;
use App\Http\Requests\Reports\GradeSheetRequest;
use App\Services\AuditLogger;
use App\Services\Reports\GradeSheetService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class GradeSheetController extends ReportController
{
    public function index(GradeSheetRequest $request, GradeSheetService $service): JsonResponse
    {
        $user = $this->reporter($request, 'viewReports');
        $result = $service->build(
            $user,
            $request->filters(),
            $request->integer('page', 1),
            $this->perPage($request),
        );

        return $this->page($request, $result['rows'], $result['total']);
    }

    public function export(
        GradeSheetRequest $request,
        GradeSheetService $service,
        AuditLogger $audit,
    ): BinaryFileResponse|JsonResponse {
        $user = $this->reporter($request, 'exportReports');
        $filters = $request->filters();
        $limit = $this->syncExportLimit();
        $result = $service->build($user, $filters, 1, $limit);

        if ($result['total'] > $limit) {
            return response()->json([
                'message' => __('messages.reports.export_too_large', ['limit' => $limit]),
                'code' => 'export_too_large',
                'meta' => ['total' => $result['total'], 'limit' => $limit],
            ], 422);
        }

        return $this->download(
            $request,
            $audit,
            new GradeSheetExport($result['rows']),
            $filters,
            $result['rows'],
            'grade_sheet',
            'vedomost',
        );
    }
}
