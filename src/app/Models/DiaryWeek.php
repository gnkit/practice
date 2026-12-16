<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DiaryWeekStatus;
use Carbon\CarbonImmutable;
use Database\Factories\DiaryWeekFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property int $diary_id
 * @property int $number
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property DiaryWeekStatus $status
 * @property string|null $student_comment
 * @property string|null $reviewer_comment
 * @property CarbonImmutable|null $submission_open_until
 * @property CarbonImmutable|null $submitted_at
 * @property CarbonImmutable|null $checked_at
 * @property string|null $report_path
 * @property-read Diary $diary
 * @property-read Collection<int, DiaryWeekConfirmation> $confirmations
 * @property-read bool $confirmed
 */
#[Fillable(['diary_id', 'number', 'starts_on', 'ends_on', 'status', 'student_comment', 'reviewer_comment', 'report_path', 'submission_open_until', 'submitted_at', 'checked_at'])]
class DiaryWeek extends Model
{
    /** @use HasFactory<DiaryWeekFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        // A week deletion inside a transaction must not lose its file when
        // the transaction rolls back: delete only after a successful commit.
        static::deleting(function (DiaryWeek $week): void {
            $path = $week->report_path;

            if ($path !== null) {
                DB::afterCommit(static fn () => Storage::disk('local')->delete($path));
            }
        });
    }

    /**
     * Deletes the row without touching the private report file. The caller is
     * responsible for removing the file after the surrounding transaction
     * commits, so a rollback never loses a report referenced by the row.
     */
    public function deleteWithoutReportFile(): void
    {
        static::query()->whereKey($this->getKey())->delete();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date:Y-m-d',
            'ends_on' => 'immutable_date:Y-m-d',
            'status' => DiaryWeekStatus::class,
            'submission_open_until' => 'immutable_date:Y-m-d',
            'submitted_at' => 'immutable_datetime',
            'checked_at' => 'immutable_datetime',
        ];
    }

    /** @return list<string> */
    public static function statuses(): array
    {
        return array_map(static fn (DiaryWeekStatus $status): string => $status->value, DiaryWeekStatus::cases());
    }

    /** @return HasMany<DiaryWeekConfirmation, $this> */
    public function confirmations(): HasMany
    {
        return $this->hasMany(DiaryWeekConfirmation::class)->orderBy('created_at')->orderBy('id');
    }

    /** @return Attribute<bool, bool> */
    protected function confirmed(): Attribute
    {
        return Attribute::get(fn (): bool => $this->confirmations->isNotEmpty());
    }

    /** @return BelongsTo<Diary, $this> */
    public function diary(): BelongsTo
    {
        return $this->belongsTo(Diary::class);
    }
}
