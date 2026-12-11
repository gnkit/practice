<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Reports;

use App\Enums\ReportExportStatus;
use App\Http\Requests\Reports\ReportExportRequest;
use App\Http\Resources\ReportExportResource;
use App\Jobs\GenerateReportExport;
use App\Models\ReportExport;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Reports\FacultyProgressService;
use App\Services\Reports\GradeSheetService;
use App\Services\Reports\PerformanceReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportExportController extends ReportController
{
    /** @var list<string> */
    private const TYPES = ['performance', 'grade-sheet', 'faculty-progress'];

    public function store(
        ReportExportRequest $request,
        string $report,
        PerformanceReportService $performance,
        GradeSheetService $gradeSheets,
        FacultyProgressService $facultyProgress,
    ): JsonResponse {
        $user = $this->reporter($request, 'exportReports');

        abort_unless(in_array($report, self::TYPES, true), Response::HTTP_NOT_FOUND);

        $filters = $request->filters();
        $maxRows = max(1, (int) config('reports.export_max_rows', 50000));

        $total = match ($report) {
            'performance' => $performance->build($user, $filters, 1, 1)['total'],
            'grade-sheet' => $gradeSheets->build($user, $filters, 1, 1)['total'],
            'faculty-progress' => $facultyProgress->build($user, $filters)['total'],
        };

        if ($total > $maxRows) {
            return response()->json([
                'message' => __('messages.reports.export_rows_too_large', ['limit' => $maxRows]),
                'code' => 'export_too_large',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        /** @var ReportExport $export */
        $export = ReportExport::query()->create([
            'user_id' => $user->id,
            'role' => $user->activeRole(),
            'locale' => app()->getLocale(),
            'report' => $report,
            'filters' => $filters,
            'status' => 'pending',
        ]);

        GenerateReportExport::dispatch($export->id);

        return (new ReportExportResource($export))
            ->response()
            ->setStatusCode(Response::HTTP_ACCEPTED);
    }

    public function show(Request $request, ReportExport $export): ReportExportResource
    {
        $this->authorizeOwner($request, $export);

        return new ReportExportResource($export);
    }

    public function downloadFile(
        Request $request,
        ReportExport $export,
        AuditLogger $audit,
    ): StreamedResponse {
        $this->authorizeOwner($request, $export);

        abort_unless($export->status === ReportExportStatus::Completed, Response::HTTP_CONFLICT);
        abort_if($export->path === null, Response::HTTP_NOT_FOUND);
        abort_unless(Storage::disk('local')->exists($export->path), Response::HTTP_NOT_FOUND);

        /** @var User $user */
        $user = $request->user();

        // Ownership alone is not enough: a role or permission may have been
        // revoked after the export was generated.
        abort_unless(
            $user->can('reports.view') && $user->can('reports.export'),
            Response::HTTP_FORBIDDEN,
        );

        $audit->log($user, 'report.export_downloaded', $export);

        return Storage::disk('local')->download(
            $export->path,
            $export->report.'-'.now()->format('Y-m-d').'.xlsx',
        );
    }

    private function authorizeOwner(Request $request, ReportExport $export): void
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($export->user_id === $user->id, Response::HTTP_NOT_FOUND);
    }
}
