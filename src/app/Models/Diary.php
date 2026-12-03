<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\DiaryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property int $assignment_id
 * @property Carbon $starts_on
 * @property Carbon $ends_on
 * @property float|null $final_grade
 * @property string|null $school_characteristic
 * @property string|null $school_characteristic_path
 * @property-read Assignment $assignment
 * @property-read Collection<int, DiaryWeek> $weeks
 * @property-read Collection<int, DiaryReviewer> $reviewers
 */
#[Fillable([
    'assignment_id',
    'starts_on',
    'ends_on',
    'final_grade',
    'school_characteristic',
    'school_characteristic_path',
])]
class Diary extends Model
{
    /** @use HasFactory<DiaryFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        // Weeks are removed by the database cascade, so files must be cleaned
        // before the diary itself is deleted.
        static::deleting(function (Diary $diary): void {
            foreach ($diary->weeks as $week) {
                foreach ([$week->report_path, $week->explanation_path] as $path) {
                    if ($path !== null) {
                        Storage::disk('local')->delete($path);
                    }
                }
            }

            if ($diary->school_characteristic_path !== null) {
                Storage::disk('local')->delete($diary->school_characteristic_path);
            }
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'starts_on' => 'date:Y-m-d',
            'ends_on' => 'date:Y-m-d',
            'final_grade' => 'float',
        ];
    }

    /** @return BelongsTo<Assignment, $this> */
    public function assignment(): BelongsTo
    {
        return $this->belongsTo(Assignment::class);
    }

    /** @return HasMany<DiaryWeek, $this> */
    public function weeks(): HasMany
    {
        return $this->hasMany(DiaryWeek::class)->orderBy('number');
    }

    /** @return HasMany<DiaryReviewer, $this> */
    public function reviewers(): HasMany
    {
        return $this->hasMany(DiaryReviewer::class);
    }
}
