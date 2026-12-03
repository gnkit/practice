<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\ProgramGroupFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A group of educational programmes (ГОП), e.g. B031.
 *
 * @property int $id
 * @property string $code
 * @property string $name_ru
 * @property string|null $name_kk
 * @property string|null $name_en
 * @property int|null $department_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Department|null $department
 */
#[Fillable(['code', 'name_ru', 'name_kk', 'name_en', 'department_id'])]
class ProgramGroup extends Model
{
    /** @use HasFactory<ProgramGroupFactory> */
    use HasFactory;

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** @return HasMany<Program, $this> */
    public function programs(): HasMany
    {
        return $this->hasMany(Program::class);
    }
}
