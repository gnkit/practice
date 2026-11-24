<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AttachmentType;
use Database\Factories\AttachmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $diary_week_id
 * @property AttachmentType $type
 * @property string $path
 * @property string $original_name
 * @property string $mime_type
 * @property int $size
 * @property int $uploaded_by
 * @property-read DiaryWeek $week
 * @property-read User $uploader
 */
#[Fillable(['diary_week_id', 'type', 'path', 'original_name', 'mime_type', 'size', 'uploaded_by'])]
class Attachment extends Model
{
    /** @use HasFactory<AttachmentFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'type' => AttachmentType::class,
            'size' => 'integer',
        ];
    }

    /** @return BelongsTo<DiaryWeek, $this> */
    public function week(): BelongsTo
    {
        return $this->belongsTo(DiaryWeek::class, 'diary_week_id');
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
