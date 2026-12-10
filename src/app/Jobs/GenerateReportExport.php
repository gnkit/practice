<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Exports\Reports\FacultyProgressExport;
use App\Exports\Reports\GradeSheetExport;
use App\Exports\Reports\PerformanceReportExport;
use App\Models\ReportExport;
use App\Models\User;
use App\Services\Reports\FacultyProgressService;
use App\Services\Reports\GradeSheetService;
use App\Services\Reports\PerformanceReportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

final class GenerateReportExport implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 2;

    public int $timeout = 600;

    public function __construct(public readonly int $exportId) {}

    public function handle(
        PerformanceReportService $performance,
        GradeSheetService $gradeSheets,
        FacultyProgressService $facultyProgress,
    ): void {
        $export = ReportExport::query()->find($this->exportId);

        if ($export === null) {
            return;
        }

        $export->forceFill(['status' => 'processing', 'error' => null])->save();

        try {
            /** @var User $user */
            $user = User::query()->findOrFail($export->user_id);
            $user->setActiveRole($export->role);

            /** @var array<string, mixed> $filters */
            $filters = $export->filters ?? [];

            $report = (string) $export->report;

            if ($report === 'performance') {
                $rows = $performance->build($user, $filters, 1, 1000000)['rows'];
                $sheet = new PerformanceReportExport($rows);
            } elseif ($report === 'grade-sheet') {
                $rows = $gradeSheets->build($user, $filters, 1, 1000000)['rows'];
                $sheet = new GradeSheetExport($rows);
            } elseif ($report === 'faculty-progress') {
                $rows = $facultyProgress->build($user, $filters)['rows'];
                $sheet = new FacultyProgressExport($rows);
            } else {
                throw new \RuntimeException('Unknown report export type.');
            }

            $path = 'report-exports/'.$export->id.'.xlsx';
            Excel::store($sheet, $path, 'local', ExcelWriter::XLSX);

            $export->forceFill([
                'status' => 'completed',
                'path' => $path,
                'rows' => count($rows),
                'error' => null,
            ])->save();
        } catch (Throwable $exception) {
            Log::error('Report export failed', [
                'export_id' => $export->id,
                'error' => $exception->getMessage(),
            ]);

            // The owner sees a stable code; SQL/FS details stay in the log.
            $export->forceFill([
                'status' => 'failed',
                'error' => 'export_failed',
            ])->save();

            throw $exception;
        }
    }

    public function failed(Throwable $exception): void
    {
        $export = ReportExport::query()->find($this->exportId);

        if ($export !== null && $export->path !== null) {
            Storage::disk('local')->delete($export->path);
        }
    }
}
