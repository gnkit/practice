<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\DiaryWeekSchoolConfirmationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $diary_week_id
 * @property int $user_id
 * @property string|null $comment
 * @property Carbon|null $created_at
 * @property-read DiaryWeek $week
 * @property-read User $user
 */
#[Fillable(['diary_week_id', 'user_id', 'comment'])]
class DiaryWeekSchoolConfirmation extends Model
{
    /** @use HasFactory<DiaryWeekSchoolConfirmationFactory> */
    use HasFactory;

    /** @return BelongsTo<DiaryWeek, $this> */
    public function week(): BelongsTo
    {
        return $this->belongsTo(DiaryWeek::class, 'diary_week_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
