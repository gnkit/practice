<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\DiaryWeekStatus;
use App\Models\Diary;
use Illuminate\Database\Eloquent\Builder;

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

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return [
            self::DRAFT,
            self::IN_PROGRESS,
            self::SUBMITTED,
            self::CHECKED,
            self::GRADED,
        ];
    }

    public static function label(string $status): string
    {
        return match ($status) {
            self::DRAFT => __('messages.diary_status.draft'),
            self::IN_PROGRESS => __('messages.diary_status.in_progress'),
            self::SUBMITTED => __('messages.diary_status.submitted'),
            self::CHECKED => __('messages.diary_status.checked'),
            self::GRADED => __('messages.diary_status.graded'),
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

    /**
     * SQL equivalent of {@see self::for()}. Both rules live here so a report,
     * a list filter and the resource cannot drift apart.
     *
     * @param  Builder<Diary>  $query
     */
    public static function applyFilter(Builder $query, string $status): void
    {
        $done = [DiaryWeekStatus::Submitted->value, DiaryWeekStatus::Checked->value];
        $checked = DiaryWeekStatus::Checked->value;

        if ($status === self::DRAFT) {
            $query
                ->whereNull('final_grade')
                ->whereDoesntHave('weeks', fn (Builder $week) => $week->whereIn('status', $done));

            return;
        }

        if ($status === self::IN_PROGRESS) {
            $query
                ->whereNull('final_grade')
                ->whereHas('weeks', fn (Builder $week) => $week->whereIn('status', $done))
                ->whereHas('weeks', fn (Builder $week) => $week->whereNotIn('status', $done));

            return;
        }

        if ($status === self::SUBMITTED) {
            $query
                ->whereNull('final_grade')
                ->whereHas('weeks')
                ->whereDoesntHave('weeks', fn (Builder $week) => $week->whereNotIn('status', $done))
                ->whereHas('weeks', fn (Builder $week) => $week->where('status', '!=', $checked));

            return;
        }

        if ($status === self::CHECKED) {
            $query
                ->whereNull('final_grade')
                ->whereHas('weeks')
                ->whereDoesntHave('weeks', fn (Builder $week) => $week->where('status', '!=', $checked));

            return;
        }

        if ($status === self::GRADED) {
            $query->whereNotNull('final_grade');
        }
    }
}
