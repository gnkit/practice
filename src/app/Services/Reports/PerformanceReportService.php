<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Models\Diary;
use App\Models\User;
use App\Support\DiaryStatus;

/**
 * Builds the "Успеваемость / отстающие" rows. The same data feeds the screen
 * and the xlsx export, so filters and counters cannot diverge.
 */
final class PerformanceReportService
{
    /**
     * @param  array<string, mixed>  $filters
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function build(User $viewer, array $filters): array
    {
        $query = ReportQuery::base($viewer);
        ReportQuery::applyFilters($query, $filters);

        $status = (string) ($filters['status'] ?? '');

        // Statuses submitted/checked/graded normally have no overdue weeks, so
        // the laggards threshold must not hide them unless it was set explicitly.
        $defaultMinOverdue = $status === '' ? 1 : 0;
        $minOverdue = max(0, (int) ($filters['min_overdue'] ?? $defaultMinOverdue));

        $rows = [];

        /** @var Diary $diary */
        foreach ($query->get() as $diary) {
            $metrics = WeekMetrics::for($diary);

            if ($metrics['overdue_weeks'] < $minOverdue) {
                continue;
            }

            $diaryStatus = DiaryStatus::for($diary);

            if ($status !== '' && $diaryStatus !== $status) {
                continue;
            }

            $reviewers = ReportQuery::reviewers($diary);

            $rows[] = array_merge(ReportQuery::context($diary), $metrics, [
                'id' => $diary->id,
                'reviewers' => $reviewers,
                'average' => ReportQuery::average($reviewers),
                'final_grade' => $diary->final_grade,
                'status' => $diaryStatus,
            ]);
        }

        usort($rows, static function (array $a, array $b): int {
            return [$b['overdue_weeks'], $a['student']['full_name'], $a['id']]
                <=> [$a['overdue_weeks'], $b['student']['full_name'], $b['id']];
        });

        return [
            'rows' => $rows,
            'total' => count($rows),
        ];
    }
}
