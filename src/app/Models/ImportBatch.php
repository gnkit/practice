<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ImportBatchStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $type
 * @property string $file_name
 * @property string|null $file_path
 * @property ImportBatchStatus $status
 * @property string|null $preview_hash
 * @property list<array<string, mixed>>|null $rows
 * @property array<string, int>|null $counts
 * @property string|null $error
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $creator
 */
#[Fillable(['type', 'file_name', 'file_path', 'status', 'preview_hash', 'rows', 'counts', 'error', 'created_by'])]
class ImportBatch extends Model
{
    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'rows' => 'json:unicode',
            'counts' => 'array',
            'status' => ImportBatchStatus::class,
        ];
    }
}
