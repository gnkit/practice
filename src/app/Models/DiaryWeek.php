<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DiaryWeekStatus;
use Database\Factories\DiaryWeekFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $diary_id
 * @property int $number
 * @property DiaryWeekStatus $status
 * @property string|null $student_comment
 * @property string|null $reviewer_comment
 * @property Carbon|null $submitted_at
 * @property-read Diary $diary
 * @property-read Collection<int, Attachment> $attachments
 */
#[Fillable(['diary_id', 'number', 'status', 'student_comment', 'reviewer_comment', 'submitted_at'])]
class DiaryWeek extends Model
{
    /** @use HasFactory<DiaryWeekFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => DiaryWeekStatus::class,
            'submitted_at' => 'datetime',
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

    /** @return HasMany<Attachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class)->orderBy('id');
    }
}
