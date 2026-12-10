<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Reports;

use App\Http\Controllers\Concerns\ResolvesPerPage;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

abstract class ReportController extends Controller
{
    use ResolvesPerPage;

    public const SYNC_EXPORT_LIMIT = 5000;

    protected function syncExportLimit(): int
    {
        $limit = (int) config('reports.sync_export_limit', self::SYNC_EXPORT_LIMIT);

        return $limit > 0 ? $limit : self::SYNC_EXPORT_LIMIT;
    }

    protected function reporter(Request $request, string $ability): User
    {
        $this->authorize($ability);

        /** @var User $user */
        $user = $request->user();

        return $user;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    protected function page(Request $request, array $rows, ?int $total = null): JsonResponse
    {
        $perPage = $this->perPage($request);
        $paginated = $total !== null;
        $total ??= count($rows);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $currentPage = min(max(1, $request->integer('page', 1)), $lastPage);

        return response()->json([
            'data' => $paginated
                ? $rows
                : array_slice($rows, ($currentPage - 1) * $perPage, $perPage),
            'meta' => [
                'current_page' => $currentPage,
                'last_page' => $lastPage,
                'per_page' => $perPage,
                'total' => $total,
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  list<array<string, mixed>>  $rows
     */
    protected function download(
        Request $request,
        AuditLogger $audit,
        Export $export,
        array $filters,
        array $rows,
        string $report,
        string $prefix,
    ): BinaryFileResponse {
        /** @var User $user */
        $user = $request->user();

        $response = Excel::download(
            $export,
            $prefix.'-'.now()->format('Y-m-d').'.xlsx',
            ExcelWriter::XLSX,
        );

        // Audit only after the file was generated successfully.
        $audit->record($user, 'report.exported', null, null, [], [
            'report' => $report,
            'filters' => $filters,
            'rows' => count($rows),
        ]);

        return $response;
    }
}
