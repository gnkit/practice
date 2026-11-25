<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Reports;

use App\Exports\Reports\FacultyProgressExport;
use App\Http\Requests\Reports\FacultyProgressRequest;
use App\Services\AuditLogger;
use App\Services\Reports\FacultyProgressService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class FacultyProgressController extends ReportController
{
    public function index(FacultyProgressRequest $request, FacultyProgressService $service): JsonResponse
    {
        $user = $this->reporter($request, 'viewReports');
        $result = $service->build($user, $request->filters());

        return $this->page($request, $result['rows']);
    }

    public function export(
        FacultyProgressRequest $request,
        FacultyProgressService $service,
        AuditLogger $audit,
    ): BinaryFileResponse {
        $user = $this->reporter($request, 'exportReports');
        $filters = $request->filters();
        $result = $service->build($user, $filters);

        return $this->download(
            $request,
            $audit,
            new FacultyProgressExport($result['rows']),
            $filters,
            $result['rows'],
            'faculty_progress',
            'progress-faculties',
        );
    }
}
