<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\ReportExportStatus;
use App\Exports\Reports\FacultyProgressExport;
use App\Exports\Reports\GradeSheetExport;
use App\Exports\Reports\PerformanceReportExport;
use App\Models\ReportExport;
use App\Models\User;
use App\Services\Reports\FacultyProgressService;
use App\Services\Reports\GradeSheetService;
use App\Services\Reports\PerformanceReportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

final class GenerateReportExport implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 2;

    public int $timeout = 600;

    public int $uniqueFor = 3600;

    public function __construct(public readonly int $exportId) {}

    public function uniqueId(): string
    {
        return 'report-export:'.$this->exportId;
    }

    public function handle(
        PerformanceReportService $performance,
        GradeSheetService $gradeSheets,
        FacultyProgressService $facultyProgress,
    ): void {
        $export = ReportExport::query()->find($this->exportId);

        if ($export === null) {
            return;
        }

        // Authorisation is checked again when the queued job actually runs:
        // the role or the report permissions may have been revoked after the
        // export was requested.
        $user = User::query()->find($export->user_id);

        if (! $user instanceof User
            || $export->role === null
            || ! $user->hasRole($export->role)) {
            $this->markFailed($export, 'access_revoked');

            return;
        }

        $user->setActiveRole($export->role);

        if (! $user->can('reports.view') || ! $user->can('reports.export')) {
            $this->markFailed($export, 'access_revoked');

            return;
        }

        $previousLocale = App::getLocale();
        App::setLocale($export->locale ?? (string) config('app.fallback_locale'));

        $export->forceFill(['status' => ReportExportStatus::Processing, 'error' => null])->save();

        try {
            /** @var array<string, mixed> $filters */
            $filters = $export->filters ?? [];

            $report = (string) $export->report;
            $maxRows = max(1, (int) config('reports.export_max_rows', 50000));

            if ($report === 'performance') {
                $result = $performance->build($user, $filters, 1, $maxRows + 1);
                $rows = $result['rows'];

                if ($result['total'] > $maxRows || count($rows) > $maxRows) {
                    $this->markFailed($export, 'export_too_large');

                    return;
                }

                $sheet = new PerformanceReportExport($rows);
            } elseif ($report === 'grade-sheet') {
                $result = $gradeSheets->build($user, $filters, 1, $maxRows + 1);
                $rows = $result['rows'];

                if ($result['total'] > $maxRows || count($rows) > $maxRows) {
                    $this->markFailed($export, 'export_too_large');

                    return;
                }

                $sheet = new GradeSheetExport($rows);
            } elseif ($report === 'faculty-progress') {
                $result = $facultyProgress->build($user, $filters);
                $rows = $result['rows'];

                if (count($rows) > $maxRows) {
                    $this->markFailed($export, 'export_too_large');

                    return;
                }

                $sheet = new FacultyProgressExport($rows);
            } else {
                throw new \RuntimeException('Unknown report export type.');
            }

            $path = 'report-exports/'.$export->id.'.xlsx';
            Excel::store($sheet, $path, 'local', ExcelWriter::XLSX);

            $export->forceFill([
                'status' => ReportExportStatus::Completed,
                'path' => $path,
                'rows' => count($rows),
                'error' => null,
            ])->save();
        } catch (Throwable $exception) {
            Log::error('Report export failed', [
                'export_id' => $export->id,
                'exception' => $exception::class,
            ]);

            // The owner sees a stable code; SQL/FS details stay in the log.
            $export->forceFill([
                'status' => ReportExportStatus::Failed,
                'error' => 'export_failed',
            ])->save();

            throw $exception;
        } finally {
            // The worker handles several jobs in one process; never leak the
            // export locale into the next one.
            App::setLocale($previousLocale);
        }
    }

    public function failed(Throwable $exception): void
    {
        $export = ReportExport::query()->find($this->exportId);

        if ($export === null) {
            return;
        }

        if ($export->path !== null) {
            Storage::disk('local')->delete($export->path);
        }

        // A worker killed by its timeout or a restart never reaches the catch
        // block in handle(); without this the SPA polls "processing" forever.
        $this->markFailed($export, 'export_failed');
    }

    private function markFailed(ReportExport $export, string $error): void
    {
        $export->forceFill([
            'status' => ReportExportStatus::Failed,
            'error' => $error,
        ])->save();
    }
}
