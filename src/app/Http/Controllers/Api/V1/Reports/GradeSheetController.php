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
        $result = $service->build($user, $request->filters());

        return $this->page($request, $result['rows']);
    }

    public function export(
        GradeSheetRequest $request,
        GradeSheetService $service,
        AuditLogger $audit,
    ): BinaryFileResponse {
        $user = $this->reporter($request, 'exportReports');
        $filters = $request->filters();
        $result = $service->build($user, $filters);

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
