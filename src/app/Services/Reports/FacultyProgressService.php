<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Models\Diary;
use App\Models\User;

/**
 * Faculty progress aggregates diaries by the student's faculty. It is grouped
 * by faculty (not by group) to keep the legacy report shape.
 */
final class FacultyProgressService
{
    /**
     * @param  array<string, mixed>  $filters
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function build(User $viewer, array $filters): array
    {
        $query = ReportQuery::base($viewer, ReportQuery::FACULTY_RELATIONS);
        ReportQuery::applyFilters($query, $filters);

        /** @var array<int, array<string, mixed>> $groups */
        $groups = [];

        /** @var Diary $diary */
        foreach ($query->get() as $diary) {
            $context = ReportQuery::context($diary);
            $faculty = $context['faculty'];
            $key = $faculty['id'] ?? 0;

            if (! isset($groups[$key])) {
                $groups[$key] = [
                    'faculty' => $faculty,
                    'students' => [],
                    'diaries' => 0,
                    'weeks' => 0,
                    'past_weeks' => 0,
                    'submitted' => 0,
                    'checked' => 0,
                    'overdue' => 0,
                    'without_report' => 0,
                    'published' => 0,
                    'grades' => [],
                    'success' => 0,
                ];
            }

            $metrics = WeekMetrics::for($diary);

            $groups[$key]['students'][$context['student']['id']] = true;
            $groups[$key]['diaries']++;
            $groups[$key]['weeks'] += $metrics['total_weeks'];
            $groups[$key]['past_weeks'] += $metrics['past_weeks'];
            $groups[$key]['submitted'] += $metrics['submitted_weeks'];
            $groups[$key]['checked'] += $metrics['checked_weeks'];
            $groups[$key]['overdue'] += $metrics['overdue_weeks'];
            $groups[$key]['without_report'] += $metrics['without_report'];

            if ($diary->final_grade === null) {
                continue;
            }

            $groups[$key]['published']++;
            $groups[$key]['grades'][] = (float) $diary->final_grade;

            if ($diary->final_grade > 70) {
                $groups[$key]['success']++;
            }
        }

        $rows = [];

        foreach ($groups as $group) {
            $weeks = (int) $group['weeks'];
            $done = (int) $group['submitted'] + (int) $group['checked'];
            $grades = $group['grades'];

            $rows[] = [
                'faculty' => $group['faculty'],
                'students' => count($group['students']),
                'diaries' => (int) $group['diaries'],
                'weeks' => $weeks,
                'past_weeks' => (int) $group['past_weeks'],
                'submitted' => (int) $group['submitted'],
                'checked' => (int) $group['checked'],
                'overdue' => (int) $group['overdue'],
                'without_report' => (int) $group['without_report'],
                'progress' => $weeks > 0 ? round($done / $weeks * 100, 1) : 0.0,
                'published' => (int) $group['published'],
                'average' => $grades === [] ? null : round(array_sum($grades) / count($grades), 2),
                'success' => (int) $group['success'],
            ];
        }

        usort($rows, static function (array $a, array $b): int {
            if ($a['faculty'] === null) {
                return 1;
            }

            if ($b['faculty'] === null) {
                return -1;
            }

            return strcmp($a['faculty']['name'], $b['faculty']['name']);
        });

        return [
            'rows' => $rows,
            'total' => count($rows),
        ];
    }
}
