<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $diary_id
 * @property int $user_id
 * @property string $role
 * @property int|null $grade
 * @property-read Diary $diary
 * @property-read User $user
 */
#[Fillable(['diary_id', 'user_id', 'role', 'grade'])]
class DiaryReviewer extends Model
{
    public const ROLE_TUTOR = 'tutor';

    public const ROLE_PREDM = 'predm';

    public const ROLE_KLRUK = 'klruk';

    public const ROLE_OTHER = 'other';

    /** @return list<string> */
    public static function roles(): array
    {
        return [self::ROLE_TUTOR, self::ROLE_PREDM, self::ROLE_KLRUK, self::ROLE_OTHER];
    }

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
