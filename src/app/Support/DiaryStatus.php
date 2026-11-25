<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\DiaryWeekStatus;
use App\Models\Diary;

/**
 * A diary status is derived from its weeks and the published final grade.
 * Reports and the diary resource must agree, so the rule lives in one place.
 */
final class DiaryStatus
{
    public const DRAFT = 'draft';

    public const IN_PROGRESS = 'in_progress';

    public const SUBMITTED = 'submitted';

    public const CHECKED = 'checked';

    public const GRADED = 'graded';

    public static function label(string $status): string
    {
        return match ($status) {
            self::DRAFT => 'Черновик',
            self::IN_PROGRESS => 'В работе',
            self::SUBMITTED => 'Сдан',
            self::CHECKED => 'Проверен',
            self::GRADED => 'Оценён',
            default => $status,
        };
    }

    public static function for(Diary $diary): string
    {
        if ($diary->final_grade !== null) {
            return self::GRADED;
        }

        $diary->loadMissing('weeks');

        $statuses = $diary->weeks->pluck('status');

        if ($statuses->isEmpty()) {
            return self::DRAFT;
        }

        if ($statuses->every(fn (DiaryWeekStatus $status): bool => $status === DiaryWeekStatus::Checked)) {
            return self::CHECKED;
        }

        $done = [DiaryWeekStatus::Submitted, DiaryWeekStatus::Checked];

        if ($statuses->every(fn (DiaryWeekStatus $status): bool => in_array($status, $done, true))) {
            return self::SUBMITTED;
        }

        if ($statuses->contains(fn (DiaryWeekStatus $status): bool => in_array($status, $done, true))) {
            return self::IN_PROGRESS;
        }

        return self::DRAFT;
    }
}
