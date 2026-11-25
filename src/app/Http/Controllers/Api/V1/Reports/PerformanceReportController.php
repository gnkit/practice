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
        $result = $service->build($user, $request->filters());

        return $this->page($request, $result['rows']);
    }

    public function export(
        PerformanceReportRequest $request,
        PerformanceReportService $service,
        AuditLogger $audit,
    ): BinaryFileResponse {
        $user = $this->reporter($request, 'exportReports');
        $filters = $request->filters();
        $result = $service->build($user, $filters);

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
