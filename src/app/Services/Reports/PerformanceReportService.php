<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Models\Diary;
use App\Models\User;
use App\Support\DiaryStatus;
use Carbon\CarbonImmutable;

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
    public function build(User $viewer, array $filters, int $page = 1, int $perPage = 20): array
    {
        $query = ReportQuery::base($viewer);
        ReportQuery::applyFilters($query, $filters);

        $status = (string) ($filters['status'] ?? '');

        if ($status !== '') {
            DiaryStatus::applyFilter($query, $status);
        }

        // Statuses submitted/checked/graded normally have no overdue weeks, so
        // the laggards threshold must not hide them unless it was set explicitly.
        $defaultMinOverdue = $status === '' ? 1 : 0;
        $minOverdue = max(0, (int) ($filters['min_overdue'] ?? $defaultMinOverdue));
        $today = CarbonImmutable::today()->toDateString();
        $overdueSql = ReportQuery::overdueWeeksSql();

        if ($minOverdue > 0) {
            $query->whereRaw("{$overdueSql} >= ?", [$today, $minOverdue]);
        }

        $total = (clone $query)->count();

        $diaries = $query
            ->orderByRaw("{$overdueSql} DESC", [$today])
            ->orderByDesc('diaries.id')
            ->forPage(max(1, $page), max(1, $perPage))
            ->get();

        $rows = [];

        /** @var Diary $diary */
        foreach ($diaries as $diary) {
            $metrics = WeekMetrics::for($diary);
            $reviewers = ReportQuery::reviewers($diary);

            $rows[] = array_merge(ReportQuery::context($diary), $metrics, [
                'id' => $diary->id,
                'reviewers' => $reviewers,
                'average' => ReportQuery::average($reviewers),
                'final_grade' => $diary->final_grade,
                'status' => DiaryStatus::for($diary),
            ]);
        }

        return [
            'rows' => $rows,
            'total' => $total,
        ];
    }
}
