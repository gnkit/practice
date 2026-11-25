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
    public function build(User $viewer, array $filters): array
    {
        $query = ReportQuery::base($viewer);
        ReportQuery::applyFilters($query, $filters);

        $status = (string) ($filters['status'] ?? '');

        $rows = [];

        /** @var Diary $diary */
        foreach ($query->get() as $diary) {
            $diaryStatus = DiaryStatus::for($diary);

            if ($status !== '' && $diaryStatus !== $status) {
                continue;
            }

            $reviewers = ReportQuery::reviewers($diary);

            $rows[] = array_merge(ReportQuery::context($diary), [
                'id' => $diary->id,
                'reviewers' => $reviewers,
                'average' => ReportQuery::average($reviewers),
                'final_grade' => $diary->final_grade,
                'status' => $diaryStatus,
                'published' => $diary->final_grade !== null,
            ]);
        }

        usort(
            $rows,
            static fn (array $a, array $b): int => [$a['student']['full_name'], $a['id']]
                <=> [$b['student']['full_name'], $b['id']],
        );

        return [
            'rows' => $rows,
            'total' => count($rows),
        ];
    }
}
