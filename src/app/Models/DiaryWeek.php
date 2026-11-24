<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DiaryWeekStatus;
use Carbon\CarbonImmutable;
use Database\Factories\DiaryWeekFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $diary_id
 * @property int $number
 * @property DiaryWeekStatus $status
 * @property string|null $student_comment
 * @property string|null $reviewer_comment
 * @property CarbonImmutable|null $submission_open_until
 * @property string|null $report_path
 * @property string|null $explanation_path
 * @property-read Diary $diary
 */
#[Fillable(['diary_id', 'number', 'status', 'student_comment', 'reviewer_comment', 'report_path', 'explanation_path', 'submission_open_until'])]
class DiaryWeek extends Model
{
    /** @use HasFactory<DiaryWeekFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => DiaryWeekStatus::class,
            'submission_open_until' => 'immutable_date:Y-m-d',
        ];
    }

    /** @return list<string> */
    public static function statuses(): array
    {
        return array_map(static fn (DiaryWeekStatus $status): string => $status->value, DiaryWeekStatus::cases());
    }

    /** @return BelongsTo<Diary, $this> */
    public function diary(): BelongsTo
    {
        return $this->belongsTo(Diary::class);
    }
}
