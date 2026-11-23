<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\PracticeTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $code
 * @property string $name_ru
 * @property string|null $name_kz
 * @property string|null $name_en
 * @property bool $is_active
 */
#[Fillable(['code', 'name_ru', 'name_kz', 'name_en', 'is_active'])]
class PracticeType extends Model
{
    /** @use HasFactory<PracticeTypeFactory> */
    use HasFactory;

    use SoftDeletes;

    /** @var array<string, mixed> */
    protected $attributes = ['is_active' => true];

    /** @return HasMany<Assignment, $this> */
    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
