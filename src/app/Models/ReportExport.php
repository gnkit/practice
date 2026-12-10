<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ReportExportStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string|null $role
 * @property string|null $locale
 * @property string $report
 * @property array<string, mixed>|null $filters
 * @property ReportExportStatus $status
 * @property string|null $path
 * @property int $rows
 * @property string|null $error
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
 */
#[Fillable(['user_id', 'role', 'locale', 'report', 'filters', 'status', 'path', 'rows', 'error'])]
class ReportExport extends Model
{
    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'status' => ReportExportStatus::class,
            'rows' => 'integer',
        ];
    }
}
