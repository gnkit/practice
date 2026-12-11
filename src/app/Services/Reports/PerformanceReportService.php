<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Models\Diary;
use App\Models\User;
use App\Support\DiaryStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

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

        // One derived table feeds both the WHERE and ORDER BY: MySQL does not
        // evaluate a correlated overdue subquery twice per row.
        $overdue = DB::table('diary_weeks')
            ->select('diary_id')
            ->selectRaw('count(*) as overdue')
            ->where('status', 'draft')
            ->whereRaw(
                'greatest('
                .'date_add(diary_weeks.ends_on, interval 1 day),'
                .'coalesce(diary_weeks.submission_open_until, diary_weeks.ends_on)'
                .') < ?',
                [$today],
            )
            ->groupBy('diary_id');

        $query
            ->leftJoinSub($overdue, 'overdue_weeks', 'overdue_weeks.diary_id', '=', 'diaries.id')
            ->select('diaries.*')
            ->selectRaw('coalesce(overdue_weeks.overdue, 0) as overdue_count');

        if ($minOverdue > 0) {
            $query->whereRaw('coalesce(overdue_weeks.overdue, 0) >= ?', [$minOverdue]);
        }

        $total = (clone $query)->count();

        $diaries = $query
            ->orderByDesc('overdue_count')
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
