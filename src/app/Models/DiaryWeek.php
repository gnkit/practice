<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $diary_id
 * @property int $number
 * @property string $status
 * @property string|null $student_comment
 * @property string|null $reviewer_comment
 * @property-read Diary $diary
 */
#[Fillable(['diary_id', 'number', 'status', 'student_comment', 'reviewer_comment'])]
class DiaryWeek extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_CHECKED = 'checked';

    /** @return list<string> */
    public static function statuses(): array
    {
        return [self::STATUS_DRAFT, self::STATUS_SUBMITTED, self::STATUS_CHECKED];
    }

    /** @return BelongsTo<Diary, $this> */
    public function diary(): BelongsTo
    {
        return $this->belongsTo(Diary::class);
    }
}
