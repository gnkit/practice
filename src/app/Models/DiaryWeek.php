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
 * @property string|null $report_path
 * @property string|null $explanation_path
 * @property-read Diary $diary
 * @property-read Collection<int, DiaryWeekSchoolConfirmation> $schoolConfirmations
 * @property-read bool $school_confirmed
 */
#[Fillable(['diary_id', 'number', 'starts_on', 'ends_on', 'status', 'student_comment', 'reviewer_comment', 'report_path', 'explanation_path', 'submission_open_until'])]
class DiaryWeek extends Model
{
    /** @use HasFactory<DiaryWeekFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        // A week can be deleted on its own when the diary period shrinks, so
        // its private files must go with it (database cascade skips events).
        static::deleting(function (DiaryWeek $week): void {
            foreach ([$week->report_path, $week->explanation_path] as $path) {
                if ($path !== null) {
                    Storage::disk('local')->delete($path);
                }
            }
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date:Y-m-d',
            'ends_on' => 'immutable_date:Y-m-d',
            'status' => DiaryWeekStatus::class,
            'submission_open_until' => 'immutable_date:Y-m-d',
        ];
    }

    /** @return list<string> */
    public static function statuses(): array
    {
        return array_map(static fn (DiaryWeekStatus $status): string => $status->value, DiaryWeekStatus::cases());
    }

    /** @return HasMany<DiaryWeekSchoolConfirmation, $this> */
    public function schoolConfirmations(): HasMany
    {
        return $this->hasMany(DiaryWeekSchoolConfirmation::class)->orderBy('created_at')->orderBy('id');
    }

    /** @return Attribute<bool, bool> */
    protected function schoolConfirmed(): Attribute
    {
        return Attribute::get(fn (): bool => $this->schoolConfirmations->isNotEmpty());
    }

    /** @return BelongsTo<Diary, $this> */
    public function diary(): BelongsTo
    {
        return $this->belongsTo(Diary::class);
    }
}
