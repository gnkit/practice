<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DiaryReviewerRole;
use Database\Factories\DiaryReviewerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $diary_id
 * @property int $user_id
 * @property DiaryReviewerRole $role
 * @property int|null $grade
 * @property-read Diary $diary
 * @property-read User $user
 */
#[Fillable(['diary_id', 'user_id', 'role', 'grade'])]
class DiaryReviewer extends Model
{
    /** @use HasFactory<DiaryReviewerFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'role' => DiaryReviewerRole::class,
            'grade' => 'integer',
        ];
    }

    /** @return list<string> */
    public static function roles(): array
    {
        return array_map(static fn (DiaryReviewerRole $role): string => $role->value, DiaryReviewerRole::cases());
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
