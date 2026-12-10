<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Reports;

use App\Exports\Reports\PerformanceReportExport;
use App\Http\Requests\Reports\PerformanceReportRequest;
use App\Services\AuditLogger;
use App\Services\Reports\PerformanceReportService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PerformanceReportController extends ReportController
{
    public function index(
        PerformanceReportRequest $request,
        PerformanceReportService $service,
    ): JsonResponse {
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
        PerformanceReportRequest $request,
        PerformanceReportService $service,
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
            new PerformanceReportExport($result['rows']),
            $filters,
            $result['rows'],
            'performance',
            'uspevaemost',
        );
    }
}
