<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\DiaryWeekStatus;
use App\Models\Diary;
use App\Services\Diaries\SubmissionWindow;
use Carbon\CarbonImmutable;

/**
 * Week counters used by every report.
 *
 * A week is "past" when its effective deadline (the week end or an opened
 * submission window) is already behind us. Only a past draft week is overdue;
 * future weeks never count against a student.
 */
final class WeekMetrics
{
    /**
     * @return array{
     *     total_weeks: int,
     *     past_weeks: int,
     *     overdue_weeks: int,
     *     without_report: int,
     *     submitted_weeks: int,
     *     checked_weeks: int,
     *     draft_weeks: int
     * }
     */
    public static function for(Diary $diary): array
    {
        $diary->loadMissing('weeks');
        $diary->weeks->each->setRelation('diary', $diary);

        $today = CarbonImmutable::today();

        $metrics = [
            'total_weeks' => $diary->weeks->count(),
            'past_weeks' => 0,
            'overdue_weeks' => 0,
            'without_report' => 0,
            'submitted_weeks' => 0,
            'checked_weeks' => 0,
            'draft_weeks' => 0,
        ];

        foreach ($diary->weeks as $week) {
            match ($week->status) {
                DiaryWeekStatus::Submitted => $metrics['submitted_weeks']++,
                DiaryWeekStatus::Checked => $metrics['checked_weeks']++,
                DiaryWeekStatus::Draft => $metrics['draft_weeks']++,
            };

            if ($today->lte(SubmissionWindow::deadline($week))) {
                continue;
            }

            $metrics['past_weeks']++;

            if ($week->status !== DiaryWeekStatus::Draft) {
                continue;
            }

            $metrics['overdue_weeks']++;

            if ($week->report_path === null) {
                $metrics['without_report']++;
            }
        }

        return $metrics;
    }
}
