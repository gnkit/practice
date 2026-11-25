<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\DiaryReviewerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $diary_id
 * @property int $user_id
 * @property int|null $grade
 * @property-read Diary $diary
 * @property-read User $user
 */
#[Fillable(['diary_id', 'user_id', 'grade'])]
class DiaryReviewer extends Model
{
    /** @use HasFactory<DiaryReviewerFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'grade' => 'integer',
        ];
    }

    /** @return BelongsTo<Diary, $this> */
    public function diary(): BelongsTo
    {
        return $this->belongsTo(Diary::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
