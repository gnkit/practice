<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Models\Diary;
use App\Models\User;
use App\Support\DiaryStatus;

/**
 * Grade sheet: one row per diary with every reviewer and the published grade.
 */
final class GradeSheetService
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

        $total = (clone $query)->count();

        $diaries = $query
            ->orderByDesc('diaries.id')
            ->forPage(max(1, $page), max(1, $perPage))
            ->get();

        $rows = [];

        /** @var Diary $diary */
        foreach ($diaries as $diary) {
            $reviewers = ReportQuery::reviewers($diary);

            $rows[] = array_merge(ReportQuery::context($diary), [
                'id' => $diary->id,
                'reviewers' => $reviewers,
                'average' => ReportQuery::average($reviewers),
                'final_grade' => $diary->final_grade,
                'status' => DiaryStatus::for($diary),
                'published' => $diary->final_grade !== null,
            ]);
        }

        return [
            'rows' => $rows,
            'total' => $total,
        ];
    }
}
